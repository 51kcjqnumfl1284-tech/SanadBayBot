<?php
/** php bin/restore.php <مجلد النسخة> --yes — يستبدل البيانات الحالية. أوقف البوت أولاً. */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/bootstrap.php';
$dir = rtrim($argv[1] ?? '', '/');
if (!is_file("$dir/SHA256SUMS") || !in_array('--yes', $argv)) { fwrite(STDERR, "الاستخدام: php bin/restore.php <مجلد> --yes\n"); exit(1); }
foreach (file("$dir/SHA256SUMS", FILE_IGNORE_NEW_LINES) as $l) {
    list($h, $f) = preg_split('/\s+/', $l);
    if (!hash_equals($h, (string) hash_file('sha256', "$dir/" . basename($f)))) { fwrite(STDERR, "ملف تالف: $f\n"); exit(1); }
}
$cmd = ['mysql', '--default-character-set=utf8mb4', '-h', env('DB_HOST', 'localhost'), '-P', env('DB_PORT', '3306'), '-u', env('DB_USER'), env('DB_NAME')];
array_splice($cmd, 1, 0, db_ssl() ? ['--ssl-ca=' . db_ssl_ca(), '--ssl-verify-server-cert'] : ['--skip-ssl-verify-server-cert']);
$p = proc_open($cmd, [0 => ['file', "$dir/database.sql", 'r'], 2 => STDERR], $pipes, null, ['MYSQL_PWD' => env('DB_PASSWORD'), 'PATH' => getenv('PATH')]);
if (proc_close($p) !== 0) { fwrite(STDERR, "فشلت استعادة القاعدة\n"); exit(1); }
if (is_file("$dir/data.tar")) { (new PharData("$dir/data.tar"))->extractTo(SANAD_STORAGE . '/data', null, true); }
echo "تمت الاستعادة\n";
