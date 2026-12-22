<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    // Transactional email over HTTPS (MAIL_MAILER=brevo), for hosts that block SMTP ports.
    'brevo' => [
        'key' => env('BREVO_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Virtual office world server (Node, separate repo). Clients connect to `url` with a ticket signed with
    // `ticket_secret`; the world server calls the internal API with `service_key`. Same values on both sides.
    'world' => [
        'url' => env('WORLD_URL', 'ws://localhost:8090'),
        'ticket_secret' => env('WORLD_TICKET_SECRET'),
        'service_key' => env('WORLD_SERVICE_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
