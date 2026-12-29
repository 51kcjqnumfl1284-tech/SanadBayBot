<?php
require_once __DIR__ . '/../providers.php';
class Api4 extends SmmProvider
{
    public $id = 4;
    public $api_url = 'https://snmspeedpanel.com/api/v2'; // API URL — المفتاح في .env : PROVIDER_4_KEY
}
