<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default SMS driver
    |--------------------------------------------------------------------------
    |
    | Which provider sends SMS messages. Switching provider is a one-line change.
    | Supported: "log" (development, writes to the log), "sms_misr", "vonage".
    | New providers: add a class implementing SmsGateway + a create{Name}Driver()
    | method in SmsManager, then a section below.
    |
    */

    'default' => env('SMS_DRIVER', 'log'),

    'drivers' => [

        'log' => [
            'channel' => env('SMS_LOG_CHANNEL'),
        ],

        // https://smsmisr.com — Egyptian provider. Credentials must stay server-side.
        'sms_misr' => [
            'url' => env('SMS_MISR_URL', 'https://smsmisr.com/api/SMS/'),
            'username' => env('SMS_MISR_USERNAME'),
            'password' => env('SMS_MISR_PASSWORD'),
            'sender' => env('SMS_MISR_SENDER'),
            // 1 = live, 2 = test environment
            'environment' => (int) env('SMS_MISR_ENVIRONMENT', 2),
            'success_code' => env('SMS_MISR_SUCCESS_CODE', '1901'),
            'timeout' => 15,
        ],

        // https://developer.vonage.com/en/api-reference/sms
        'vonage' => [
            'url' => env('VONAGE_SMS_URL', 'https://rest.nexmo.com/sms/json'),
            'key' => env('VONAGE_KEY'),
            'secret' => env('VONAGE_SECRET'),
            'from' => env('VONAGE_SMS_FROM', 'Cirvo'),
            'timeout' => 15,
        ],

    ],

];
