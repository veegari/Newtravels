<?php

namespace Tests\Feature;

use App\Services\HouseCatalogue;
use App\Services\VacationRentalCatalogue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The featured sections on the homepage: Vacation Rentals, Houses (For rent / For sale),
 * Hotels and Tours, each with a "View all" link and a "none listed" message.
 */
class HomeFeaturedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** The HTML of one homepage section. */
    private function section(string $html, string $key): string
    {
        $start = strpos($html, 'id="featured-'.$key.'"');
        $this->assertNotFalse($start, 'Section '.$key.' is on the homepage');

        return substr($html, $start, strpos($html, '</section>', $start) - $start);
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
        DB::table('hotels')->insert($extra + ['id' => $id, 'name' => $name, 'location' => $city, 'status' => '1', 'featured' => '1', 'stars' => 4, 'img' => 'blank.jpg']);
    }

    public function test_every_section_says_so_when_nothing_is_listed(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        foreach (['No vacation rentals listed yet.', 'No houses listed yet.', 'No hotels listed yet.', 'No tours listed yet.'] as $message) {
            $this->assertStringContainsString($message, $html);
        }
        // Cars have no page of their own, so that section only appears when there are cars.
        $this->assertStringNotContainsString('Cars for your journey', $html);
    }

    public function test_sections_come_in_order_and_each_links_to_its_page(): void
    {
        $page = $this->get('/')->assertOk();

        $page->assertSeeInOrder(['Featured vacation rentals', 'Featured houses', 'Featured hotels', 'Featured tours']);
        foreach (['vacation-rentals', 'houses', 'hotels', 'tours'] as $module) {
            $this->assertStringContainsString('href="'.route('travel.module', $module).'"', $this->section($page->getContent(), $module));
        }
    }

    public function test_houses_section_has_rent_and_sale_tabs_and_starts_on_rent(): void
    {
        $this->createHouses();
        $this->house(1, ['title' => 'Njiro Family Home']);
        $this->house(2, ['title' => 'Kisongo Plot House', 'purpose' => 'sale', 'price' => 250000000]);
        $this->house(3, ['title' => 'Sakina Apartment', 'city' => 'Dar es Salaam']);
        $this->house(4, ['title' => 'Not Featured House', 'featured' => false]);
        $this->house(5, ['title' => 'Draft House', 'status' => 'draft']);

        $houses = $this->section($this->get('/')->assertOk()->getContent(), 'houses');

        $this->assertStringContainsString('data-filter="rent"', $houses);
        $this->assertStringContainsString('data-filter="sale"', $houses);
        $this->assertMatchesRegularExpression('/For rent <span>2<\/span>/', $houses);
        $this->assertMatchesRegularExpression('/For sale <span>1<\/span>/', $houses);
        $this->assertStringContainsString('aria-pressed="true">For rent', str_replace(["\n", '  '], ' ', $houses));
        // Rent houses are showing, the sale house waits behind its tab.
        $this->assertMatchesRegularExpression('/\/details\/houses\/1" data-group="rent"\s*>/', $houses);
        $this->assertMatchesRegularExpression('/\/details\/houses\/3" data-group="rent"\s*>/', $houses);
        $this->assertMatchesRegularExpression('/\/details\/houses\/2" data-group="sale"\s+hidden\s*>/', $houses);
        $this->assertStringNotContainsString('Not Featured House', $houses);
        $this->assertStringNotContainsString('Draft House', $houses);
        $this->assertStringNotContainsString('mp-empty', $houses);
    }

    public function test_houses_section_starts_on_sale_when_nothing_is_for_rent(): void
    {
        $this->createHouses();
        $this->house(1, ['title' => 'Kisongo Plot House', 'purpose' => 'sale']);

        $houses = $this->section($this->get('/')->assertOk()->getContent(), 'houses');

        $this->assertMatchesRegularExpression('/\/details\/houses\/1" data-group="sale"\s*>/', $houses);
        $this->assertMatchesRegularExpression('/For rent <span>0<\/span>/', $houses);
    }

    public function test_hotels_section_has_city_chips_and_shows_the_first_eight(): void
    {
        $this->createHotels();
        foreach (range(1, 10) as $id) {
            $this->hotel($id, 'Arusha Hotel '.$id, 'Arusha');
        }
        $this->hotel(11, 'Tanga Beach Resort', 'Tanga');
        $this->hotel(12, 'Not Featured Inn', 'Arusha', ['featured' => '0']);
        $this->hotel(13, 'Switched Off Lodge', 'Arusha', ['status' => '0']);

        $hotels = $this->section($this->get('/')->assertOk()->getContent(), 'hotels');

        $this->assertMatchesRegularExpression('/data-filter="all" aria-pressed="true">All <span>11<\/span>/', $hotels);
        $this->assertStringContainsString('data-filter="Arusha"', $hotels);
        $this->assertStringContainsString('data-filter="Tanga"', $hotels);
        $this->assertSame(11, preg_match_all('/<a class="mp-card"/', $hotels));
        $this->assertSame(3, preg_match_all('/<a class="mp-card"[^>]*\shidden\s*>/', $hotels), 'Cards after the first eight wait behind the city chips');
        $this->assertStringNotContainsString('Not Featured Inn', $hotels);
        $this->assertStringNotContainsString('Switched Off Lodge', $hotels);
    }

    public function test_hotels_in_a_single_city_get_no_chips(): void
    {
        $this->createHotels();
        $this->hotel(1, 'Arusha Coffee Lodge', 'Arusha');

        $hotels = $this->section($this->get('/')->assertOk()->getContent(), 'hotels');

        $this->assertStringContainsString('Arusha Coffee Lodge', $hotels);
        $this->assertStringNotContainsString('data-filter=', $hotels);
    }

    public function test_vacation_rentals_section_shows_featured_rentals(): void
    {
        $this->createHotels();
        (require base_path('database/migrations/2026_12_15_000001_create_vacation_rental_details_table.php'))->up();
        VacationRentalCatalogue::forget();
        $this->hotel(1, 'Meru View Villa', 'Arusha', ['currency' => 'USD']);
        $this->hotel(2, 'Plain Hotel', 'Arusha');
        DB::table('vacation_rental_details')->insert(['hotel_id' => 1, 'property_kind' => 'Villa', 'nightly_rate' => 120, 'bedrooms' => 3, 'max_guests' => 6, 'created_at' => now(), 'updated_at' => now()]);

        $page = $this->get('/')->assertOk();
        $rentals = $this->section($page->getContent(), 'vacation-rentals');
        $hotels = $this->section($page->getContent(), 'hotels');

        $this->assertStringContainsString('Meru View Villa', $rentals);
        $this->assertStringContainsString('From USD 120', $rentals);
        $this->assertStringNotContainsString('Plain Hotel', $rentals);
        // A rental is not repeated in the hotels section.
        $this->assertStringContainsString('Plain Hotel', $hotels);
        $this->assertStringNotContainsString('Meru View Villa', $hotels);
    }

    public function test_tours_section_reads_the_existing_tour_is_featured_column(): void
    {
        // The existing tours table marks featured tours in tour_is_featured (there is no "featured" column).
        Schema::create('tours', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('img')->nullable();
            $table->string('location')->nullable();
            $table->integer('tour_days')->nullable();
            $table->decimal('tour_adult_price', 12, 2)->default(0);
            $table->string('status');
            $table->string('tour_status');
            $table->string('tour_is_featured')->default('0');
            $table->integer('tour_order')->default(0);
        });
        $base = ['status' => '1', 'tour_status' => 'Yes', 'tour_is_featured' => '1', 'img' => 'blank.jpg', 'location' => 'Arusha', 'tour_days' => 1, 'tour_adult_price' => 150];
        DB::table('tours')->insert(['name' => 'Ngorongoro Crater Day Tour'] + $base);
        DB::table('tours')->insert(['name' => 'Zanzibar Spice Tour', 'tour_is_featured' => 'Yes'] + $base);
        DB::table('tours')->insert(['name' => 'Not Featured Tour', 'tour_is_featured' => '0'] + $base);
        DB::table('tours')->insert(['name' => 'Also Not Featured Tour', 'tour_is_featured' => 'No'] + $base);
        DB::table('tours')->insert(['name' => 'Switched Off Tour', 'tour_status' => 'No'] + $base);

        $tours = $this->section($this->get('/')->assertOk()->getContent(), 'tours');

        $this->assertStringContainsString('Ngorongoro Crater Day Tour', $tours);
        $this->assertStringContainsString('Zanzibar Spice Tour', $tours);
        $this->assertStringContainsString('From USD 150', $tours); // no currency column: the default currency is used
        $this->assertStringNotContainsString('Not Featured Tour', $tours);
        $this->assertStringNotContainsString('Also Not Featured Tour', $tours);
        $this->assertStringNotContainsString('Switched Off Tour', $tours);
        $this->assertStringNotContainsString('mp-empty', $tours);
    }

    public function test_tours_section_also_reads_the_featured_column_the_admin_saves(): void
    {
        // The shape the admin writes: a "featured" column and the tour's own currency, no tour_order.
        Schema::create('tours', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('img')->nullable();
            $table->string('location')->nullable();
            $table->string('currency')->nullable();
            $table->integer('tour_days')->nullable();
            $table->decimal('tour_adult_price', 10, 2)->default(0);
            $table->string('status');
            $table->string('tour_status');
            $table->string('featured');
        });
        $base = ['location' => 'Arusha', 'currency' => 'TZS', 'tour_days' => 2, 'tour_adult_price' => 450000, 'status' => '1', 'tour_status' => 'Yes'];
        DB::table('tours')->insert(['name' => 'Lake Manyara Safari', 'featured' => '1'] + $base);
        DB::table('tours')->insert(['name' => 'Plain Tour', 'featured' => '0'] + $base);

        $tours = $this->section($this->get('/')->assertOk()->getContent(), 'tours');

        $this->assertStringContainsString('Lake Manyara Safari', $tours);
        $this->assertStringContainsString('From TZS 450,000', $tours);
        $this->assertStringNotContainsString('Plain Tour', $tours);
    }

    public function test_cars_section_appears_only_when_there_are_cars(): void
    {
        Schema::create('cars', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('img')->nullable();
            $table->string('car_city')->nullable();
            $table->string('car_country')->nullable();
            $table->integer('car_passengers')->nullable();
            $table->string('status');
            $table->string('car_status');
            $table->string('featured')->default('0');
            $table->integer('car_order')->default(0);
        });
        $this->get('/')->assertOk()->assertDontSee('Cars for your journey');

        DB::table('cars')->insert(['name' => 'Toyota Land Cruiser', 'img' => 'blank.jpg', 'car_city' => 'Arusha', 'car_country' => 'Tanzania', 'car_passengers' => 7, 'status' => '1', 'car_status' => 'Yes']);

        $this->get('/')->assertOk()->assertSee('Cars for your journey')->assertSee('Toyota Land Cruiser')->assertSee('7 seats');
    }

    public function test_the_homepage_still_loads_when_one_section_cannot_be_read(): void
    {
        // A tours table that lacks the columns the section needs must not take the homepage down.
        Schema::create('tours', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('tour_is_featured')->default('1');
        });
        DB::table('tours')->insert(['tour_is_featured' => '1']);

        $this->get('/')->assertOk()->assertSee('Featured tours')->assertSee('No tours listed yet.');
    }
}
