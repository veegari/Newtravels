<?php

namespace Tests\Feature;

use App\Services\HouseCatalogue;
use App\Services\VacationRentalCatalogue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The page behind each top-menu link: hero with the module's own search form, then
 * featured listings in city rows (Flights has the search form only).
 */
class ModulePagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function createHouses(): void
    {
        (require base_path('database/migrations/2026_12_16_000001_create_houses_tables.php'))->up();
        HouseCatalogue::forget();
    }

    private function house(int $id, array $values): void
    {
        DB::table('houses')->insert($values + [
            'id' => $id, 'title' => 'House '.$id, 'purpose' => 'rent', 'property_type' => 'House', 'price' => 1500000, 'currency' => 'TZS',
            'bedrooms' => 3, 'bathrooms' => 2, 'parking_spaces' => 0, 'city' => 'Arusha', 'status' => 'published', 'featured' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createHotels(): void
    {
        Schema::create('locations', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('city');
            $table->string('country');
        });
        DB::table('locations')->insert([['city' => 'Arusha', 'country' => 'Tanzania'], ['city' => 'Tanga', 'country' => 'Tanzania']]);
        Schema::create('hotels', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('img')->nullable();
            $table->integer('stars')->nullable();
            $table->string('location')->nullable();
            $table->string('status');
            $table->string('featured')->default('0');
            $table->integer('hotel_order')->default(0);
            $table->string('currency')->nullable();
        });
    }

    private function hotel(int $id, string $name, string $city, array $extra = []): void
    {
        DB::table('hotels')->insert($extra + ['id' => $id, 'name' => $name, 'location' => $city, 'status' => '1', 'featured' => '1', 'stars' => 4, 'img' => 'blank.jpg', 'currency' => 'USD']);
    }

    private function createRentalDetails(): void
    {
        (require base_path('database/migrations/2026_12_15_000001_create_vacation_rental_details_table.php'))->up();
        VacationRentalCatalogue::forget();
    }

    private function createTours(): void
    {
        Schema::create('tours', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('img')->nullable();
            $table->string('location')->nullable();
            $table->integer('tour_days')->nullable();
            $table->decimal('tour_adult_price', 12, 2)->default(0);
            $table->string('currency')->nullable();
            $table->string('status');
            $table->string('tour_status');
            $table->string('featured')->default('0');
            $table->integer('tour_order')->default(0);
        });
    }

    // ---- Every page: hero and its own search form ----

    public function test_each_module_page_shows_its_hero_and_only_its_own_search_form(): void
    {
        $pages = [
            'houses' => ['Find the perfect house to rent or buy', 'panel-houses'],
            'hotels' => ['Find the perfect place to stay', 'panel-hotels'],
            'vacation-rentals' => ['Your own place, wherever you go', 'panel-vacation-rentals'],
            'flights' => ['Find the perfect flight', 'panel-flights'],
            'tours' => ['Find your next adventure', 'panel-tours'],
        ];

        foreach ($pages as $module => [$headline, $panel]) {
            $page = $this->get(route('travel.module', $module, false))->assertOk();
            $page->assertSee($headline);
            $page->assertSee('id="'.$panel.'"', false);
            $page->assertSee('action="'.route('travel.search', $module).'"', false);
            // Only this module's form, and no tab bar to the others.
            $page->assertDontSee('role="tablist"', false);
            foreach (array_diff(array_column($pages, 1), [$panel]) as $other) {
                $page->assertDontSee('id="'.$other.'"', false);
            }
            $page->assertDontSee('id="panel-cars"', false);
            // The form is visible straight away (it is not a hidden tab).
            $this->assertMatchesRegularExpression('/<form class="ts-form" id="'.$panel.'"[^>]*>/', $page->getContent());
            $this->assertDoesNotMatchRegularExpression('/<form class="ts-form" id="'.$panel.'"[^>]* hidden\s*>/', $page->getContent());
        }
    }

    public function test_flights_page_is_just_the_search_form(): void
    {
        $page = $this->get('/flights')->assertOk();

        $page->assertSee('data-place-endpoint', false);
        $page->assertDontSee('Handpicked for you');
        $page->assertDontSee('mp-featured', false);
    }

    public function test_the_homepage_still_has_all_the_search_tabs(): void
    {
        $page = $this->get('/')->assertOk();

        foreach (['flights', 'houses', 'hotels', 'vacation-rentals', 'tours', 'cars'] as $tab) {
            $page->assertSee('data-search-tab="'.$tab.'"', false);
        }
        $page->assertSee('role="tablist"', false);
    }

    public function test_unknown_pages_are_not_found(): void
    {
        $this->get('/cars')->assertNotFound();
        $this->get('/spaceships')->assertNotFound();
    }

    // ---- Top menu ----

    public function test_top_menu_links_go_to_the_module_pages_and_mark_the_current_one(): void
    {
        $home = $this->get('/')->assertOk();
        foreach (['houses', 'hotels', 'vacation-rentals', 'flights', 'tours'] as $module) {
            // In the main menu and in the phone menu (the featured sections link to these pages too).
            $this->assertGreaterThanOrEqual(2, substr_count($home->getContent(), 'href="'.route('travel.module', $module).'"'), 'Menu link for '.$module);
        }
        $home->assertSee('href="'.route('home').'#services"', false);

        $page = $this->get('/houses')->assertOk();
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('travel.module', 'houses'), '/').'" aria-current="page"/', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/href="'.preg_quote(route('travel.module', 'hotels'), '/').'" aria-current="page"/', $page->getContent());
    }

    // ---- Houses ----

    public function test_houses_page_groups_featured_houses_by_city(): void
    {
        $this->createHouses();
        $this->house(1, ['title' => 'Njiro Family Home', 'area' => 'Njiro']);
        $this->house(2, ['title' => 'Masaki Sea View Villa', 'city' => 'Dar es Salaam', 'purpose' => 'sale', 'price' => 600000, 'currency' => 'USD', 'property_type' => 'Villa']);
        $this->house(3, ['title' => 'Nyamagana Flat', 'city' => 'mwanza']); // matching ignores capital letters
        $this->house(4, ['title' => 'Stone Town House', 'city' => 'Zanzibar']);
        $this->house(5, ['title' => 'Plain Listing', 'featured' => false]);
        $this->house(6, ['title' => 'Hidden Draft', 'status' => 'draft']);

        $page = $this->get('/houses')->assertOk();

        // Cities in the set order, then everything else.
        $page->assertSeeInOrder(['mp-row-title">Arusha', 'mp-row-title">Dar es Salaam', 'mp-row-title">Mwanza', 'mp-row-title">More destinations'], false);
        $page->assertSee('Njiro Family Home');
        $page->assertSee('Masaki Sea View Villa');
        $page->assertSee('Nyamagana Flat');
        $page->assertSee('Stone Town House');
        // Cities with nothing featured get no row; only featured, published houses show.
        $page->assertDontSee('mp-row-title">Dodoma', false);
        $page->assertDontSee('mp-row-title">Tanga', false);
        $page->assertDontSee('Plain Listing');
        $page->assertDontSee('Hidden Draft');
        // Card details and link.
        $page->assertSee('href="'.route('travel.detail', ['houses', 1]).'"', false);
        $page->assertSee('TZS 1,500,000');
        $page->assertSee('<small>per month</small>', false);
        $page->assertSee('mp-tag is-sale">For sale', false);
        $page->assertSee('mp-tag is-rent">For rent', false);
        $page->assertSee('USD 600,000');
        $page->assertSee('3 bedrooms');
    }

    public function test_houses_page_says_so_when_no_house_is_featured_or_the_tables_do_not_exist_yet(): void
    {
        $this->get('/houses')->assertOk()->assertSee('No houses listed yet.');

        $this->createHouses();
        $this->house(1, ['featured' => false]);
        $this->get('/houses')->assertOk()->assertSee('No houses listed yet.')->assertDontSee('mp-row-title', false);
    }

    // ---- Hotels and vacation rentals ----

    public function test_hotels_page_groups_featured_hotels_by_city_and_leaves_rentals_to_their_own_page(): void
    {
        $this->createHotels();
        $this->createRentalDetails();
        $this->hotel(1, 'Arusha Coffee Lodge', 'Arusha');
        $this->hotel(2, 'Tanga Beach Resort', 'Tanga', ['stars' => 5]);
        $this->hotel(3, 'Not Featured Inn', 'Arusha', ['featured' => '0']);
        $this->hotel(4, 'Switched Off Lodge', 'Arusha', ['status' => '0']);
        $this->hotel(5, 'Upper case Hotel', 'ARUSHA');
        $this->hotel(6, 'Meru View Villa', 'Arusha'); // a vacation rental
        DB::table('vacation_rental_details')->insert(['hotel_id' => 6, 'nightly_rate' => 120, 'created_at' => now(), 'updated_at' => now()]);

        $page = $this->get('/hotels')->assertOk();

        $page->assertSeeInOrder(['mp-row-title">Arusha', 'Arusha Coffee Lodge', 'Upper case Hotel', 'mp-row-title">Tanga', 'Tanga Beach Resort'], false);
        $page->assertSee('href="'.route('travel.detail', ['hotels', 1]).'"', false);
        $page->assertSee('★★★★★'); // the five-star resort
        $page->assertSee('Arusha, Tanzania'); // country from the locations table
        $page->assertDontSee('Not Featured Inn');
        $page->assertDontSee('Switched Off Lodge');
        $page->assertDontSee('Meru View Villa');
        $page->assertDontSee('mp-row-title">Mwanza', false);
        // A hotel without a real photo still gets the default picture.
        $page->assertSee('assets/img/hotel.jpg', false);
    }

    public function test_hotels_page_says_so_when_nothing_is_featured(): void
    {
        $this->createHotels();
        $this->hotel(1, 'Not Featured Inn', 'Arusha', ['featured' => '0']);

        $this->get('/hotels')->assertOk()->assertSee('No hotels listed yet.');
    }

    public function test_vacation_rentals_page_shows_featured_rentals_with_their_nightly_price(): void
    {
        $this->createHotels();
        $this->createRentalDetails();
        $this->hotel(1, 'Meru View Villa', 'Arusha', ['img' => 'inventory/hotels/villa.jpg']);
        $this->hotel(2, 'Coral Beach Flat', 'Tanga', ['featured' => '0']);
        $this->hotel(3, 'Plain Hotel', 'Arusha');
        DB::table('vacation_rental_details')->insert(['hotel_id' => 1, 'property_kind' => 'Villa', 'nightly_rate' => 120, 'bedrooms' => 3, 'max_guests' => 6, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vacation_rental_details')->insert(['hotel_id' => 2, 'nightly_rate' => 80, 'created_at' => now(), 'updated_at' => now()]);

        $page = $this->get('/vacation-rentals')->assertOk();

        $page->assertSee('mp-row-title">Arusha', false);
        $page->assertSee('Meru View Villa');
        $page->assertSee('From USD 120');
        $page->assertSee('<small>per night</small>', false);
        $page->assertSee('3 bedrooms · Up to 6 guests');
        $page->assertSee('storage/inventory/hotels/villa.jpg', false);
        $page->assertSee('href="'.route('travel.detail', ['vacation-rentals', 1]).'"', false);
        $page->assertDontSee('Coral Beach Flat');
        $page->assertDontSee('Plain Hotel');
    }

    public function test_vacation_rentals_page_says_so_when_there_are_none(): void
    {
        $this->get('/vacation-rentals')->assertOk()->assertSee('No vacation rentals listed yet.');

        $this->createHotels();
        $this->createRentalDetails();
        $this->get('/vacation-rentals')->assertOk()->assertSee('No vacation rentals listed yet.');
    }

    // ---- Tours ----

    public function test_tours_page_lists_all_featured_tours_in_one_group(): void
    {
        $this->createTours();
        $tour = ['status' => '1', 'tour_status' => 'Yes', 'featured' => '1', 'tour_order' => 1, 'img' => 'blank.jpg', 'location' => 'Arusha', 'tour_days' => 1, 'tour_adult_price' => 0, 'currency' => 'USD'];
        DB::table('tours')->insert(['name' => 'Ngorongoro Crater Day Tour', 'tour_adult_price' => 150] + $tour);
        DB::table('tours')->insert(['name' => 'Zanzibar Spice Tour', 'location' => 'Zanzibar', 'tour_days' => 3, 'currency' => '', 'tour_order' => 2] + $tour);
        DB::table('tours')->insert(['name' => 'Not Featured Tour', 'featured' => '0'] + $tour);
        DB::table('tours')->insert(['name' => 'Switched Off Tour', 'tour_status' => 'No'] + $tour);

        $page = $this->get('/tours')->assertOk();

        $page->assertSee('Featured tours');
        $page->assertSee('Ngorongoro Crater Day Tour');
        $page->assertSee('1 day');
        $page->assertSee('From USD 150');
        $page->assertSee('<small>per adult</small>', false);
        $page->assertSee('Zanzibar Spice Tour');
        $page->assertSee('3 days');
        $page->assertDontSee('Not Featured Tour');
        $page->assertDontSee('Switched Off Tour');
        // Tours are not split by city.
        $page->assertDontSee('mp-row-title', false);
    }

    public function test_tours_page_says_so_when_no_tour_is_featured(): void
    {
        $this->get('/tours')->assertOk()->assertSee('No tours listed yet.');

        $this->createTours();
        $this->get('/tours')->assertOk()->assertSee('No tours listed yet.');
    }

    // ---- Results pages link back to their own page ----

    public function test_results_pages_go_back_to_their_module_page(): void
    {
        $this->createHouses();
        $this->house(1, ['title' => 'Njiro Family Home']);

        // The "Back to search" link on the results page opens the Houses page, not the homepage form.
        $this->get(route('travel.search', ['houses'], false))->assertOk()
            ->assertSee('class="vr-back" href="'.route('travel.module', 'houses').'"', false)
            ->assertDontSee('class="vr-back" href="'.route('home').'#search"', false);
    }
}
