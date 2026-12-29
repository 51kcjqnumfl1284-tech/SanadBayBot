<?php
require_once __DIR__ . '/../providers.php';
class Api3 extends SmmProvider
{
    public $id = 3;
    public $api_url = 'https://kd1s.com/api/v2'; // API URL — المفتاح في .env : PROVIDER_3_KEY
}
