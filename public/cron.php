<?php
/* بديل للاستضافات التي لا تدعم Cron من سطر الأوامر. أرسل السر في الترويسة X-Cron-Secret */
require __DIR__ . '/../app/bootstrap.php';
$secret = env('CRON_SECRET');
if (strlen($secret) < 24 || !hash_equals($secret, (string) ($_SERVER['HTTP_X_CRON_SECRET'] ?? ''))) { http_response_code(403); exit; }
define('SANAD_CRON_AUTHORIZED', true);
require __DIR__ . '/../app/check.php';
echo 'ok';
