<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Polar (polar.sh) payments
    |--------------------------------------------------------------------------
    |
    | ACCESS_TOKEN is an organization access token from Polar (Settings ->
    | Developers -> Access tokens). WEBHOOK_SECRET is the secret shown for the
    | webhook endpoint (starts with whsec_). PRODUCT_ID is the default product
    | used for invoices that have no hosting plan with its own product id
    | (for example domain-only invoices).
    |
    | All of these can also be saved in Admin -> Integrations -> Polar.
    |
    */

    'access_token' => env('POLAR_ACCESS_TOKEN', ''),

    'webhook_secret' => env('POLAR_WEBHOOK_SECRET', ''),

    'environment' => env('POLAR_ENVIRONMENT', 'sandbox'),

    'product_id' => env('POLAR_PRODUCT_ID', ''),

    'timeout' => (int) env('POLAR_TIMEOUT', 20),

];
