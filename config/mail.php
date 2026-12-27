<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send any email
    | messages sent by your application. Alternative mailers may be setup
    | and used as needed; however, this mailer will be used by default.
    |
    */

    'default' => env('MAIL_MAILER', 'smtp'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers to be used while
    | sending an e-mail. You will specify which one you are using for your
    | mailers below. You are free to add additional mailers as required.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses",
    |            "postmark", "log", "array", "failover"
    |
    */

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'host' => env('MAIL_HOST', 'mail.digitaltoolsbd.com'),
            'port' => env('MAIL_PORT', 587),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN'),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'mailgun' => [
            'transport' => 'mailgun',
        ],

        'postmark' => [
            'transport' => 'postmark',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        // Mail from the platform to store owners (subscription reminders). The stores' own mail
        // settings (StoreSetting::applyMailConfig) never touch this one.
        'platform' => [
            'transport' => env('PLATFORM_MAIL_MAILER', env('MAIL_MAILER', 'smtp')),
            'host' => env('PLATFORM_MAIL_HOST', env('MAIL_HOST')),
            'port' => env('PLATFORM_MAIL_PORT', env('MAIL_PORT', 587)),
            'encryption' => env('PLATFORM_MAIL_ENCRYPTION', env('MAIL_ENCRYPTION', 'tls')),
            'username' => env('PLATFORM_MAIL_USERNAME', env('MAIL_USERNAME')),
            'password' => env('PLATFORM_MAIL_PASSWORD', env('MAIL_PASSWORD')),
            'timeout' => 15,
            'from' => [
                'address' => env('PLATFORM_MAIL_FROM_ADDRESS', env('MAIL_FROM_ADDRESS')),
                'name' => env('PLATFORM_MAIL_FROM_NAME', env('MAIL_FROM_NAME')),
            ],
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all e-mails sent by your application to be sent from
    | the same address. Here, you may specify a name and address that is
    | used globally for all e-mails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'info@digitaltoolsbd.com'),
        'name' => env('MAIL_FROM_NAME', 'Digitaltoolsbd'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Contact Form Recipient
    |--------------------------------------------------------------------------
    |
    | Inbox that receives the storefront "Contact Us" form submissions.
    |
    */

    // Empty: contact-form mail goes to the email in admin → Site Settings → Contact.
    'contact_to' => env('MAIL_CONTACT_TO'),

    /*
    |--------------------------------------------------------------------------
    | Markdown Mail Settings
    |--------------------------------------------------------------------------
    |
    | If you are using Markdown based email rendering, you may configure your
    | theme and component paths here, allowing you to customize the design
    | of the emails. Or, you may simply stick with the Laravel defaults!
    |
    */

    'markdown' => [
        'theme' => 'default',

        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],

];
