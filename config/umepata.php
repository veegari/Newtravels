<?php

return [
    /*
    | Public contact details shown on pages that send visitors to the Umepata team,
    | such as house listings. They can be overridden with environment settings.
    */
    'contact' => [
        'phone' => env('UMEPATA_CONTACT_PHONE', '+255695350970'),
        'email' => env('UMEPATA_CONTACT_EMAIL', 'info@umepata.com'),
    ],

    /*
    | The Pamoja AFCON 2027 section on the homepage. Dates are from CAF (opening match and final).
    | Set UMEPATA_AFCON_ENABLED=false to hide the section; it also hides itself after the final.
    */
    'afcon' => [
        'enabled' => env('UMEPATA_AFCON_ENABLED', true),
        'start' => '2027-06-19',
        'end' => '2027-07-17',
    ],
];
