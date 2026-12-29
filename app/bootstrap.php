<?php
/** SANAD BAY - الإعدادات والسجلات والأقفال والتخزين الآمن. */
if (defined('SANAD_ROOT')) { return; }
define('SANAD_ROOT', dirname(__DIR__));

/** متغيرات الخادم لها الأولوية على ملف .env */
function env($key, $default = '') {
    static $file = null;
    if ($file === null) {
        $file = [];
        $path = getenv('SANAD_ENV_FILE') ?: SANAD_ROOT . '/.env';
        if (is_readable($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) { continue; }
                list($k, $v) = explode('=', $line, 2);
                $file[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }
    $v = getenv($key);
    if ($v === false) { $v = $file[$key] ?? ''; }
    return $v === '' ? $default : $v;
}
function is_testing() { return env('APP_ENV', 'production') === 'testing'; }

define('SANAD_STORAGE', rtrim(env('SANAD_STORAGE', SANAD_ROOT . '/storage'), '/'));
foreach (['', '/data', '/files', '/logs', '/locks'] as $d) {
    if (!is_dir(SANAD_STORAGE . $d)) { @mkdir(SANAD_STORAGE . $d, 0700, true); }
}

/* ---------- اتصال قاعدة البيانات ---------- */
/** القواعد الخارجية (مثل TiDB Cloud) تشترط TLS */
function db_ssl() {
    return in_array(strtolower(env('DB_SSL')), ['1', 'true', 'on', 'required'], true)
        || substr(env('DB_HOST'), -14) === '.tidbcloud.com';
}
function db_ssl_ca() { return env('DB_SSL_CA', '/etc/ssl/certs/ca-certificates.crt'); }
function db_open() {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $c = mysqli_init();
    mysqli_options($c, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    if (db_ssl()) { mysqli_ssl_set($c, null, null, db_ssl_ca(), null, null); }
    mysqli_real_connect($c, env('DB_HOST', 'localhost'), env('DB_USER'), env('DB_PASSWORD'), env('DB_NAME'),
        (int) env('DB_PORT', 3306), null, db_ssl() ? MYSQLI_CLIENT_SSL : 0);
    mysqli_set_charset($c, 'utf8mb4');
    return $c;
}

/* ---------- السجلات: لا تُكتب الأسرار أبداً ---------- */
function redact($s) {
    foreach (['BOT_TOKEN', 'DB_PASSWORD', 'WEBHOOK_SECRET', 'CRON_SECRET', 'PROVIDER_1_KEY', 'PROVIDER_2_KEY',
              'PROVIDER_3_KEY', 'PROVIDER_4_KEY', 'PROVIDER_5_KEY', 'PROVIDER_6_KEY'] as $k) {
        $v = env($k);
        if (strlen($v) >= 4) { $s = str_replace($v, "[$k]", $s); }
    }
    return preg_replace('/\d{6,}:[A-Za-z0-9_-]{30,}/', '[TOKEN]', $s);
}
function log_event($level, $message, array $ctx = []) {
    $line = date('c') . " [$level] " . $message . ($ctx ? ' ' . json_encode($ctx, JSON_UNESCAPED_UNICODE) : '');
    @file_put_contents(SANAD_STORAGE . '/logs/app-' . date('Y-m') . '.log', redact($line) . "\n", FILE_APPEND | LOCK_EX);
    error_log(redact($line)); // يظهر في سجلات Railway
}
ini_set('display_errors', '0');
error_reporting(env('SANAD_DEBUG') ? E_ALL : (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR));
set_error_handler(function ($no, $msg, $file, $line) {
    if (error_reporting() & $no) { log_event('php', "$msg @ " . basename($file) . ":$line"); }
    return true;
});
set_exception_handler(function ($e) {
    log_event('error', get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    if (PHP_SAPI === 'cli') { fwrite(STDERR, "error: see logs\n"); exit(1); }
    http_response_code(200); // لا نطلب من Telegram إعادة إرسال تحديث قد يكون نُفّذ جزئياً
});

/* ---------- الأقفال والملفات ---------- */
function sanad_lock($name, $blocking = true) {
    $h = fopen(SANAD_STORAGE . '/locks/' . preg_replace('/[^A-Za-z0-9_-]/', '', $name) . '.lock', 'c');
    if (!$h || !flock($h, LOCK_EX | ($blocking ? 0 : LOCK_NB))) { return false; }
    return $h;
}
function data_path($name) { return SANAD_STORAGE . '/data/' . $name; }
function data_read($name) { $p = data_path($name); return is_file($p) ? (string) file_get_contents($p) : ''; }
function data_lines($name) { return array_values(array_filter(array_map('trim', explode("\n", data_read($name))), 'strlen')); }
function data_append($name, $value) { file_put_contents(data_path($name), $value . "\n", FILE_APPEND | LOCK_EX); }
function data_json($name, $assoc = false) {
    $d = json_decode(data_read($name), $assoc);
    return $d === null ? ($assoc ? [] : new stdClass()) : $d;
}
/** كتابة ذرية: لا يبقى ملف نصف مكتوب عند انقطاع الخادم */
function data_write($name, $content) {
    $tmp = data_path($name) . '.' . getmypid() . '.tmp';
    file_put_contents($tmp, $content);
    rename($tmp, data_path($name));
}
/** تعديل مفتاح واحد تحت قفل حتى لا يمحو مستخدم حالة مستخدم آخر */
function state_put($name, $key, $value) {
    $lock = sanad_lock('file-' . basename($name, '.json'));
    $all = data_json($name, true);
    if ($value === null) { unset($all[$key]); } else { $all[$key] = $value; }
    data_write($name, json_encode((object) $all));
    flock($lock, LOCK_UN);
}
function data_remove_line($name, $value) {
    $lock = sanad_lock('file-' . basename($name, '.txt'));
    $left = array_filter(data_lines($name), function ($l) use ($value) { return $l !== (string) $value; });
    data_write($name, $left ? implode("\n", $left) . "\n" : '');
    flock($lock, LOCK_UN);
}

/** true ما دام المستخدم ضمن الحد المسموح */
function rate_ok($user, $max, $window) {
    $h = fopen(SANAD_STORAGE . '/locks/rate_' . preg_replace('/\D/', '', (string) $user), 'c+');
    if (!$h || !flock($h, LOCK_EX)) { return true; }
    $times = array_filter(explode(',', (string) stream_get_contents($h)), function ($t) use ($window) { return (int) $t > time() - $window; });
    $ok = count($times) < $max;
    if ($ok) { $times[] = time(); }
    ftruncate($h, 0); rewind($h); fwrite($h, implode(',', $times)); fclose($h);
    return $ok;
}

/* ---------- المدخلات ---------- */
function is_amount($s) { return is_string($s) && preg_match('/^\d{1,9}(\.\d{1,6})?$/', $s) === 1; }
function is_user_id($s) { return is_string($s) && preg_match('/^\d{4,15}$/', $s) === 1; }
function is_order_link($s) {
    if (!is_string($s) || strlen($s) > 500) { return false; }
    if (preg_match('/^@[A-Za-z0-9_]{3,32}$/', $s)) { return true; }
    return preg_match('#^https?://[^\s<>"\'`\[\]()*]+$#i', $s) === 1 && filter_var($s, FILTER_VALIDATE_URL) !== false;
}
