<?php
/** يعمل مع كل تشغيل للحاوية: يجهز قاعدة البيانات ثم يربط Webhook. لا يطبع أي سر. */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/telegram.php';

function say($m) { fwrite(STDERR, redact("[boot] $m") . "\n"); }

// 1) قاعدة البيانات (تنتظر جاهزية MySQL)
$ready = false;
for ($i = 1; $i <= 30 && !$ready; $i++) {
    passthru(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/migrate.php') . ' 2>/dev/null', $code);
    $ready = $code === 0;
    if (!$ready) { sleep(2); }
}
say($ready ? 'database: OK' : 'database: FAILED (check DB_HOST, DB_NAME, DB_USER, DB_PASSWORD)');

// 2) التوكن واسم البوت
if (env('BOT_TOKEN') === '') { say('BOT_TOKEN: MISSING - add it in Railway Variables'); exit; }
define('API_KEY', env('BOT_TOKEN'));
$me = bot('getMe');
if (empty($me->ok)) { say('BOT_TOKEN: REJECTED by Telegram'); exit; }
$real = $me->result->username;
data_write('bot_username.txt', $real);
$set = ltrim(env('BOT_USERNAME'), '@');
say("BOT_TOKEN: OK, bot is @$real");
if ($set !== '' && strcasecmp($set, $real) !== 0) { say("BOT_USERNAME: @$set does not match, using @$real"); }

// 3) Webhook
$domain = env('RAILWAY_PUBLIC_DOMAIN');
$secret = env('WEBHOOK_SECRET');
if ($domain === '' || strlen($secret) < 24) { say('webhook: SKIPPED (needs a public domain and WEBHOOK_SECRET of 24+ chars)'); exit; }
passthru(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/setup-webhook.php') . ' ' . escapeshellarg("https://$domain/webhook.php") . ' >&2', $code);
$wh = bot('getWebhookInfo');
say('webhook: ' . ($code === 0 ? 'OK ' : 'FAILED ') . ($wh->result->url ?? '') . ', pending=' . ($wh->result->pending_update_count ?? '?')
    . (empty($wh->result->last_error_message) ? '' : ', last_error=' . $wh->result->last_error_message));
