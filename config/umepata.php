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
];
