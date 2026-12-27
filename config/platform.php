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

    // Default server and login for store databases; a merchant row may override them.
    'store_db' => [
        'host' => env('STORE_DB_HOST', env('DB_HOST', '127.0.0.1')),
        'port' => env('STORE_DB_PORT', env('DB_PORT', '3306')),
        'username' => env('STORE_DB_USERNAME', env('DB_USERNAME', 'forge')),
        'password' => env('STORE_DB_PASSWORD', env('DB_PASSWORD', '')),
    ],

];
