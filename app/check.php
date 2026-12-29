<?php
/** SANAD BAY - متابعة الطلبات المعلقة (يشغَّل بـ Cron من سطر الأوامر) */
require_once __DIR__ . '/val.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/providers.php';

if (PHP_SAPI !== 'cli' && !defined('SANAD_CRON_AUTHORIZED')) { http_response_code(403); exit; }
if (!defined('API_KEY')) { define('API_KEY', $API_KEY); }

$run_lock = sanad_lock('cron', false);
if (!$run_lock) { return; } // تشغيل سابق لم ينتهِ

require_once __DIR__ . '/sql_class.php';

$my_bot = clean_keyboard([[['text' => $name_bot, 'url' => $url_bot]]]);
$limit = max(1, (int) env('CRON_BATCH', 5));
$sq = $sql->sql_readarray('order_waiting');
shuffle($sq);

foreach (array_slice($sq, 0, $limit) as $array) {
    $api = provider($array['api']);
    if (!$api) { log_event('cron', 'unknown provider', ['order' => $array['order_id']]); continue; }
    $status = $api->status($array['order_id']);
    $stut = is_object($status) ? (string) ($status->status ?? '') : '';
    if ($stut === 'Cancelled') { $stut = 'Canceled'; }
    if (!in_array($stut, ['Completed', 'Canceled', 'Partial'], true)) {
        if (isset($status->error)) { log_event('cron', 'provider error', ['api' => $array['api'], 'order' => $array['order_id'], 'error' => $status->error]); }
        continue;
    }
    if ($stut === 'Partial' && !is_numeric($status->remains ?? null)) { continue; }
    try {
        $o = close_order($sql, $array['api'], $array['order_id'], $stut, $status->remains ?? 0);
    } catch (Throwable $e) {
        log_event('cron', 'close failed: ' . $e->getMessage(), ['order' => $array['order_id']]);
        continue;
    }
    if (!$o) { continue; }
    log_event('order', $stut, ['api' => $array['api'], 'order' => $array['order_id'], 'refund' => $o['refund']]);
    $capt = $o['final_caption'];
    if ($ch !== '' && $o['ms_channel']) {
        bot('editmessagetext', ['chat_id' => $ch, 'message_id' => $o['ms_channel'], 'text' => $capt, 'parse_mode' => 'markdown',
            'disable_web_page_preview' => true, 'reply_markup' => json_encode(['inline_keyboard' => $my_bot])]);
    }
    bot('sendMessage', ['chat_id' => $o['user'], 'text' => $capt, 'parse_mode' => 'markdown',
        'disable_web_page_preview' => true, 'reply_to_message_id' => $o['ms_user'], 'allow_sending_without_reply' => true]);
    foreach ($adminss as $one) {
        bot('sendMessage', ['chat_id' => $one, 'text' => $capt, 'parse_mode' => 'markdown', 'disable_web_page_preview' => true]);
    }
}

// تنبيه بالطلبات المحجوزة التي بقيت دون نتيجة (انقطاع أثناء الإرسال)
$stuck = $sql->query("SELECT id FROM sanad_order_intents WHERE status='reserved' AND created_at < (NOW() - INTERVAL 10 MINUTE)");
foreach ($stuck as $s) {
    if ($sql->query("UPDATE sanad_order_intents SET status='unknown' WHERE id=? AND status='reserved'", [$s['id']]) === 1) {
        foreach ($adminss as $one) {
            bot('sendMessage', ['chat_id' => $one, 'text' => "⚠️ طلب معلق يحتاج مراجعة يدوية رقم {$s['id']}\nأرسل /pending"]);
        }
    }
}
$sql->query('DELETE FROM sanad_processed_updates WHERE created_at < (NOW() - INTERVAL 7 DAY)');
data_write('cron_last_run.txt', date('c'));
flock($run_lock, LOCK_UN);
