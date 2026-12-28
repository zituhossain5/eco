<?php

/*
|--------------------------------------------------------------------------
| Multi-store platform (SaaS)
|--------------------------------------------------------------------------
|
| Off by default: the site then runs as one store on the .env database, exactly
| as before. When on, every web request is matched to a store by its domain
| (App\Http\Middleware\IdentifyMerchant) and uses only that store's database,
| cache, sessions, private files and settings. An unknown domain gets a 404.
|
*/

return [

    'enabled' => (bool) env('PLATFORM_ENABLED', false),

    // Stores get "<store>.<domain>"; the bare domain and the reserved names
    // below never belong to a store.
    'domain' => strtolower((string) env('PLATFORM_DOMAIN', '')),

    'reserved_subdomains' => ['www', 'admin', 'app', 'api', 'mail', 'webmail', 'cpanel', 'ftp', 'platform', 'system'],

    // Every subscription date is a calendar day in this time zone.
    'timezone' => 'Asia/Dhaka',

    'subscription' => [
        'default_length' => '1 year',
        'expiring_soon_days' => 30,
        'reminder_days' => [30, 15, 7, 3, 1],
        'methods' => ['bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank transfer', 'cash' => 'Cash'],
        // Shown to store owners on My Subscription; an empty one is left out. What is saved on the
        // system admin panel's Settings page comes first.
        'pay_to' => [
            'bkash' => env('PLATFORM_PAY_BKASH'),
            'nagad' => env('PLATFORM_PAY_NAGAD'),
            'bank' => env('PLATFORM_PAY_BANK'),
        ],
        'support' => [
            'phone' => env('PLATFORM_SUPPORT_PHONE'),
            'email' => env('PLATFORM_SUPPORT_EMAIL'),
        ],
    ],

    // Default server and login for store databases; a merchant row may override them.
    'store_db' => [
        'host' => env('STORE_DB_HOST', env('DB_HOST', '127.0.0.1')),
        'port' => env('STORE_DB_PORT', env('DB_PORT', '3306')),
        'username' => env('STORE_DB_USERNAME', env('DB_USERNAME', 'forge')),
        'password' => env('STORE_DB_PASSWORD', env('DB_PASSWORD', '')),
    ],

];
