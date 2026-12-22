<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Recording storage (Google Drive)
    |--------------------------------------------------------------------------
    |
    | Each organization connects its own Google account; recordings go straight from the host's
    | browser to that Drive. New providers: implement DriveGateway, add a create{Name}Driver()
    | method in DriveManager, then a section below.
    |
    */

    'default' => env('DRIVE_DRIVER', 'google'),

    // The page Google sends people back to; must be listed in the OAuth client's redirect URIs.
    'redirect_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/').'/app/drive/callback',

    'root_folder' => 'Cirvo Recordings',

    'drivers' => [

        // https://console.cloud.google.com → APIs & Services → Credentials → OAuth client (Web application).
        'google' => [
            'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
            'timeout' => 15,
        ],

    ],

];
