<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Shared billing API
    |--------------------------------------------------------------------------
    |
    | Other apps (for example OneNetly Billing on onenetly.com) use this key
    | to create and update invoices through /api/v1/billing. Make the key in
    | Admin -> Integrations -> Shared billing API, or set BILLING_API_KEY in
    | the .env file. Send it as "Authorization: Bearer <key>".
    |
    */

    'api_key' => env('BILLING_API_KEY', ''),

];
