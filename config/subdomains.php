<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Free subdomains for hosting plans
    |--------------------------------------------------------------------------
    |
    | Customers can pick a free subdomain under one of these domains instead
    | of using their own domain, for example site.netly.im. Add a wildcard DNS
    | record for the base domain at your DNS provider: type A, host *, value =
    | the IP address of your hosting server. The admin can change the list and
    | turn the feature on or off in Admin -> Settings.
    |
    */

    'enabled' => (bool) env('SUBDOMAIN_ENABLED', true),

    'bases' => array_values(array_filter(array_map(
        fn (string $base): string => strtolower(trim($base)),
        explode(',', (string) env('SUBDOMAIN_BASES', 'netly.im')),
    ))),

    'min_label' => 3,

    'max_label' => 30,

    // IP address of the hosting server. New subdomains must point here.
    // The admin can change it in Admin -> Settings.
    'hosting_ip' => (string) env('SUBDOMAIN_HOSTING_IP', '66.29.148.193'),

    // How many free subdomains one account can have. 0 means none.
    'limit_free' => (int) env('SUBDOMAIN_LIMIT_FREE', 1),

    'limit_paid' => (int) env('SUBDOMAIN_LIMIT_PAID', 3),

    // Labels nobody can order. These names are for you or for system services.
    // The list also blocks brand names and names that are used for phishing.
    'reserved' => [
        'www', 'mail', 'smtp', 'imap', 'pop', 'pop3', 'webmail', 'mx',
        'cpanel', 'whm', 'panel', 'admin', 'api', 'app', 'dns', 'ns', 'ns1', 'ns2', 'ns3',
        'ftp', 'autodiscover', 'autoconfig', 'support', 'help', 'billing', 'status',
        'docs', 'blog', 'cdn', 'dev', 'staging', 'test', 'demo', 'shop', 'store',
        'login', 'account', 'accounts', 'my', 'portal', 'vpn', 'remote', 'server',
        'host', 'hosting', 'web', 'localhost', 'ssl', 'secure', 'signin', 'signup',
        'verify', 'verification', 'wallet', 'bank', 'banks', 'banking', 'pay', 'payment',
        'payments', 'paypal', 'stripe', 'visa', 'mastercard', 'crypto', 'gov', 'police',
        'freenetly', 'netly', 'netlyim', 'apple', 'icloud', 'google', 'gmail', 'microsoft',
        'outlook', 'office', 'amazon', 'aws', 'facebook', 'instagram', 'whatsapp', 'netflix',
        'discord', 'steam', 'coinbase', 'binance',
    ],

];
