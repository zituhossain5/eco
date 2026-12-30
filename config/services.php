<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('GOOGLE_REDIRECT_URI'),
    ],

    'facebook' => [
        'access_token'  => env('FACEBOOK_ACCESS_TOKEN'),
        'pixel_id'      => env('FACEBOOK_PIXEL_ID'),
        'test_event_code' => env('FACEBOOK_TEST_EVENT_CODE'),
        'app_id'        => env('FACEBOOK_APP_ID'),
        'app_secret'    => env('FACEBOOK_APP_SECRET'),
        // Socialite fields
        'client_id'     => env('FACEBOOK_APP_ID'),
        'client_secret' => env('FACEBOOK_APP_SECRET'),
        'redirect'      => env('FACEBOOK_REDIRECT_URI'),
    ],

    'bdcourier' => [
        'api_key' => env('BDCOURIER_API_KEY'),
    ],

    // Fallback only while the platform is off; stores use their uddoktapay payment_gateways row.
    'uddoktapay' => [
        'api_key' => env('UDDOKTAPAY_API_KEY'),
        'api_url' => env('UDDOKTAPAY_API_URL'),
    ],

    /*
    | Steadfast public tracking link — %s = tracking_code (ইউআরএল টেম্পলেট ওভাররাইড: .env থেকে STEADFAST_PUBLIC_TRACK_URL)
    */
    'steadfast' => [
        'public_track_url_pattern' => env('STEADFAST_PUBLIC_TRACK_URL', 'https://steadfast.com.bd/t/%s'),
    ],

];
