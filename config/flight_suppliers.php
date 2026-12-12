<?php

return [
    /*
    |--------------------------------------------------------------------------
    | External flight suppliers
    |--------------------------------------------------------------------------
    |
    | Add one entry per provider. Keep provider credentials in environment
    | variables and implement its API calls in app/Services/FlightSuppliers.
    | Providers remain disabled until their adapter and credentials are ready.
    |
    */
    'providers' => [
        // 'provider_key' => [
        //     'enabled' => (bool) env('FLIGHT_PROVIDER_KEY_ENABLED', false),
        //     'adapter' => App\Services\FlightSuppliers\ProviderKeyFlightSupplier::class,
        //     'base_url' => env('FLIGHT_PROVIDER_KEY_BASE_URL'),
        //     'api_key' => env('FLIGHT_PROVIDER_KEY_API_KEY'),
        //     'api_secret' => env('FLIGHT_PROVIDER_KEY_API_SECRET'),
        // ],
    ],
];