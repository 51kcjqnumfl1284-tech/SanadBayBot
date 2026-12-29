<?php
/** SANAD BAY - الهوية والإعدادات. القيم السرية والروابط تُقرأ من .env */
require_once __DIR__ . '/bootstrap.php';

$API_KEY = env('BOT_TOKEN');9190283968:AAEzxV9k5DAiS_vsK4tX1o0Kdg3ifJ5HScY
$admin_id = env('ADMIN_ID', '8825820386'); #المدير الرئيسي
$adminss = array_values(array_unique(array_filter(array_map('trim',
    explode(',', $admin_id . ',' . env('EXTRA_ADMIN_IDS'))), 'is_user_id'))); #الأدمنز
$dev = $admin_id; #مستلم إشعارات المدير الرئيسي

// الاسم الحقيقي من getMe (يكتبه bin/boot.php) له الأولوية على متغير البيئة
$bot_username = ltrim(trim(data_read('bot_username.txt')) ?: env('BOT_USERNAME'), '@');
$add_balance = env('SUPPORT_URL'); #التواصل للشحن
$ch_bot = env('BOT_CHANNEL_URL'); #قناة البوت
$channel = env('ORDERS_CHANNEL_URL'); #رابط قناة الطلبات
$ch = env('ORDERS_CHANNEL_ID'); #معرف قناة الإثبات (@name أو -100...)
$name_bot = 'SANAD BAY | سند باي';
$slogan = 'سند باي.. ثقة تليق بك، وتميز يتجاوز التوقعات.';
$url_bot = $bot_username !== '' ? 'https://t.me/' . $bot_username : ''; #رابط البوت
$link_invite = $bot_username !== '' ? $url_bot . '?start=' : ''; #رابط الدعوة
$ban_num = ["\+1", "\+380", "\+62", "\+7", "\+380", "\+77", "\+86", "\+63", "\+62", "\+60", "\+254", "\+255", "\+34", "\+972", "\+854", "\+94", "\+261", "\+234", "\+91", "\+353", "\+225", "\+381", "\+994", "\+1", "\+233", "\+54", "\+237", "\+235", "\+49", "\+370", "\+46", "\+31", "\+371", "\+43", "\+66", "\+52", "\+34", "\+98", "\+880", "\+221", "\+420", "\+94", "\+51", "\+92", "\+64", "\+224", "\+976", "\+55", "\+93", "\+256", "\+357", "\+33", "\+678", "\+32", "\+39", "\+387", "\+53", "\+232", "\+351", "\+257", "\+229", "\+995", "\+30", "\+231", "\+266", "\+960", "\+41", "\+47", "\+61", "\+211", "\+81", "\+248"]; #الدول المحظورة
