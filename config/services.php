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

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],


    // Logalyzer (log monitoring). Leave the URL or token empty to send nothing.
    'logalyzer' => [
        'url' => env('LOGALYZER_URL'),
        'token' => env('LOGALYZER_TOKEN'),
        'timeout' => max(0.1, min(5.0, (float) env('LOGALYZER_TIMEOUT', 1))),
        'project_id' => env('LOGALYZER_PROJECT_ID'),
        'environment' => env('LOGALYZER_ENVIRONMENT', env('APP_ENV', 'production')),
        // The standard channels, named like the other sites' (Chain Reaction): "<App>", "<App> Exceptions",
        // "<App> Server" and "<App> Frontend". Logalyzer creates each log group on its first entry.
        'channels' => [
            // The Laravel log stack (info and above): sharing events, refusals, rate-limit hits, ceiling rejections.
            'app' => env('LOGALYZER_LOG_NAME', env('LOGALYZER_APP_NAME', 'Nearly Home')),
            // Unhandled exceptions, with the route and player but no address or request body.
            'exceptions' => env('LOGALYZER_EXCEPTIONS_LOG_NAME', env('LOGALYZER_APP_NAME', 'Nearly Home').' Exceptions'),
            // Host health every minute, deploys and the heartbeat.
            'server' => env('LOGALYZER_SERVER_LOG_NAME', env('LOGALYZER_APP_NAME', 'Nearly Home').' Server'),
            // The game: error reports (/api/v1/reports) and game logs (/api/v1/logs).
            'frontend' => env('LOGALYZER_GAME_LOG_NAME', env('LOGALYZER_APP_NAME', 'Nearly Home').' Frontend'),
        ],
        // Channels the game may name in POST /api/v1/logs. The others are the server's own.
        'client_channels' => ['frontend'],
        // Optional Logalyzer heartbeat monitor ping URL; monitor:health pings it after each report.
        'heartbeat_url' => env('LOGALYZER_HEARTBEAT_URL'),
    ],

];
