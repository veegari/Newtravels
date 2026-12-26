<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Services\VacationRentalCatalogue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Vacation rentals (bnb): hotel records that also have a row in vacation_rental_details.
 * The details table is created from the real migration file, so the file itself is tested.
 */
class VacationRentalsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('user_id');
            $table->string('user_type');
            $table->string('status');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
        });
        DB::table('users')->insert(['id' => 7, 'user_id' => 'legacy-admin-7', 'user_type' => 'Admin', 'status' => '1', 'first_name' => 'Staff', 'last_name' => 'Member', 'email' => 'staff@example.test']);
        DB::table('users')->insert(['id' => 8, 'user_id' => 'legacy-support-8', 'user_type' => 'Support', 'status' => '1', 'first_name' => 'No', 'last_name' => 'Access', 'email' => 'support@example.test']);
        Schema::create('users_roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->text('permissions')->nullable();
        });
        DB::table('users_roles')->insert(['type_name' => 'Admin', 'permissions' => json_encode(['hotels' => ['page_access' => '', 'add' => '', 'edit' => '']])]);

        Schema::create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('status');
            $table->string('default')->default('0');
            $table->decimal('rate', 12, 4)->default(1);
        });
        DB::table('currencies')->insert([
            ['name' => 'TZS', 'status' => '1', 'default' => '1', 'rate' => 1],
            ['name' => 'USD', 'status' => '1', 'default' => '0', 'rate' => 0.0004],
        ]);
        Schema::create('locations', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('city');
            $table->string('country')->nullable();
        });
        DB::table('locations')->insert([['city' => 'Arusha', 'country' => 'Tanzania'], ['city' => 'Dar es Salaam', 'country' => 'Tanzania'], ['city' => 'Nairobi', 'country' => 'Kenya']]);

        Schema::create('hotels', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('status');
            $table->string('img')->nullable();
            $table->integer('hotel_type_id')->default(1);
            $table->text('desc')->nullable();
            $table->string('stars')->nullable();
            $table->string('featured')->default('0');
            $table->string('user_id')->default('legacy-admin-7');
            $table->string('location')->nullable();
            $table->text('amenities')->nullable();
            $table->text('policy')->nullable();
            $table->string('hotel_email')->nullable();
            $table->string('hotel_phone')->nullable();
            $table->string('hotel_website')->nullable();
            $table->string('refundable')->default('0');
            $table->string('currency')->nullable();
            $table->string('address')->nullable();
            $table->string('checkin')->nullable();
            $table->string('checkout')->nullable();
            $table->text('cancellation')->nullable();
            $table->integer('booking_age_requirement')->default(18);
            $table->integer('hotel_order')->default(0);
        });
        Schema::create('hotels_settings', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('setting_type');
            $table->string('name');
        });
        DB::table('hotels_settings')->insert([
            ['id' => 1, 'setting_type' => 'hotel_amenities', 'name' => 'Free Wi-Fi'],
            ['id' => 2, 'setting_type' => 'hotel_amenities', 'name' => 'Private pool'],
            ['id' => 3, 'setting_type' => 'rooms_type', 'name' => 'Double'],
        ]);
        Schema::create('hotels_amenties_fk', function (Blueprint $table): void {
            $table->integer('hotel_id');
            $table->integer('amenity_id');
            $table->primary(['hotel_id', 'amenity_id']);
        });
        Schema::create('hotels_images', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('img');
            $table->string('source_url')->nullable();
            $table->string('source_page')->nullable();
            $table->string('hotel_id');
            $table->dateTime('image_created_at')->nullable();
            $table->string('order')->nullable();
        });
        Schema::create('hotels_translations', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('hotel_id');
            $table->string('name')->nullable();
            $table->text('desc')->nullable();
            $table->text('policy')->nullable();
            $table->integer('language_id')->default(0);
        });
        Schema::create('languages', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('status')->default('1');
            $table->string('default')->default('0');
            $table->string('name');
            $table->string('type')->default('LTR');
            $table->string('country_id');
            $table->string('language_code', 2);
        });
        // Tables the admin edit page reads for a hotel record.
        Schema::create('hotels_rooms', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('hotel_id');
            $table->integer('room_type_id');
            $table->integer('room_quantity');
            $table->text('room_desc')->nullable();
            $table->string('status');
        });
        Schema::create('rooms_amenties_fk', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('room_id');
            $table->integer('amenity_id');
        });
        Schema::create('hotel_rate_contracts', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('contract_name');
            $table->integer('contract_year');
            $table->string('status');
        });
        Schema::create('hotel_contract_rates', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('contract_id');
            $table->integer('hotel_id');
            $table->string('period_label')->nullable();
        });
        Schema::create('hotel_room_blocked_dates', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->integer('hotel_id');
            $table->integer('room_id');
            $table->date('blocked_date');
        });

        // Hotel records. Ids 1, 2, 3 and 5 become rentals when the details table exists.
        $this->hotel(1, 'Njiro Garden Villa', 'Arusha', ['featured' => '1', 'desc' => '<b>Quiet</b> villa with a garden.', 'hotel_phone' => '+255 700 111 222', 'hotel_email' => 'host@example.test', 'checkin' => '14:00', 'checkout' => '10:00']);
        $this->hotel(2, 'Kijenge Studio', 'Arusha');
        $this->hotel(3, 'Hidden Cottage', 'Arusha', ['status' => '0']);
        $this->hotel(4, 'Serengeti Plain Lodge', 'Arusha', ['featured' => '1']);
        $this->hotel(5, 'Msasani Beach House', 'Dar es Salaam');
    }

    private function hotel(int $id, string $name, string $city, array $extra = []): void
    {
        DB::table('hotels')->insert($extra + ['id' => $id, 'name' => $name, 'status' => '1', 'location' => $city, 'currency' => 'TZS', 'img' => 'blank.jpg']);
    }

    /** Create the details table from the real migration and describe the four rentals. */
    private function createRentals(): void
    {
        (require base_path('database/migrations/2026_12_15_000001_create_vacation_rental_details_table.php'))->up();
        VacationRentalCatalogue::forget();

        VacationRentalCatalogue::save(1, ['property_kind' => 'Villa', 'nightly_rate' => 350000, 'cleaning_fee' => 50000, 'bedrooms' => 4, 'beds' => 5, 'bathrooms' => 3, 'max_guests' => 8, 'min_nights' => 2, 'max_nights' => 14, 'house_rules' => "No parties.\nQuiet after 22:00."]);
        VacationRentalCatalogue::save(2, ['property_kind' => 'Studio', 'nightly_rate' => 90000, 'bedrooms' => 0, 'beds' => 1, 'bathrooms' => 1, 'max_guests' => 2, 'min_nights' => 1]);
        VacationRentalCatalogue::save(3, ['property_kind' => 'Cottage', 'nightly_rate' => 100000, 'bedrooms' => 2, 'beds' => 2, 'bathrooms' => 1, 'max_guests' => 4]);
        VacationRentalCatalogue::save(5, ['property_kind' => 'House', 'nightly_rate' => 500000, 'cleaning_fee' => 25000, 'bedrooms' => 3, 'beds' => 3, 'bathrooms' => 2, 'max_guests' => 6]);

        DB::table('hotels_amenties_fk')->insert([['hotel_id' => 1, 'amenity_id' => 1], ['hotel_id' => 1, 'amenity_id' => 2]]);
        DB::table('hotels_images')->insert(['id' => 1, 'hotel_id' => '1', 'img' => 'inventory/hotels/villa-pool.jpg', 'order' => '1']);
    }

    private function searchUrl(array $overrides = []): string
    {
        return route('travel.search', 'vacation-rentals', false).'?'.http_build_query($overrides + [
            'destination' => 'Arusha',
            'checkin' => now()->addDays(10)->toDateString(),
            'checkout' => now()->addDays(13)->toDateString(),
            'adults' => 4,
            'children' => 0,
            'bedrooms' => 0,
        ]);
    }

    public function test_search_lists_only_published_rentals_that_fit_the_guests_and_prices_the_stay(): void
    {
        $this->createRentals();

        $page = $this->get($this->searchUrl())->assertOk();

        $page->assertSee('Vacation rentals in Arusha');
        $page->assertSee('Njiro Garden Villa');
        // Three nights at 350,000 plus the 50,000 cleaning fee.
        $page->assertSee('TZS 350,000');
        $page->assertSee('TZS 1,100,000');
        $page->assertSee('incl. TZS 50,000 cleaning fee');
        // Too small for four guests, not published, an ordinary hotel, and another city.
        $page->assertDontSee('Kijenge Studio');
        $page->assertDontSee('Hidden Cottage');
        $page->assertDontSee('Serengeti Plain Lodge');
        $page->assertDontSee('Msasani Beach House');
        $page->assertSee('<span data-count>1</span> rental found', false);
    }

    public function test_search_respects_minimum_and_maximum_stay_and_bedrooms(): void
    {
        $this->createRentals();

        // One night for two guests: the studio takes it, the villa needs two nights.
        $oneNight = $this->get($this->searchUrl(['adults' => 2, 'checkout' => now()->addDays(11)->toDateString()]))->assertOk();
        $oneNight->assertSee('Kijenge Studio');
        $oneNight->assertDontSee('Njiro Garden Villa');

        // Twenty nights is longer than the villa's 14-night maximum.
        $this->get($this->searchUrl(['checkout' => now()->addDays(30)->toDateString()]))
            ->assertOk()->assertSee('No rentals match this search')->assertDontSee('Njiro Garden Villa');

        // At least three bedrooms rules the studio out.
        $bedrooms = $this->get($this->searchUrl(['adults' => 2, 'bedrooms' => 3]))->assertOk();
        $bedrooms->assertSee('Njiro Garden Villa');
        $bedrooms->assertDontSee('Kijenge Studio');
    }

    public function test_destination_matches_city_country_or_property_name(): void
    {
        $this->createRentals();

        $country = $this->get($this->searchUrl(['destination' => 'Tanzania', 'adults' => 2]))->assertOk();
        $country->assertSee('Njiro Garden Villa');
        $country->assertSee('Msasani Beach House');
        $country->assertDontSee('Hidden Cottage');

        $name = $this->get($this->searchUrl(['destination' => 'Msasani', 'adults' => 2]))->assertOk();
        $name->assertSee('Msasani Beach House');
        $name->assertDontSee('Njiro Garden Villa');

        $this->get($this->searchUrl(['destination' => 'Nairobi', 'adults' => 2]))->assertOk()->assertSee('No rentals match this search');
    }

    public function test_search_checks_its_input(): void
    {
        $this->createRentals();

        $this->get($this->searchUrl(['destination' => '']))->assertSessionHasErrors('destination');
        $this->get($this->searchUrl(['checkout' => now()->addDays(9)->toDateString()]))->assertSessionHasErrors('checkout');
        $this->get($this->searchUrl(['checkin' => now()->subDays(2)->toDateString(), 'checkout' => now()->addDays(2)->toDateString()]))->assertSessionHasErrors('checkin');
    }

    public function test_search_page_has_a_friendly_empty_state_before_the_details_table_exists(): void
    {
        $this->get($this->searchUrl())->assertOk()->assertSee('Vacation rentals are opening soon');
    }

    public function test_rentals_are_kept_out_of_the_homepage_hotels_and_the_old_hotel_address_redirects(): void
    {
        // Before the table exists every hotel shows as before.
        $this->get('/')->assertOk()->assertSee('Njiro Garden Villa')->assertSee('Serengeti Plain Lodge');

        $this->createRentals();

        // The rental now has its own homepage section, so it must not be repeated in the hotels section.
        $html = $this->get('/')->assertOk()->getContent();
        $start = strpos($html, 'id="featured-hotels"');
        $hotels = substr($html, $start, strpos($html, '</section>', $start) - $start);
        $this->assertStringContainsString('Serengeti Plain Lodge', $hotels);
        $this->assertStringNotContainsString('Njiro Garden Villa', $hotels);
        $this->assertStringContainsString('/details/vacation-rentals/1"', $html);
        $this->get('/details/hotels/1')->assertRedirect('/details/vacation-rentals/1');

        $this->assertSame([4], VacationRentalCatalogue::withoutRentals(DB::table('hotels')->where('status', '1'))->pluck('id')->all());
    }

    public function test_detail_page_shows_the_rental_and_estimates_the_stay(): void
    {
        $this->createRentals();
        $dates = ['checkin' => now()->addDays(10)->toDateString(), 'checkout' => now()->addDays(13)->toDateString()];

        $page = $this->get('/details/vacation-rentals/1?'.http_build_query($dates + ['guests' => 4]))->assertOk();
        $page->assertSee('Njiro Garden Villa');
        $page->assertSee('Quiet villa with a garden.');
        $page->assertDontSee('<b>Quiet</b>', false);
        $page->assertSee('Free Wi-Fi')->assertSee('Private pool');
        $page->assertSee('No parties.')->assertSee('Quiet after 22:00.');
        $page->assertSee('TZS 350,000 × 3 nights', false);
        $page->assertSee('TZS 1,100,000');
        $page->assertSee('Online booking opens soon');
        $page->assertSee('tel:+255700111222', false);
        $page->assertSee('storage/inventory/hotels/villa-pool.jpg', false);

        // More guests than it sleeps, and a stay that is too short.
        $this->get('/details/vacation-rentals/1?'.http_build_query($dates + ['guests' => 9]))->assertOk()->assertSee('This rental sleeps up to 8 guests.');
        $this->get('/details/vacation-rentals/1?'.http_build_query(['checkin' => $dates['checkin'], 'checkout' => now()->addDays(11)->toDateString(), 'guests' => 2]))
            ->assertOk()->assertSee('The minimum stay is 2 nights.');
        $this->get('/details/vacation-rentals/1?checkin='.$dates['checkin'])->assertOk()->assertSee('Choose a check-in date');
    }

    public function test_rental_banner_photos_open_in_the_shared_photo_viewer(): void
    {
        $this->createRentals();
        DB::table('hotels')->where('id', 1)->update(['img' => 'inventory/hotels/1/main.jpg']);
        DB::table('hotels_images')->insert(['id' => 2, 'hotel_id' => '1', 'img' => 'inventory/hotels/1/second.jpg', 'order' => '2']);

        $page = $this->get('/details/vacation-rentals/1')->assertOk();
        // The cover photo comes first, then the two gallery photos (the one made in createRentals and the new one).
        $page->assertSee('id="rental-photos"', false)
            ->assertSee('View all 3 photos')
            ->assertSee('data-photos="#rental-photos" data-start="1"', false)
            ->assertSee('data-pv', false)
            ->assertDontSee('hotel-gallery-strip', false)
            ->assertDontSee('id="rental-gallery"', false);
        $this->assertSame(1, substr_count($page->getContent(), '<dialog class="pv"'));
    }

    public function test_detail_page_hides_rentals_that_are_unpublished_or_not_rentals(): void
    {
        $this->get('/details/vacation-rentals/1')->assertNotFound();

        $this->createRentals();
        $this->get('/details/vacation-rentals/3')->assertNotFound();
        $this->get('/details/vacation-rentals/4')->assertNotFound();
        $this->get('/details/vacation-rentals/999')->assertNotFound();
    }

    public function test_quote_totals_the_stay_and_lists_what_blocks_it(): void
    {
        $rental = (object) ['nightly_rate' => '90000.00', 'cleaning_fee' => '10000.00', 'max_guests' => 2, 'min_nights' => 2, 'max_nights' => 5];

        $quote = VacationRentalCatalogue::quote($rental, '2027-01-10', '2027-01-13', 2);
        $this->assertSame(3, $quote['nights']);
        $this->assertSame(270000.0, $quote['subtotal']);
        $this->assertSame(280000.0, $quote['total']);
        $this->assertSame([], $quote['problems']);

        $this->assertCount(2, VacationRentalCatalogue::quote($rental, '2027-01-10', '2027-01-11', 3)['problems']);
        $this->assertSame(['The maximum stay is 5 nights.'], VacationRentalCatalogue::quote($rental, '2027-01-10', '2027-01-20', 2)['problems']);
    }

    // ---- Admin ----

    private function staff(int $id = 7): LegacyUser
    {
        return LegacyUser::query()->findOrFail($id);
    }

    private function rentalForm(array $overrides = []): array
    {
        return $overrides + ['property_kind' => 'Apartment', 'nightly_rate' => '120000', 'cleaning_fee' => '15000', 'bedrooms' => 2, 'beds' => 3, 'bathrooms' => 1, 'max_guests' => 4, 'min_nights' => 1];
    }

    public function test_staff_can_create_a_vacation_rental_and_it_gets_its_own_edit_page(): void
    {
        $this->createRentals();
        $this->actingAs($this->staff());

        $this->get('/admin/inventory/hotels/create')->assertOk()->assertSee('Listing type')->assertSee('Vacation rental (bnb)');

        $this->post('/admin/inventory/hotels', $this->rentalForm([
            'name' => 'Sakina Apartment', 'currency' => 'TZS', 'status' => '1', 'featured' => '0', 'location' => 'Arusha',
            'booking_age_requirement' => 18, 'listing_type' => 'vacation-rental',
        ]))->assertRedirect('/admin/inventory/hotels/6');

        $this->assertDatabaseHas('hotels', ['id' => 6, 'name' => 'Sakina Apartment', 'user_id' => 'legacy-admin-7']);
        $this->assertDatabaseHas('vacation_rental_details', ['hotel_id' => 6, 'property_kind' => 'Apartment', 'nightly_rate' => 120000, 'bedrooms' => 2, 'max_guests' => 4]);

        $this->get('/admin/inventory/hotels/6')->assertOk()
            ->assertSee('Vacation rental (bnb) details')
            ->assertDontSee('Managed room inventory')
            ->assertDontSee('Rack-rate contracts');
    }

    public function test_creating_a_plain_hotel_adds_no_rental_details_and_rental_fields_are_checked(): void
    {
        $this->createRentals();
        $this->actingAs($this->staff());

        $this->post('/admin/inventory/hotels', [
            'name' => 'Plain Lodge', 'currency' => 'TZS', 'status' => '0', 'featured' => '0', 'location' => 'Arusha',
            'booking_age_requirement' => 18, 'listing_type' => 'hotel',
        ])->assertRedirect('/admin/inventory/hotels/6');
        $this->assertDatabaseMissing('vacation_rental_details', ['hotel_id' => 6]);

        $this->post('/admin/inventory/hotels', [
            'name' => 'No Price Rental', 'currency' => 'TZS', 'status' => '0', 'featured' => '0', 'location' => 'Arusha',
            'booking_age_requirement' => 18, 'listing_type' => 'vacation-rental',
        ])->assertSessionHasErrors(['nightly_rate', 'property_kind', 'max_guests']);
        $this->assertDatabaseMissing('hotels', ['name' => 'No Price Rental']);

        $this->post('/admin/inventory/hotels', $this->rentalForm([
            'name' => 'Short Max Rental', 'currency' => 'TZS', 'status' => '0', 'featured' => '0', 'location' => 'Arusha',
            'booking_age_requirement' => 18, 'listing_type' => 'vacation-rental', 'min_nights' => 5, 'max_nights' => 2,
        ]))->assertSessionHasErrors('max_nights');
    }

    public function test_rentals_cannot_be_created_before_the_details_table_exists(): void
    {
        $this->actingAs($this->staff());

        $this->get('/admin/inventory/hotels/create')->assertOk()->assertDontSee('Listing type');
        $this->post('/admin/inventory/hotels', $this->rentalForm([
            'name' => 'Too Early', 'currency' => 'TZS', 'status' => '0', 'featured' => '0', 'location' => 'Arusha',
            'booking_age_requirement' => 18, 'listing_type' => 'vacation-rental',
        ]))->assertSessionHasErrors('listing_type');
        $this->assertDatabaseMissing('hotels', ['name' => 'Too Early']);

        // The existing admin pages keep working without the table.
        $this->get('/admin/inventory/hotels')->assertOk();
        $this->get('/admin/inventory/hotels/4')->assertOk()->assertSee('Managed room inventory')->assertDontSee('Make this a vacation rental');
    }

    public function test_an_existing_hotel_can_be_turned_into_a_rental_and_back(): void
    {
        $this->createRentals();
        $this->actingAs($this->staff());

        $this->get('/admin/inventory/hotels/4')->assertOk()->assertSee('Managed room inventory')->assertSee('Make this a vacation rental (bnb)');

        $this->put('/admin/inventory/hotels/4/vacation-rental', $this->rentalForm())->assertRedirect('/admin/inventory/hotels/4');
        $this->assertDatabaseHas('vacation_rental_details', ['hotel_id' => 4, 'nightly_rate' => 120000]);

        // Saving again updates the same row.
        $this->put('/admin/inventory/hotels/4/vacation-rental', $this->rentalForm(['nightly_rate' => '130000']))->assertRedirect('/admin/inventory/hotels/4');
        $this->assertSame(1, DB::table('vacation_rental_details')->where('hotel_id', 4)->count());
        $this->assertDatabaseHas('vacation_rental_details', ['hotel_id' => 4, 'nightly_rate' => 130000]);

        $this->delete('/admin/inventory/hotels/4/vacation-rental')->assertRedirect('/admin/inventory/hotels/4');
        $this->assertDatabaseMissing('vacation_rental_details', ['hotel_id' => 4]);
        $this->assertDatabaseHas('hotels', ['id' => 4, 'name' => 'Serengeti Plain Lodge']);
    }

    public function test_hotel_list_can_be_filtered_by_listing_type(): void
    {
        $this->createRentals();
        $this->actingAs($this->staff());

        $rentals = $this->get('/admin/inventory/hotels?type=vacation-rentals')->assertOk();
        $rentals->assertSee('Njiro Garden Villa')->assertSee('350000 / night')->assertDontSee('Serengeti Plain Lodge');

        $hotels = $this->get('/admin/inventory/hotels?type=hotels')->assertOk();
        $hotels->assertSee('Serengeti Plain Lodge')->assertDontSee('Njiro Garden Villa');

        $this->get('/admin/inventory/hotels')->assertOk()->assertSee('Serengeti Plain Lodge')->assertSee('Njiro Garden Villa');
    }

    public function test_staff_without_hotel_permission_cannot_change_rental_details(): void
    {
        $this->createRentals();
        $this->actingAs($this->staff(8));

        $this->put('/admin/inventory/hotels/4/vacation-rental', $this->rentalForm())->assertForbidden();
        $this->delete('/admin/inventory/hotels/1/vacation-rental')->assertForbidden();
        $this->assertDatabaseMissing('vacation_rental_details', ['hotel_id' => 4]);
        $this->assertDatabaseHas('vacation_rental_details', ['hotel_id' => 1]);
    }
}
