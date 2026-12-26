<?php

return [

    /*
    |--------------------------------------------------------------------------
    | ResellerClub domain registrar
    |--------------------------------------------------------------------------
    |
    | Reseller ID and API key come from your ResellerClub control panel.
    | Environment: "sandbox", "test" or "live".
    |
    | Legacy HTTP API endpoints:
    |   live    https://httpapi.com/api
    |   test    https://test.httpapi.com/api
    |   sandbox https://sandbox.httpapi.com/api
    |
    */

    'reseller_id' => env('RESELLERCLUB_RESELLER_ID', ''),

    'api_key' => env('RESELLERCLUB_API_KEY', ''),

    'environment' => env('RESELLERCLUB_ENV', 'sandbox'),

    'nameservers' => array_values(array_filter([
        env('RESELLERCLUB_NS1', 'ns1.onenetly.com'),
        env('RESELLERCLUB_NS2', 'ns2.onenetly.com'),
    ])),

    'invoice_option' => env('RESELLERCLUB_INVOICE_OPTION', 'NoInvoice'),

    'lang_pref' => env('RESELLERCLUB_LANG_PREF', 'en'),

    'timeout' => (int) env('RESELLERCLUB_TIMEOUT', 20),

];
