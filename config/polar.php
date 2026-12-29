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

    /*
    | Polar card fees. Domain sale prices include these fees:
    | sale price = (NameSilo cost + profit + fixed fee) / (1 - percent / 100).
    | Change these values if Polar changes its fee.
    */

    'fee_percent' => (float) env('POLAR_FEE_PERCENT', 4.00),

    'fee_fixed' => (float) env('POLAR_FEE_FIXED', 0.40),

    'timeout' => (int) env('POLAR_TIMEOUT', 20),

];
