<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeSearchFormTest extends TestCase
{
    public function test_homepage_search_forms_send_the_fields_the_search_routes_require(): void
    {
        $response = $this->withoutVite()->get('/')->assertOk();

        $fields = [
            'origin', 'departure_date', 'travellers',
            'destination', 'checkin', 'checkout', 'rooms', 'adults', 'children',
            'date',
            'pickup_location', 'pickup_date', 'pickup_time', 'return_date',
        ];

        foreach ($fields as $field) {
            $response->assertSee('name="'.$field.'"', false);
        }

        // The car search rejects requests without a passenger count.
        $response->assertSee('name="passengers" value="1"', false);
    }
}
