<?php
/** SANAD BAY - العميل المشترك للمزودين الستة */
require_once __DIR__ . '/bootstrap.php';

class SmmProvider
{
    public $api_url = '';
    public $api_key = '';
    public $id = 0;
    /** true إذا تأكدنا أن آخر طلب لم يصل إلى المزود */
    public $not_sent = false;

    public function __construct() {
        $this->api_key = env("PROVIDER_{$this->id}_KEY");
        $url = env("PROVIDER_{$this->id}_URL");
        if ($url !== '' && (stripos($url, 'https://') === 0 || is_testing())) { $this->api_url = $url; }
    }
    public function host() { return parse_url($this->api_url, PHP_URL_HOST); }
    public function configured() { return $this->api_key !== ''; }

    public function order($data) { return $this->call(array_merge(['action' => 'add'], $data)); }
    public function status($order_id) { return $this->call(['action' => 'status', 'order' => $order_id]); }
    public function multiStatus($order_ids) { return $this->call(['action' => 'status', 'orders' => implode(',', (array) $order_ids)]); }
    public function services() { return $this->call(['action' => 'services']); }
    public function balance() { return $this->call(['action' => 'balance']); }

    private function call(array $post) {
        $this->not_sent = false;
        if (!$this->configured()) { $this->not_sent = true; return null; }
        $ch = curl_init($this->api_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['key' => $this->api_key] + $post),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => (int) env('PROVIDER_TIMEOUT', 25),
            CURLOPT_USERAGENT => 'SanadBay/1.0',
        ]);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $this->not_sent = curl_getinfo($ch, CURLINFO_REQUEST_SIZE) == 0;
            log_event('provider', "api {$this->id} {$post['action']}: " . curl_error($ch));
            curl_close($ch);
            return null;
        }
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode($raw);
        if ($json === null) { log_event('provider', "api {$this->id} {$post['action']}: invalid response HTTP $code"); }
        return $json;
    }
}

/** يعيد كائن المزود 1..6 أو null */
function provider($n) {
    if (!preg_match('/^[1-6]$/', (string) $n)) { return null; }
    require_once __DIR__ . "/apifiles/$n.php";
    $class = $n == 1 ? 'Api' : "Api$n";
    return new $class();
}
