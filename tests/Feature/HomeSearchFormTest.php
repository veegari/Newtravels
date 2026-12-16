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

    public function test_hotels_tab_runs_the_hotel_search_and_vacation_rentals_is_its_own_tab(): void
    {
        $page = $this->withoutVite()->get('/')->assertOk();

        // The working hotel search is the Hotels tab and posts to the hotels search.
        $page->assertSee('id="panel-hotels" action="'.route('travel.search', 'hotels').'"', false);
        $page->assertSee('data-search-tab="hotels"', false);

        // Vacation Rentals (bnb) is a separate tab, in the search form and in the top menu.
        $page->assertSee('data-search-tab="vacation-rentals"', false);
        $page->assertSee('id="panel-vacation-rentals" action="'.route('travel.search', 'vacation-rentals').'"', false);
        $page->assertSee('name="bedrooms"', false);
        $page->assertSee('Destination or Property Name', false);
        $page->assertDontSee('Vacation rental (bnb) search is coming soon.', false);
        $page->assertSee('aria-label="Vacation Rentals (bnb)"', false);
        $page->assertSee('aria-label="Hotels"', false);
    }

    public function test_top_menu_links_open_the_matching_search_tab(): void
    {
        $page = $this->withoutVite()->get('/')->assertOk();

        foreach (['houses', 'hotels', 'vacation-rentals', 'flights', 'tours'] as $tab) {
            $link = route('home', ['tab' => $tab]).'#search';
            // Once in the main menu and once in the phone menu.
            $this->assertSame(2, substr_count($page->getContent(), 'href="'.$link.'"'), 'Menu link for '.$tab);
            // Every link points at a search tab that exists on the homepage.
            $page->assertSee('data-search-tab="'.$tab.'"', false);
        }

        $page->assertSee('href="'.route('home').'#services"', false);
    }
}
