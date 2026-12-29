<?php
/** php bin/backup.php [مجلد] — قاعدة البيانات + storage/data */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/bootstrap.php';
umask(0077);
$dir = rtrim($argv[1] ?? env('BACKUP_DIR', dirname(SANAD_ROOT) . '/sanad_backups'), '/') . '/' . date('Ymd-His');
if (!mkdir($dir, 0700, true)) { fwrite(STDERR, "تعذر إنشاء المجلد\n"); exit(1); }
// TiDB لا يدعم SAVEPOINT الذي يستخدمه --single-transaction
$snapshot = stripos(db_open()->server_info, 'TiDB') === false ? '--single-transaction' : '--skip-lock-tables';
$cmd = ['mysqldump', $snapshot, '--default-character-set=utf8mb4', '-h', env('DB_HOST', 'localhost'), '-P', env('DB_PORT', '3306'), '-u', env('DB_USER'), env('DB_NAME')];
array_splice($cmd, 1, 0, db_ssl() ? ['--ssl-ca=' . db_ssl_ca(), '--ssl-verify-server-cert'] : ['--skip-ssl-verify-server-cert']);
$p = proc_open($cmd, [1 => ['file', "$dir/database.sql", 'w'], 2 => STDERR], $pipes, null, ['MYSQL_PWD' => env('DB_PASSWORD'), 'PATH' => getenv('PATH')]);
if (proc_close($p) !== 0) { fwrite(STDERR, "فشل mysqldump\n"); exit(1); }
$tar = new PharData("$dir/data.tar");
foreach (glob(SANAD_STORAGE . '/data/*') as $f) { $tar->addFile($f, basename($f)); }
unset($tar);
$sums = '';
foreach (['database.sql', 'data.tar'] as $f) { if (is_file("$dir/$f")) { $sums .= hash_file('sha256', "$dir/$f") . "  $f\n"; } }
file_put_contents("$dir/SHA256SUMS", $sums);
echo "$dir\n";
