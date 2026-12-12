<?php

return [
    /*
    |--------------------------------------------------------------------------
    | External hotel suppliers
    |--------------------------------------------------------------------------
    |
    | Credentials and the HBX-issued client certificate/private key are supplied
    | through environment variables. Hotelbeds remains disabled until all
    | credentials, mTLS files and certification are configured.
    |
    | Managed hotel inventory (including hotel_twc room reservations) is not
    | an external supplier and must never be registered here.
    |
    */
    'providers' => [
        'hotelbeds' => [
            'enabled' => (bool) env('HOTELBEDS_ENABLED', false),
            'adapter' => App\Services\HotelSuppliers\HotelbedsHotelSupplier::class,
            'base_url' => env('HOTELBEDS_BASE_URL', 'https://api-mtls.test.hotelbeds.com'),
            'api_key' => env('HOTELBEDS_API_KEY'),
            'api_secret' => env('HOTELBEDS_API_SECRET'),
            'client_certificate' => env('HOTELBEDS_CLIENT_CERTIFICATE'),
            'client_private_key' => env('HOTELBEDS_CLIENT_PRIVATE_KEY'),
            'client_private_key_passphrase' => env('HOTELBEDS_CLIENT_PRIVATE_KEY_PASSPHRASE'),
            'timeout' => (int) env('HOTELBEDS_TIMEOUT', 30),
        ],
    ],
];
