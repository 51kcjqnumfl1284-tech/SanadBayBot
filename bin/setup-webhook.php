<?php
/** php bin/setup-webhook.php https://domain/webhook.php — يُشغَّل مرة واحدة */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/val.php';
require __DIR__ . '/../app/telegram.php';
$url = $argv[1] ?? '';
if (stripos($url, 'https://') !== 0 || strlen(env('WEBHOOK_SECRET')) < 24 || $API_KEY === '') {
    fwrite(STDERR, "المطلوب: رابط https + BOT_TOKEN + WEBHOOK_SECRET (24 حرفاً على الأقل) في .env\n"); exit(1);
}
define('API_KEY', $API_KEY);
$r = bot('setWebhook', ['url' => $url, 'secret_token' => env('WEBHOOK_SECRET'), 'max_connections' => 20,
    'allowed_updates' => json_encode(['message', 'callback_query', 'inline_query'])]);
echo !empty($r->ok) ? "تم ضبط Webhook\n" : 'فشل: ' . ($r->description ?? 'لا استجابة') . "\n";
exit(!empty($r->ok) ? 0 : 1);
