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
    'providers' => [
        'duffel' => [
            'enabled' => false,
            'adapter' => App\\Services\\FlightSuppliers\\DuffelFlightSupplier::class,
        ],
        'welltravel' => [
            'enabled' => false,
            'adapter' => App\\Services\\FlightSuppliers\\WelltravelFlightSupplier::class,
        ],
        'nuitee' => [
            'enabled' => false,
            'adapter' => App\\Services\\FlightSuppliers\\NuiteeFlightSupplier::class,
        ],
    ],
];
