<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default media driver
    |--------------------------------------------------------------------------
    |
    | The real-time audio / video service behind the virtual office (SRS: "real-time audio/video
    | provider"). Supported: "livekit" (LiveKit Cloud or self-hosted). New providers: implement
    | MediaGateway, add a create{Name}Driver() method in MediaManager, then a section below.
    |
    */

    'default' => env('MEDIA_DRIVER', 'livekit'),

    // How long a media token stays valid for joining. A joined participant is not cut off when it
    // expires (the media server refreshes it); leaving a space removes them instead.
    'token_ttl_seconds' => (int) env('MEDIA_TOKEN_TTL', 900),

    'drivers' => [

        // https://docs.livekit.io — the API key and secret must stay server-side.
        'livekit' => [
            'url' => env('LIVEKIT_URL'),
            'api_key' => env('LIVEKIT_API_KEY'),
            'api_secret' => env('LIVEKIT_API_SECRET'),
            'timeout' => 10,
        ],

    ],

];
