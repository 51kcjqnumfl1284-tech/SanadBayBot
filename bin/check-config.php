<?php
/** php bin/check-config.php — فحص الجاهزية على الخادم (لا يطبع أي سر) */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/val.php';
require __DIR__ . '/../app/telegram.php';
require __DIR__ . '/../app/providers.php';
$fail = 0;
function item($label, $ok, $required = true) { global $fail; echo ($ok ? '[OK]   ' : ($required ? '[FAIL] ' : '[--]   ')) . "$label\n"; if (!$ok && $required) { $fail++; } }
item('PHP >= 8.1', PHP_VERSION_ID >= 80100);
foreach (['mysqli', 'mysqlnd', 'curl', 'json', 'mbstring'] as $e) { item("extension $e", extension_loaded($e)); }
item('storage writable', is_writable(SANAD_STORAGE . '/data'));
item('BOT_TOKEN', (bool) preg_match('/^\d+:[A-Za-z0-9_-]{30,}$/', env('BOT_TOKEN')));
item('BOT_USERNAME', $bot_username !== '');
item('WEBHOOK_SECRET (24+)', (bool) preg_match('/^[A-Za-z0-9_-]{24,256}$/', env('WEBHOOK_SECRET')));
item('ADMIN_ID', is_user_id($admin_id));
try { require __DIR__ . '/../app/sql_class.php'; $sql->query('SELECT 1 FROM sanad_ledger LIMIT 1'); item('database + migration', true); }
catch (Throwable $e) { item('database + migration', false); }
$n_ok = 0;
for ($n = 1; $n <= 6; $n++) {
    $p = provider($n);
    if (!$p->configured()) { item("provider $n ({$p->host()}) key", false, false); continue; }
    $b = $p->balance(); $ok = isset($b->balance); $n_ok += $ok;
    item("provider $n ({$p->host()}) balance", $ok);
}
item('at least one provider works', $n_ok > 0);
foreach (['SUPPORT_URL', 'BOT_CHANNEL_URL', 'ORDERS_CHANNEL_URL', 'ORDERS_CHANNEL_ID', 'PAYMENT_METHODS', 'REQUIRED_CHANNEL'] as $k) { item($k, env($k) !== '', false); }
if (env('BOT_TOKEN') !== '') {
    define('API_KEY', $API_KEY);
    $me = bot('getMe'); item('Telegram getMe', !empty($me->ok));
    $wh = bot('getWebhookInfo'); item('webhook set (https)', stripos($wh->result->url ?? '', 'https://') === 0);
}
$last = data_read('cron_last_run.txt');
item('cron ran in last 10 min', $last !== '' && time() - strtotime($last) < 600, false);
echo $fail ? "NOT READY: $fail\n" : "READY\n";
exit($fail ? 1 : 0);
