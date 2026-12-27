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

    /*
    |--------------------------------------------------------------------------
    | Pay by card on the flight checkout (Nuitee + Stripe)
    |--------------------------------------------------------------------------
    |
    | Off by default. While it is off, the review page keeps asking travellers to
    | call or email the team. Set FLIGHT_CARD_PAYMENTS=true to show the card form.
    | Nuitee creates the Stripe payment and sends back a client secret; the card is
    | typed into Stripe's own fields, so card numbers never reach Umepata.
    |
    | Nuitee sends the Stripe public (publishable) key with the prebook. If it ever
    | does not, NUITEE_STRIPE_PUBLISHABLE_KEY (the pk_test_ / pk_live_ key from the
    | Nuitee dashboard, matching the API key's environment) is used instead. It is
    | a public key, but still keep it in the environment settings, not in code.
    |
    */
    'card_payments' => (bool) env('FLIGHT_CARD_PAYMENTS', false),
    'stripe_publishable_key' => env('NUITEE_STRIPE_PUBLISHABLE_KEY'),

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
