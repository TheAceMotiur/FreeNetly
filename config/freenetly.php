<?php

return [

    /*
    |--------------------------------------------------------------------------
    | FreeNetly Control Panel
    |--------------------------------------------------------------------------
    |
    | URL is the address of your FreeNetly panel (for example
    | https://panel.example.com:2087). TOKEN is an API token with read and
    | write access. Create one in the FreeNetly admin panel on the API page
    | (Admin -> API) or on the user panel API page for an account token.
    |
    */

    'url' => env('FREENETLY_URL', ''),

    'token' => env('FREENETLY_TOKEN', ''),

    'timeout' => (int) env('FREENETLY_TIMEOUT', 15),

];
