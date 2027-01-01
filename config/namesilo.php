<?php

return [

    /*
    |--------------------------------------------------------------------------
    | NameSilo domain registrar
    |--------------------------------------------------------------------------
    |
    | The API key comes from your NameSilo account (API Manager).
    | Environment: "live" or "sandbox".
    |
    | NameSilo Domain API (version 1, JSON):
    |   live    https://www.namesilo.com/api
    |   sandbox https://sandbox.namesilo.com/api
    |
    */

    'api_key' => env('NAMESILO_API_KEY', ''),

    'environment' => env('NAMESILO_ENV', 'sandbox'),

    'version' => env('NAMESILO_API_VERSION', '1'),

    'nameservers' => array_values(array_filter([
        env('NAMESILO_NS1', 'ns1.freenetly.com'),
        env('NAMESILO_NS2', 'ns2.freenetly.com'),
    ])),

    'timeout' => (int) env('NAMESILO_TIMEOUT', 20),

];
