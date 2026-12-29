<?php
/** SANAD BAY - الاتصال بـ Telegram Bot API (POST) */
require_once __DIR__ . '/bootstrap.php';

/** يحذف أزرار الروابط غير المضبوطة حتى لا يرفض Telegram الرسالة كاملة */
function clean_keyboard($rows) {
    $out = [];
    foreach ($rows as $row) {
        $r = [];
        foreach ($row as $b) {
            if (array_key_exists('url', $b) && !preg_match('#^(https?|tg)://.+#i', (string) $b['url'])) { continue; }
            $r[] = $b;
        }
        if ($r) { $out[] = $r; }
    }
    return $out;
}
function telegram_base() {
    $base = env('TELEGRAM_API_BASE');
    return ($base !== '' && is_testing()) ? rtrim($base, '/') : 'https://api.telegram.org';
}
function bot($method, $datas = []) {
    if ($method === 'answerCallbackQuery') { $GLOBALS['sanad_answered'] = true; }
    if (isset($datas['chat_id'])) { $GLOBALS['sanad_replied'][(string) $datas['chat_id']] = true; }
    if (isset($datas['reply_markup'])) {
        $m = json_decode($datas['reply_markup'], true);
        if (isset($m['inline_keyboard'])) {
            $m['inline_keyboard'] = clean_keyboard($m['inline_keyboard']);
            if ($m['inline_keyboard']) { $datas['reply_markup'] = json_encode($m); } else { unset($datas['reply_markup']); }
        }
    }
    foreach ($datas as $k => $v) { if (is_bool($v)) { $datas[$k] = $v ? 'true' : 'false'; } }
    $multipart = false;
    foreach ($datas as $v) { if ($v instanceof CURLFile) { $multipart = true; } }
    $ch = curl_init(telegram_base() . '/bot' . API_KEY . '/' . $method);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $multipart ? $datas : http_build_query($datas),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
    ]);
    $raw = curl_exec($ch);
    if ($raw === false) { log_event('telegram', "$method: " . curl_error($ch)); curl_close($ch); return null; }
    curl_close($ch);
    $res = json_decode($raw);
    if (!$res || empty($res->ok)) {
        $desc = $res->description ?? 'invalid response';
        // اسم عضو أو رابط يكسر تنسيق Markdown: أعد الإرسال كنص عادي بدل ضياع الرسالة
        if (isset($datas['parse_mode']) && stripos($desc, "parse entities") !== false) {
            unset($datas['parse_mode']);
            return bot($method, $datas);
        }
        log_event('telegram', "$method failed: $desc");
    }
    return $res;
}
