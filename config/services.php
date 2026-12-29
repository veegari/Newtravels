<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | Store credentials for external services in environment variables.
    | Never commit production secrets to this file.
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

    'recaptcha' => [
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret' => env('RECAPTCHA_SECRET_KEY'),
    ],

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'webhook_tolerance' => (int) env('STRIPE_WEBHOOK_TOLERANCE', 300),
    ],

    'snippe' => [
        'base_url' => env('SNIPPE_BASE_URL', 'https://api.snippe.sh'),
        'api_key' => env('SNIPPE_API_KEY'),
        'webhook_secret' => env('SNIPPE_WEBHOOK_SECRET'),
        'enabled' => (bool) env('SNIPPE_ENABLED', false),
        'environment' => env('SNIPPE_ENVIRONMENT', 'sandbox'),
        'webhook_tolerance' => (int) env('SNIPPE_WEBHOOK_TOLERANCE', 300),
    ],

    'whatsapp' => [
        'verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'graph_api_version' => env('WHATSAPP_GRAPH_API_VERSION', 'v23.0'),
    ],

    'welltravel' => [
        'base_url' => env('WELLTRAVEL_API_BASE_URL', 'https://api.welltravel.com'),
    ],

    'nuitee' => [
        'base_url' => env('NUITEE_API_BASE_URL', 'https://api.liteapi.travel/v3.0'),
    ],

    'travel_terminus' => [
        'base_urls' => [
            'stage' => env('TRAVEL_TERMINUS_STAGE_URL'),
            'production' => env('TRAVEL_TERMINUS_PRODUCTION_URL'),
        ],
    ],

];
