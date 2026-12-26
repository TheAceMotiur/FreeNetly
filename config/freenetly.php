<?php

return [

    /*
    |--------------------------------------------------------------------------
    | FreeNetly Control Panel (WHM / cPanel)
    |--------------------------------------------------------------------------
    |
    | URL is the address of your WHM panel (for example
    | https://146.103.57.218:2087). USERNAME is the WHM login name (root or a
    | reseller). PASSWORD is that WHM password. TOKEN is an optional WHM API
    | token (WHM -> Development -> Manage API Tokens). When a token is set it
    | is used instead of the password.
    |
    | A token WITHOUT a username uses the legacy FreeNetly JSON API (/api/v1)
    | with "Authorization: Bearer fn_...".
    |
    | INSECURE skips the SSL certificate check for panels with a self-signed
    | certificate.
    |
    */

    'url' => env('FREENETLY_URL', ''),

    'username' => env('FREENETLY_USERNAME', ''),

    'password' => env('FREENETLY_PASSWORD', ''),

    'token' => env('FREENETLY_TOKEN', ''),

    'insecure' => (bool) env('FREENETLY_INSECURE', false),

    'timeout' => (int) env('FREENETLY_TIMEOUT', 20),

];
