<?php
/** صفحة الحالة العامة (ويستخدمها Railway لفحص الصحة). لا تعرض أي بيانات أو أسرار. */
require __DIR__ . '/../app/val.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$link = preg_match('/^[A-Za-z0-9_]{4,32}$/', $bot_username) ? 'https://t.me/' . $bot_username : '';
?>
<!doctype html>
<html lang="ar" dir="rtl">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>SANAD BAY | سند باي</title>
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0b0b0d;color:#f3e9cf;font-family:system-ui,sans-serif;text-align:center}
main{margin:24px;padding:40px 28px;border:1px solid #c9a227;border-radius:18px;max-width:420px}
h1{margin:0 0 4px;color:#d4af37;letter-spacing:4px;font-size:30px}
h2{margin:0 0 20px;font-weight:400}
p{line-height:1.8;color:#cfc6ad}
a{display:inline-block;margin-top:12px;padding:13px 30px;border-radius:10px;background:#d4af37;color:#0b0b0d;font-weight:700;text-decoration:none}
</style>
<main>
<h1>SANAD BAY</h1>
<h2>سند باي</h2>
<p><?= htmlspecialchars($slogan) ?></p>
<?php if ($link !== ''): ?><a href="<?= $link ?>">افتح البوت في Telegram</a><?php endif; ?>
</main>
</html>
