<?php
/**
 * فحص عند الإقلاع: يكتب النتائج في سجلات الخادم دون أي سر، ويسجل Webhook إن تطابقت هوية البوت.
 * لا يعدل أي جدول قائم: اختبار الكتابة على جدول مؤقت يختفي بانتهاء الاتصال.
 */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/val.php';
require __DIR__ . '/../app/telegram.php';

function report($ok, $label) { fwrite(STDOUT, '[check] ' . ($ok ? 'OK   ' : 'FAIL ') . "$label\n"); }

/* ---------- قاعدة البيانات ---------- */
try {
    require __DIR__ . '/../app/sql_class.php';
    report(true, 'mysql connect (' . $db->server_info . ')');
    $db->query('CREATE TEMPORARY TABLE sanad_healthcheck (v INT)');
    $db->query('INSERT INTO sanad_healthcheck VALUES (42)');
    report((int) $db->query('SELECT v FROM sanad_healthcheck')->fetch_row()[0] === 42, 'mysql write+read (temporary table)');
    $have = array_column($db->query('SHOW TABLES')->fetch_all(), 0);
    $need = ['users', 'order_waiting', 'order_done', 'buttons', 'divi', 'serv',
        'sanad_order_intents', 'sanad_ledger', 'sanad_processed_updates'];
    $missing = array_diff($need, $have);
    report(!$missing, 'mysql tables' . ($missing ? ' missing: ' . implode(',', $missing) : ''));
} catch (Throwable $e) {
    // رسالة الخطأ قد تحوي المستخدم أو المضيف: يُطبع الرمز فقط
    report(false, 'mysql error code ' . (int) $e->getCode());
}

/* ---------- Telegram ---------- */
if ($API_KEY === '') { report(false, 'BOT_TOKEN is not set'); exit; }
report(true, 'BOT_TOKEN read from environment');
define('API_KEY', $API_KEY);

$me = bot('getMe');
if (empty($me->ok)) { report(false, 'getMe: ' . redact($me->description ?? 'no response')); exit; }
report(true, "getMe: @{$me->result->username} (id {$me->result->id})");
$match = $bot_username !== '' && strcasecmp($bot_username, $me->result->username) === 0;
report($match, $match ? 'BOT_USERNAME matches' : 'BOT_USERNAME is missing or does not match getMe');

$domain = env('RAILWAY_PUBLIC_DOMAIN');
$secret = env('WEBHOOK_SECRET');
if ($match && $domain !== '' && strlen($secret) >= 24) {
    $r = bot('setWebhook', ['url' => "https://$domain/webhook.php", 'secret_token' => $secret, 'max_connections' => 20,
        'allowed_updates' => json_encode(['message', 'callback_query', 'inline_query'])]);
    report(!empty($r->ok), 'setWebhook' . (empty($r->ok) ? ': ' . redact($r->description ?? 'no response') : ''));
}
$w = bot('getWebhookInfo')->result ?? null;
report(!empty($w->url), 'webhook url: ' . ($w->url ?? '') . ', pending updates: ' . ($w->pending_update_count ?? '?')
    . (empty($w->last_error_message) ? '' : ', last error: ' . redact($w->last_error_message)));
