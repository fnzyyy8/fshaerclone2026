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

    // 'google_drive' => [
    //     'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
    //     'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
    //     'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
    //     'folder_id' => env('GOOGLE_DRIVE_FOLDER_ID'),
    //     'service_account_json' => env('GOOGLE_DRIVE_SERVICE_ACCOUNT_JSON'),
    // ],

    'google_drive' => [
        'enabled' => env('GOOGLE_DRIVE_ENABLED', true),

        // Service Account (Recommended - never expires)
        'service_account_json' => env('GOOGLE_DRIVE_SERVICE_ACCOUNT_JSON'),

        // OAuth Credentials (Fallback)
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),

        // Drive Settings
        'folder_id' => env('GOOGLE_DRIVE_FOLDER_ID'),
        'supports_all_drives' => env('GOOGLE_DRIVE_SUPPORTS_ALL_DRIVES', true),
    ],

    'google_sheets' => [
        'enabled' => env('GOOGLE_SHEETS_ENABLED', true),
        'spreadsheet_id' => env('GOOGLE_SHEETS_SPREADSHEET_ID'),
        'credentials_path' => env('GOOGLE_SHEETS_CREDENTIALS_PATH', storage_path('app/google/service-account.json')),
        'sheet_name_pe' => env('GOOGLE_SHEETS_SHEET_NAME_PE', 'PE'),
        'sheet_name_joint' => env('GOOGLE_SHEETS_SHEET_NAME_JOINT', 'Joint Data'),
        'sync_mode' => env('GOOGLE_SHEETS_SYNC_MODE', 'realtime'), // realtime or batch
        'batch_interval_minutes' => env('GOOGLE_SHEETS_BATCH_INTERVAL', 30),
        'sheet_name_calon_pelanggan' => env('GOOGLE_SHEETS_SHEET_NAME_CALON_PELANGGAN', 'Pilot KSM'),
    ],

    // Push notifications to the mobile app (App\Services\ExpoPushService).
    // The access token is only needed when "enhanced push security" is on in the Expo dashboard.
    'expo' => [
        'push_url' => env('EXPO_PUSH_URL', 'https://exp.host/--/api/v2/push/send'),
        'access_token' => env('EXPO_ACCESS_TOKEN'),
        'timeout' => env('EXPO_PUSH_TIMEOUT', 15),
    ],

    'aergas' => [
        'photo_max_size' => env('MAX_FILE_SIZE', 20971520), // 20MB
        'allowed_mime_types' => [
            'image/jpeg',
            'image/png',
            'image/jpg',
            'image/gif',
            'image/webp',
            'application/pdf',
        ],
        'sla_tracer_hours' => env('AERGAS_SLA_TRACER_HOURS', 24),
        'sla_cgp_hours' => env('AERGAS_SLA_CGP_HOURS', 48),
        'sla_warning_hours' => env('AERGAS_SLA_WARNING_HOURS', 20),
    ],

    // Word (.docx) to PDF conversion with LibreOffice (App\Services\GotenbergService).
    // "gotenberg" is the compose service name in docker-compose(.prod).yml.
    'gotenberg' => [
        'url' => env('GOTENBERG_URL', 'http://gotenberg:3000'),
        'timeout' => env('GOTENBERG_TIMEOUT', 60),
    ],

];
