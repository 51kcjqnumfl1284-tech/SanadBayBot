<?php
/**
 * يعمل مع كل تشغيل للحاوية: يجهز قاعدة البيانات (إنشاء الناقص فقط) ثم يتحقق من البوت ويربط Webhook.
 * يكتب النتائج في سجلات الخادم دون أي سر.
 */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/val.php';
require __DIR__ . '/../app/telegram.php';

function report($ok, $label) { fwrite(STDERR, redact('[check] ' . ($ok ? 'OK   ' : 'FAIL ') . $label) . "\n"); }

/* ---------- قاعدة البيانات ---------- */
$host = env('DB_HOST', 'localhost');
$kind = in_array($host, ['localhost', '127.0.0.1'], true) ? 'localhost (no database runs inside this container)'
    : (substr($host, -17) === '.railway.internal' ? 'railway private network' : 'external host');
report($host !== 'localhost', "DB_HOST points to: $kind");
$up = false;
$code = 0;
$connect = function () use ($host) {
    $c = mysqli_init();
    mysqli_options($c, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    mysqli_real_connect($c, $host, env('DB_USER'), env('DB_PASSWORD'), env('DB_NAME'), (int) env('DB_PORT', 3306));
    return $c;
};
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
for ($i = 0; $i < 10 && !$up; $i++) { // تنتظر جاهزية MySQL
    if ($i) { sleep(3); }
    try { $connect(); $up = true; } catch (Throwable $e) { $code = (int) $e->getCode(); }
}
if (!$up) {
    report(false, "mysql error code $code");
} else {
    // عملية مستقلة: CREATE TABLE IF NOT EXISTS وفحص، دون تعديل أي جدول قائم
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/migrate.php') . ' 2>&1', $out, $rc);
    report($rc === 0, 'mysql schema' . ($rc === 0 ? '' : ': ' . implode(' | ', $out)));
    try {
        $probe = $connect();
        mysqli_query($probe, 'CREATE TEMPORARY TABLE sanad_healthcheck (v INT)');
        mysqli_query($probe, 'INSERT INTO sanad_healthcheck VALUES (42)');
        report((int) mysqli_query($probe, 'SELECT v FROM sanad_healthcheck')->fetch_row()[0] === 42, 'mysql write+read (temporary table)');
    } catch (Throwable $e) { report(false, 'mysql write+read error code ' . (int) $e->getCode()); }
}

/* ---------- Telegram ---------- */
if ($API_KEY === '') { report(false, 'BOT_TOKEN is not set'); exit; }
report(true, 'BOT_TOKEN read from environment');
define('API_KEY', $API_KEY);

$me = bot('getMe');
if (empty($me->ok)) { report(false, 'getMe: ' . ($me->description ?? 'no response')); exit; }
$real = $me->result->username;
data_write('bot_username.txt', $real);
report(true, "getMe: @$real (id {$me->result->id})");
$set = ltrim(env('BOT_USERNAME'), '@');
report($set !== '' && strcasecmp($set, $real) === 0, $set === '' ? 'BOT_USERNAME is not set, using getMe'
    : (strcasecmp($set, $real) === 0 ? 'BOT_USERNAME matches' : "BOT_USERNAME does not match, using @$real"));

$domain = env('RAILWAY_PUBLIC_DOMAIN');
$secret = env('WEBHOOK_SECRET');
if ($domain === '' || !preg_match('/^[A-Za-z0-9_-]{24,256}$/', $secret)) {
    report(false, 'webhook skipped: needs a public domain and WEBHOOK_SECRET (24+ letters, digits, _ -)');
    exit;
}
$r = bot('setWebhook', ['url' => "https://$domain/webhook.php", 'secret_token' => $secret, 'max_connections' => 20,
    'allowed_updates' => json_encode(['message', 'callback_query', 'inline_query'])]);
report(!empty($r->ok), 'setWebhook' . (empty($r->ok) ? ': ' . ($r->description ?? 'no response') : ''));
$r = bot('setMyCommands', ['commands' => json_encode([['command' => 'start', 'description' => 'القائمة الرئيسية'], ['command' => 'help', 'description' => 'التعليمات والدعم']])]);
report(!empty($r->ok), 'setMyCommands');
$w = bot('getWebhookInfo')->result ?? null;
report(!empty($w->url), 'webhook url: ' . ($w->url ?? '') . ', pending updates: ' . ($w->pending_update_count ?? '?')
    . (empty($w->last_error_message) ? '' : ', last error: ' . $w->last_error_message));
