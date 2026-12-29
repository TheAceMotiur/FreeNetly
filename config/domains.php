<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Domain extensions and prices
    |--------------------------------------------------------------------------
    |
    | Prices are in USD for one year of registration.
    |
    */

    /*
    | Fallback prices, used until these extensions are imported from NameSilo.
    | Imported prices (cost + Polar fees + profit) replace these values.
    */

    'tlds' => [
        'com' => ['price' => 12.99, 'label' => 'The classic'],
        'net' => ['price' => 13.99, 'label' => 'For networks'],
        'org' => ['price' => 11.99, 'label' => 'For communities'],
        'io' => ['price' => 34.99, 'label' => 'For startups'],
        'dev' => ['price' => 15.99, 'label' => 'For developers'],
        'app' => ['price' => 14.99, 'label' => 'For products'],
        'xyz' => ['price' => 2.99, 'label' => 'For ideas'],
        'ai' => ['price' => 69.99, 'label' => 'For intelligence'],
    ],

    /*
    | Homepage highlights. Only these extensions appear in the homepage price
    | highlights after the NameSilo import. All imported extensions stay on
    | the domain search and price list pages.
    */

    'highlight_tlds' => ['com', 'net', 'org', 'io', 'dev', 'app', 'xyz', 'ai'],

    'labels' => [
        'com' => 'The classic',
        'net' => 'For networks',
        'org' => 'For communities',
        'io' => 'For startups',
        'dev' => 'For developers',
        'app' => 'For products',
        'xyz' => 'For ideas',
        'ai' => 'For intelligence',
        'co' => 'For companies',
        'biz' => 'For business',
        'info' => 'For information',
        'me' => 'For personal sites',
        'site' => 'For websites',
        'online' => 'For online brands',
        'store' => 'For shops',
        'shop' => 'For online stores',
        'tech' => 'For technology',
        'cloud' => 'For cloud projects',
        'pro' => 'For professionals',
        'name' => 'For your name',
    ],

    /*
    | Profit in USD on each domain sale, on top of the NameSilo cost and the
    | Polar card fee. Polar's fee percentage and fixed fee are in config/polar.php.
    */

    'profit' => (float) env('DOMAIN_PROFIT', 1.00),

    'registration_years' => 1,

];
