<?php
/** php bin/migrate.php [--convert-innodb] [--import-data=/path/old/data] — ينشئ الناقص ويفحص الجداول القائمة. خذ نسخة احتياطية قبله. */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/sql_class.php';
$sqlText = preg_replace('/^--.*$/m', '', file_get_contents(SANAD_ROOT . '/database/schema.sql'));
foreach (array_filter(array_map('trim', explode(";\n", $sqlText . "\n"))) as $stmt) { mysqli_query($db, $stmt); }
$need = ['users' => ['coin', 'user', 'spent', 'charge', 'mycoin', 'fromuser', 'coinfromuser'],
    'order_waiting' => ['user', 'caption', 'ms_user', 'ms_channel', 'order_id', 'api', 'price', 'num_order', 'link'],
    'order_done' => ['user', 'type', 'caption', 'api', 'price', 'order_id', 'remains', 'num_order'],
    'buttons' => ['code', 'name', 'caption'], 'divi' => ['code', 'name', 'codedivi', 'caption'],
    'serv' => ['code', 'name', 'codeserv', 'num', 'api', 'caption', 'precent']];
$bad = 0;
foreach ($need as $table => $cols) {
    $have = [];
    foreach ($sql->query("SHOW COLUMNS FROM `$table`") as $c) { $have[$c['Field']] = strtolower($c['Type']); }
    foreach ($cols as $c) { if (!isset($have[$c])) { echo "ناقص: $table.$c\n"; $bad++; } }
    foreach (['coin', 'spent', 'charge', 'price', 'coinfromuser'] as $c) {
        if (isset($have[$c]) && !preg_match('/^(decimal|double)/', $have[$c])) {
            echo "تحذير: $table.$c نوعه {$have[$c]} — الأنسب DECIMAL(20,8)؛ الأنواع الصحيحة (INT) تقطع الكسور!\n";
            if (preg_match('/int/', $have[$c])) { $bad++; }
        }
    }
    $engine = $sql->query('SELECT ENGINE e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])[0]['e'];
    if ($engine !== 'InnoDB') {
        if (in_array('--convert-innodb', $argv)) { mysqli_query($db, "ALTER TABLE `$table` ENGINE=InnoDB"); echo "حُوّل $table إلى InnoDB\n"; }
        else { echo "خطر: $table يستخدم $engine (لا يدعم المعاملات). أعد التشغيل مع --convert-innodb\n"; $bad++; }
    }
}
$dup = $sql->query('SELECT `user` FROM users GROUP BY `user` HAVING COUNT(*) > 1');
if ($dup) { echo 'خطر: ' . count($dup) . " مستخدم مكرر في users — راجعهم يدوياً قبل الإطلاق\n"; $bad++; }
// ترقية بوت قائم: انقل ملفات الحالة (الأعضاء، الحظر، الإعدادات) دون الكتابة فوق الموجود
foreach ($argv as $a) {
    if (strpos($a, '--import-data=') !== 0) { continue; }
    $from = rtrim(substr($a, 14), '/');
    if (!is_file("$from/members.txt")) { echo "خطر: لا يوجد members.txt في $from\n"; $bad++; continue; }
    foreach (['data.json','config.json','admin.json','cache.json','ban.txt','is_ok.txt','is_no.txt','members.txt','user_one_dollar.txt','best_users.txt'] as $f) {
        if (!is_file("$from/$f")) { continue; }
        if (is_file(data_path($f))) { echo "موجود ولم يُستبدل: $f\n"; continue; }
        copy("$from/$f", data_path($f)); echo "نُقل: $f\n";
    }
}
echo $bad ? "فشل الفحص ($bad)\n" : "قاعدة البيانات جاهزة\n";
exit($bad ? 1 : 0);
