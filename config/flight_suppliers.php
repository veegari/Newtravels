<?php

return [
    /*
    |--------------------------------------------------------------------------
    | External flight suppliers
    |--------------------------------------------------------------------------
    |
    | Supplier credentials are encrypted in supplier_integrations. A provider
    | remains disabled until search, fare refresh, booking and failure handling
    | have passed the integration test suite.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Airline logos
    |--------------------------------------------------------------------------
    |
    | Only Duffel sends an airline logo with its offers. For the other suppliers
    | the logo address is built from the airline's two-letter code: {code} is
    | replaced by it (for example TC). The default is the public logo address
    | that Duffel documents. Set FLIGHT_AIRLINE_LOGO_URL to another https
    | address with {code} in it to change it, or leave it empty to show the
    | two-letter badge only. A code with no logo falls back to the badge.
    |
    */
    'airline_logo_url' => env('FLIGHT_AIRLINE_LOGO_URL', 'https://assets.duffel.com/img/airlines/for-light-background/full-color-logo/{code}.svg'),

    'providers' => [
        'duffel' => [
            'enabled' => false,
            'adapter' => App\Services\FlightSuppliers\DuffelFlightSupplier::class,
        ],
        'welltravel' => [
            'enabled' => false,
            'adapter' => App\Services\FlightSuppliers\WelltravelFlightSupplier::class,
        ],
        'nuitee' => [
            'enabled' => false,
            'adapter' => App\Services\FlightSuppliers\NuiteeFlightSupplier::class,
        ],
    ],
];
