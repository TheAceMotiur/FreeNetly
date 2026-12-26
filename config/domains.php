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

    'registration_years' => 1,

];
