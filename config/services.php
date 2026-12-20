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

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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

    // Google Map Tiles API for the street maps; empty = OpenStreetMap (GoogleMapTilesController).
    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'api_url' => 'https://api.telegram.org/bot',
        'timeout' => 30,
    ],

    // Developer alerts (health checks, failed/late scheduled tasks). Use a
    // separate chat from the business notifications above; the bot token
    // falls back to TELEGRAM_BOT_TOKEN when no dedicated bot is set.
    'monitoring_telegram' => [
        'bot_token' => env('MONITORING_TELEGRAM_BOT_TOKEN', env('TELEGRAM_BOT_TOKEN')),
        'chat_id' => env('MONITORING_TELEGRAM_CHAT_ID'),
        'api_url' => 'https://api.telegram.org/bot',
        'timeout' => 10,
    ],

    // Push notifications to the mobile app (App\Services\ExpoPushService).
    // The access token is only needed when "enhanced push security" is on in the Expo dashboard.
    'expo' => [
        'push_url' => env('EXPO_PUSH_URL', 'https://exp.host/--/api/v2/push/send'),
        'access_token' => env('EXPO_ACCESS_TOKEN'),
        'timeout' => env('EXPO_PUSH_TIMEOUT', 15),
    ],

    // Newest mobile APK, read by the app to remind users to update (AppVersionController).
    // Empty latest_version = no reminder.
    'mobile_app' => [
        'repo' => env('MOBILE_APP_REPO'),
        'token' => env('MOBILE_APP_GITHUB_TOKEN'),
        'notes' => env('MOBILE_APP_NOTES'),
    ],

    'jars' => [
        'photo_max_size' => env('MAX_FILE_SIZE', 20971520), // 20MB
        'allowed_mime_types' => [
            'image/jpeg',
            'image/png',
            'image/jpg',
            'image/gif',
            'image/webp',
            'application/pdf',
        ],
        'sla_tracer_hours' => env('JARS_SLA_TRACER_HOURS', 24),
        'sla_cgp_hours' => env('JARS_SLA_CGP_HOURS', 48),
        'sla_warning_hours' => env('JARS_SLA_WARNING_HOURS', 20),
    ],

    // Word (.docx) to PDF conversion with LibreOffice (App\Services\GotenbergService).
    // "gotenberg" is the compose service name in docker-compose(.prod).yml.
    'gotenberg' => [
        'url' => env('GOTENBERG_URL', 'http://gotenberg:3000'),
        'timeout' => env('GOTENBERG_TIMEOUT', 60),
    ],

    'keycloak' => [
        'client_id' => env('KEYCLOAK_CLIENT_ID'),
        'client_secret' => env('KEYCLOAK_CLIENT_SECRET'),
        'redirect' => env('KEYCLOAK_REDIRECT_URI'),
        'base_url' => env('KEYCLOAK_BASE_URL'),
        'realms' => env('KEYCLOAK_REALM'),

        'guzzle' => env('KEYCLOAK_CONNECT_TO') ?
            ['curl' => [CURLOPT_CONNECT_TO => [env('KEYCLOAK_CONNECT_TO')]]] : [],
    ],

];
