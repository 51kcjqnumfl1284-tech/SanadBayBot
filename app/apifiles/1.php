<?php
require_once __DIR__ . '/../providers.php';
class Api extends SmmProvider
{
    public $id = 1;
    public $api_url = 'https://smmel7ot.com/api/v2'; // API URL — المفتاح في .env : PROVIDER_1_KEY
}
