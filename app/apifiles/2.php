<?php
require_once __DIR__ . '/../providers.php';
class Api2 extends SmmProvider
{
    public $id = 2;
    public $api_url = 'https://el7ot-bot.socpanel.com/api/v2'; // API URL — المفتاح في .env : PROVIDER_2_KEY
}
