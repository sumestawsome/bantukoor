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

    'deepseek' => [
        'key' => env('DEEPSEEK_API_KEY'),
        'model' => env('DEEPSEEK_MODEL', 'deepseek-chat'),
        'base_url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
    ],

    'groq' => [
        'key' => env('GROQ_API_KEY'),
        'enabled' => filter_var(env('GROQ_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'stt_model' => env('GROQ_STT_MODEL', 'whisper-large-v3-turbo'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-120b'),
        'fallback_model' => env('GROQ_FALLBACK_MODEL', 'openai/gpt-oss-20b'),
        'chat_model' => env('GROQ_CHAT_MODEL', env('GROQ_MODEL', 'openai/gpt-oss-120b')),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'enabled' => filter_var(env('GEMINI_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'chat_model' => env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite'),
    ],

    'ai' => [
        'preferred_provider' => env('AI_PREFERRED_PROVIDER', 'gemini'),
        'connect_timeout' => (int) env('AI_CONNECT_TIMEOUT', 3),
        'request_timeout' => (int) env('AI_REQUEST_TIMEOUT', 8),
        'health_check_interval_minutes' => (int) env('AI_HEALTH_CHECK_INTERVAL', 15),
    ],

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'client_email' => env('FIREBASE_CLIENT_EMAIL'),
        'private_key' => env('FIREBASE_PRIVATE_KEY'),
        'credentials_path' => env('FIREBASE_CREDENTIALS_PATH', 'storage/app/firebase-credentials.json'),
    ],

    'whatsapp' => [
        'provider' => env('WA_GATEWAY_PROVIDER', 'gowa'),
        'mode' => env('WA_ENV_MODE', 'sandbox'),
        'sandbox_group_id' => env('WA_SANDBOX_GROUP_ID') ?: '120363432766465224@g.us',
        'division_group_id' => env('WA_DIVISION_GROUP_ID'),
        'reminder_enabled' => env('WA_REMINDER_ENABLED', true),
        'reminder_hour' => env('WA_REMINDER_HOUR', '12:00'),
        'strict_allowlist_enabled' => filter_var(env('WA_STRICT_ALLOWLIST_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'allowed_targets' => env('WA_ALLOWED_TARGETS') ?: '120363432766465224@g.us',

        // GOWA VPS REST API
        'gowa_base_url' => env('GOWA_BASE_URL', 'https://wa.sumestawsome.xyz'),
        'gowa_user' => env('GOWA_BASIC_USER', 'bantukoor'),
        'gowa_pass' => env('GOWA_BASIC_PASS', 'BantuKoor2026!'),
        'gowa_device_id' => env('GOWA_DEVICE_ID', 'bacba13d-220a-4338-bd87-d5d4ba433f62'),

        // Fonnte API
        'fonnte_token' => env('FONNTE_API_TOKEN'),
        'fonnte_url' => env('FONNTE_BASE_URL', 'https://api.fonnte.com/send'),

        // Green-API
        'green_api_url' => env('GREEN_API_URL', 'https://7107.api.greenapi.com'),
        'green_api_media_url' => env('GREEN_API_MEDIA_URL', 'https://7107.api.greenapi.com'),
        'green_api_id_instance' => env('GREEN_API_ID_INSTANCE', '710722801308'),
        'green_api_token_instance' => env('GREEN_API_TOKEN_INSTANCE'),

        // Cron Secret Token & Webhook Secret (tanpa fallback dev di production)
        'cron_secret_token' => env('CRON_SECRET_TOKEN', env('APP_ENV', 'production') === 'production' ? null : 'bantukoor-cron-2026'),
        'webhook_secret' => env('WA_WEBHOOK_SECRET', env('APP_ENV', 'production') === 'production' ? null : 'bantukoor-webhook-2026'),
    ],

    'gowa' => [
        'base_url' => env('GOWA_BASE_URL', 'https://wa.sumestawsome.xyz'),
        'user' => env('GOWA_BASIC_USER', 'bantukoor'),
        'pass' => env('GOWA_BASIC_PASS', 'BantuKoor2026!'),
        'device_id' => env('GOWA_DEVICE_ID', 'bacba13d-220a-4338-bd87-d5d4ba433f62'),
    ],

    'green_api' => [
        'url' => env('GREEN_API_URL', 'https://7107.api.greenapi.com'),
        'media_url' => env('GREEN_API_MEDIA_URL', 'https://7107.api.greenapi.com'),
        'id_instance' => env('GREEN_API_ID_INSTANCE', '710722801308'),
        'token_instance' => env('GREEN_API_TOKEN_INSTANCE'),
    ],

    'cron' => [
        'secret_token' => env('CRON_SECRET_TOKEN', env('APP_ENV', 'production') === 'production' ? null : 'bantukoor-cron-2026'),
    ],

];
