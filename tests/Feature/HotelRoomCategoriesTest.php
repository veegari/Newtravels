<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Services\HotelRoomCategories;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pongwe Beach Hotel and hotels that publish a rate sheet: room categories with photos and rack rates,
 * shown on the hotel page, with an enquiry box instead of online booking. The tables and the Pongwe
 * listing are created from the real migration files, so the files themselves are tested.
 */
class HotelRoomCategoriesTest extends TestCase
{
    private const SCHEMA = 'database/migrations/2026_12_19_000001_create_hotel_room_categories_tables.php';

    private const PONGWE = 'database/migrations/2026_12_19_000002_add_pongwe_beach_hotel.php';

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
        // The rates section lists phone codes for the booking request form.
        Schema::create('countries', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('nicename');
            $table->string('phonecode')->nullable();
            $table->string('country_status')->default('1');
        });
        DB::table('countries')->insert([
            ['id' => 1, 'nicename' => 'Tanzania', 'phonecode' => '255'],
            ['id' => 2, 'nicename' => 'Kenya', 'phonecode' => '254'],
        ]);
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

        // An ordinary hotel with no rate sheet.
        DB::table('hotels')->insert(['id' => 1, 'name' => 'Serengeti Plain Lodge', 'status' => '1', 'location' => 'Arusha', 'currency' => 'TZS', 'img' => 'blank.jpg', 'featured' => '1']);
    }

    /** Create the three tables from the real migration. */
    private function createTables(): void
    {
        (require base_path(self::SCHEMA))->up();
        HotelRoomCategories::forget();
    }

    /** Create the tables and add Pongwe Beach Hotel from the real migrations. */
    private function installPongwe(): int
    {
        $this->createTables();
        (require base_path(self::PONGWE))->up();

        return (int) DB::table('hotels')->where('name', 'Pongwe Beach Hotel')->value('id');
    }

    /** A real one-pixel PNG, so the tests do not need the GD extension. */
    private function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    }

    private function staff(int $id = 7): LegacyUser
    {
        return LegacyUser::query()->findOrFail($id);
    }

    /** A day in Peak season (14 to 31 December), in Dar es Salaam. */
    private function inPeakSeason(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 11:00', 'Africa/Dar_es_Salaam'));
    }

    public function test_the_migration_adds_the_hotel_its_six_categories_and_every_rack_rate(): void
    {
        $id = $this->installPongwe();

        $hotel = DB::table('hotels')->where('id', $id)->first();
        $this->assertSame('1', $hotel->status);
        $this->assertSame('1', $hotel->featured);
        $this->assertSame('Zanzibar', $hotel->location);
        $this->assertSame('USD', $hotel->currency);
        $this->assertSame('legacy-admin-7', $hotel->user_id);
        $this->assertNull($hotel->hotel_phone, 'the hotel\'s own contact details are not published');
        $this->assertStringContainsString('infrastructure tax of USD 4', $hotel->policy);
        $this->assertStringContainsString('25%', $hotel->cancellation);

        $names = DB::table('hotel_room_categories')->where('hotel_id', $id)->orderBy('sort_order')->pluck('units', 'name')->all();
        $this->assertSame([
            'Beachfront Rooms' => 13,
            'Garden View Rooms' => 3,
            'Sea View Suites with Private Pool' => 4,
            'Ocean Cliff Suite with Private Pool' => 2,
            'Ocean Cliff Superior Suite with Private Pool' => 1,
            '2 Bedroom Beach Front Family Suites with Private Pool' => 2,
        ], $names);

        // 48 + 30 + 12 + 12 + 24 + 16 prices: the guest counts marked NA on the sheet have no row.
        $this->assertSame(142, DB::table('hotel_room_rates')->count());

        $rate = fn (string $category, string $season, string $board, string $guests) => (float) DB::table('hotel_room_rates')
            ->join('hotel_room_categories', 'hotel_room_categories.id', '=', 'hotel_room_rates.category_id')
            ->where('hotel_room_categories.name', $category)->where('season', $season)->where('board', 'like', $board.'%')->where('occupancy', $guests)
            ->value('amount');

        $this->assertSame(368.0, $rate('Beachfront Rooms', 'Peak', 'Bed & Breakfast', 'Double'));
        $this->assertSame(469.0, $rate('Garden View Rooms', 'Low', 'Half Board', 'Triple (3 adults)'));
        $this->assertSame(1069.0, $rate('Ocean Cliff Superior Suite with Private Pool', 'Peak', 'Half Board', 'Quad (4 adults)'));
        $this->assertSame(735.0, $rate('2 Bedroom Beach Front Family Suites with Private Pool', 'All year', 'Half Board', 'Triple (1 adult + 2 children 5-11 yrs)'));
        $this->assertSame(0, DB::table('hotel_room_rates')->join('hotel_room_categories', 'hotel_room_categories.id', '=', 'hotel_room_rates.category_id')
            ->where('hotel_room_categories.name', 'Sea View Suites with Private Pool')->where('occupancy', 'like', 'Triple%')->count());
        // Ocean Cliff Suite Low season ends on 10 April like everything else (the sheet's 23 April is a typo).
        $this->assertSame('1 Mar - 10 Apr', DB::table('hotel_room_rates')->where('season', 'Low')->value('season_dates'));

        // Every season also has dates the site can read, to show the price of the season that applies today.
        $ranges = DB::table('hotel_room_rates')->distinct()->orderBy('season')->pluck('season_ranges', 'season')->all();
        $this->assertSame([
            'All year' => '01-01/04-10,06-01/12-31',
            'High' => '06-01/06-30,09-01/12-13',
            'Low' => '03-01/04-10',
            'Peak' => '01-01/02-29,07-01/08-31,12-14/12-31',
        ], $ranges);
    }

    public function test_running_the_migration_again_changes_nothing(): void
    {
        $this->installPongwe();
        (require base_path(self::PONGWE))->up();

        $this->assertSame(1, DB::table('hotels')->where('name', 'Pongwe Beach Hotel')->count());
        $this->assertSame(6, DB::table('hotel_room_categories')->count());
        $this->assertSame(142, DB::table('hotel_room_rates')->count());
    }

    public function test_a_hotel_that_staff_already_added_by_hand_is_left_alone(): void
    {
        DB::table('hotels')->insert(['id' => 9, 'name' => 'Pongwe Beach Hotel', 'status' => '1', 'desc' => 'Edited by staff', 'location' => 'Zanzibar']);

        $this->installPongwe();

        $this->assertSame(1, DB::table('hotels')->where('name', 'Pongwe Beach Hotel')->count());
        $this->assertSame('Edited by staff', DB::table('hotels')->where('id', 9)->value('desc'));
        $this->assertSame(0, DB::table('hotel_room_categories')->count());
    }

    public function test_the_migration_never_stops_a_deploy(): void
    {
        $this->createTables();

        // No staff account to own the hotel.
        DB::table('users')->delete();
        (require base_path(self::PONGWE))->up();
        $this->assertSame(0, DB::table('hotels')->where('name', 'Pongwe Beach Hotel')->count());

        // A database without the hotels table at all.
        Schema::drop('hotels');
        (require base_path(self::PONGWE))->up();
        $this->assertFalse(Schema::hasTable('hotels'));
    }

    public function test_the_hotel_page_shows_rooms_rates_notes_and_an_enquiry_box(): void
    {
        $id = $this->installPongwe();
        $this->inPeakSeason();

        $page = $this->get('/details/hotels/'.$id)->assertOk();
        $page->assertSee('Pongwe Beach Hotel')
            ->assertSee('Zanzibar')
            ->assertSee('Rooms and rates')
            ->assertSee('Rates in USD, per room per night.')
            ->assertSee('Beachfront Rooms')
            ->assertSee('Sea View Suites with Private Pool')
            ->assertSee('No children under 12 in these suites.')
            ->assertSee('Bed & Breakfast')
            ->assertSee('Half Board')
            ->assertSee('B&amp;B and dinner', false)
            ->assertSee('Triple (2 adults + 1 child 5-11 yrs)')
            ->assertSee('<strong>368 USD</strong>', false)
            ->assertSee('Good to know')
            ->assertSee('11 April to 31 May')
            ->assertSee('<h3 class="hrc-subtitle">Cancellation</h3>', false)
            ->assertSee('31 days or more before arrival')
            ->assertSee('Ask about this hotel')
            ->assertSee('href="tel:'.preg_replace('/[^0-9+]/', '', (string) config('umepata.contact.phone')).'"', false)
            ->assertSee('mailto:'.config('umepata.contact.email'), false)
            ->assertDontSee('Check room rates')
            ->assertDontSee('Sign in to get a quote');
    }

    public function test_the_hotel_page_does_not_show_seasons_room_counts_or_the_rack_rate_note(): void
    {
        $id = $this->installPongwe();
        $this->inPeakSeason();

        $page = $this->get('/details/hotels/'.$id)->assertOk();
        $page->assertDontSee('13 rooms')
            ->assertDontSee('hrc-units', false)
            ->assertDontSee('hrc-seasons', false)
            ->assertDontSee('<dt>Peak</dt>', false)
            ->assertDontSee('<th scope="col">Peak</th>', false)
            ->assertDontSee('1 Jan - 28 Feb')
            ->assertDontSee('published rack rates')
            ->assertDontSee('Rooms are not booked on this page')
            ->assertDontSee('hrc-footnote', false)
            ->assertDontSee('hrc-closed', false);
    }

    public function test_the_hotel_page_shows_the_prices_of_the_season_that_applies_today(): void
    {
        $id = $this->installPongwe();

        // Garden View Rooms, Single, Bed & Breakfast costs a different amount in each season and no other price
        // on the page matches it: Peak 333, Low 263, High 292. Beachfront Rooms, Double, Bed & Breakfast: 368, 286, 327.
        foreach ([
            '2026-12-20 11:00' => [333, 368, [263, 292]],
            '2027-03-15 11:00' => [263, 286, [333, 292]],
            '2027-06-15 11:00' => [292, 327, [333, 263]],
        ] as $date => [$garden, $beachfront, $otherSeasons]) {
            $this->travelTo(Carbon::parse($date, 'Africa/Dar_es_Salaam'));
            $page = $this->get('/details/hotels/'.$id)->assertOk();
            $page->assertSee('<strong>'.$garden.' USD</strong>', false)->assertSee('<strong>'.$beachfront.' USD</strong>', false);
            foreach ($otherSeasons as $other) {
                $page->assertDontSee('<strong>'.$other.' USD</strong>', false);
            }
        }
    }

    public function test_a_closed_hotel_shows_when_it_reopens_and_the_rates_from_that_day(): void
    {
        $id = $this->installPongwe();
        $this->travelTo(Carbon::parse('2027-05-10 11:00', 'Africa/Dar_es_Salaam'));

        $this->get('/details/hotels/'.$id)->assertOk()
            ->assertSee('The hotel is closed until 1 June. These are the rates from that day.')
            ->assertSee('<strong>292 USD</strong>', false)
            ->assertDontSee('<strong>333 USD</strong>', false)
            ->assertDontSee('<strong>263 USD</strong>', false);

        $this->travelTo(Carbon::parse('2027-06-01 08:00', 'Africa/Dar_es_Salaam'));
        $this->get('/details/hotels/'.$id)->assertOk()->assertDontSee('The hotel is closed');
    }

    public function test_the_season_is_picked_by_the_calendar_day_in_tanzania(): void
    {
        $id = $this->installPongwe();
        $beachfrontDouble = fn (?Carbon $day = null): float => HotelRoomCategories::forHotel($id, $day)->firstWhere('name', 'Beachfront Rooms')->rows[1]['amounts'][0];

        // Peak starts on 14 December. 22:30 UTC on the 13th is already 01:30 on the 14th in Dar es Salaam.
        $this->travelTo(Carbon::parse('2026-12-13 22:30', 'UTC'));
        $this->assertSame(368.0, $beachfrontDouble());
        $this->travelTo(Carbon::parse('2026-12-13 20:30', 'UTC'));
        $this->assertSame(327.0, $beachfrontDouble());
    }

    public function test_every_day_of_the_year_has_the_right_season_or_a_closed_notice(): void
    {
        $id = $this->installPongwe();
        $on = fn (string $date) => HotelRoomCategories::forHotel($id, Carbon::parse($date, 'Africa/Dar_es_Salaam'))->firstWhere('name', 'Beachfront Rooms');
        $double = fn (string $date): float => $on($date)->rows[1]['amounts'][0];

        $this->assertSame(368.0, $double('2027-01-01'), 'Peak starts on 1 January');
        $this->assertSame(368.0, $double('2027-02-28'));
        $this->assertSame(368.0, $double('2028-02-29'), 'a leap day is still Peak');
        $this->assertSame(286.0, $double('2027-03-01'), 'Low starts on 1 March');
        $this->assertSame(286.0, $double('2027-04-10'), 'Low ends on 10 April');
        $this->assertSame(327.0, $double('2027-06-30'), 'High');
        $this->assertSame(368.0, $double('2027-07-01'), 'Peak again in July and August');
        $this->assertSame(368.0, $double('2027-08-31'));
        $this->assertSame(327.0, $double('2027-09-01'), 'High again from September');
        $this->assertSame(327.0, $double('2027-12-13'));
        $this->assertSame(368.0, $double('2027-12-14'), 'Peak from 14 December');
        $this->assertSame(368.0, $double('2027-12-31'));

        // Closed from 11 April to 31 May: the rates of 1 June, and the date it reopens.
        foreach (['2027-04-11', '2027-05-01', '2027-05-31'] as $date) {
            $category = $on($date);
            $this->assertSame('1 June', $category->opens, $date);
            $this->assertSame(327.0, $category->rows[1]['amounts'][0], $date);
        }
        foreach (['2027-04-10', '2027-06-01', '2026-12-20'] as $date) {
            $this->assertNull($on($date)->opens, $date);
        }
    }

    public function test_a_category_priced_all_year_keeps_its_price_and_shows_both_meal_plans(): void
    {
        $id = $this->installPongwe();
        $family = fn (string $date) => HotelRoomCategories::forHotel($id, Carbon::parse($date, 'Africa/Dar_es_Salaam'))
            ->firstWhere('name', '2 Bedroom Beach Front Family Suites with Private Pool');

        $this->assertSame($family('2026-12-20')->rows, $family('2027-03-15')->rows);
        $this->assertSame($family('2026-12-20')->rows, $family('2027-09-15')->rows);
        $this->assertSame(['Bed & Breakfast', 'Half Board (B&B and dinner)'], $family('2026-12-20')->boards);

        $rows = collect($family('2026-12-20')->rows)->keyBy('label');
        $this->assertSame(553.0, $rows['Single']['amounts'][0]);
        $this->assertSame(735.0, $rows['Triple (1 adult + 2 children 5-11 yrs)']['amounts'][1]);
    }

    public function test_each_occupancy_shows_guest_icons_and_the_ages_of_children(): void
    {
        $id = $this->installPongwe();
        $this->inPeakSeason();

        $page = $this->get('/details/hotels/'.$id)->assertOk();
        $page->assertSee('class="hrc-people" role="img" aria-label="1 adult"', false)
            ->assertSee('aria-label="2 adults"', false)
            ->assertSee('aria-label="2 adults, 1 child"', false)
            ->assertSee('aria-label="1 adult, 2 children"', false)
            // The labels already say "5-11 yrs", so the ages are not repeated on a line of their own.
            ->assertDontSee('hrc-child-ages', false)
            ->assertSee('hrc-person hrc-adult', false)
            ->assertSee('hrc-person hrc-child', false);
    }

    public function test_each_guest_count_is_its_own_box_with_a_meal_plan_choice_and_a_room_quantity(): void
    {
        $id = $this->installPongwe();
        $this->inPeakSeason();

        $page = $this->get('/details/hotels/'.$id)->assertOk();
        $html = $page->getContent();
        // 8 + 5 + 2 + 2 + 4 + 8 guest counts across the six room types.
        $this->assertSame(29, substr_count($html, '<div class="hrc-rate" data-rate'));
        $this->assertSame(29, substr_count($html, 'class="hrc-pick" data-pick'));
        $this->assertSame(29, substr_count($html, '<select class="hrc-qty" data-qty'));
        $page->assertSee('type="radio" name="plan-', false)
            ->assertSee('<span class="hrc-plan-price">447 USD</span>', false)
            ->assertSee('per room per night')
            ->assertSee('<option value="0">0</option>', false);
    }

    public function test_one_booking_request_form_for_the_page_with_its_bar_and_script(): void
    {
        $id = $this->installPongwe();
        $this->inPeakSeason();

        $page = $this->get('/details/hotels/'.$id)->assertOk();
        $html = $page->getContent();
        $action = 'action="'.route('customer.bookings.room-categories.store').'"';
        // One form and one country list for the whole page, not one per price.
        $this->assertSame(1, substr_count($html, $action));
        $this->assertSame(1, substr_count($html, 'Tanzania (+255)'));
        $page->assertSee($action, false)
            ->assertSee('<form class="hrc-request-form"', false)
            ->assertSee('name="hotel_id" value="'.$id.'"', false)
            ->assertSee('name="category_id"', false)
            ->assertSee('name="quantity"', false)
            ->assertSee('Tanzania (+255)')
            ->assertSee('Kenya (+254)')
            ->assertSee('data-hrc-bar', false)
            ->assertSee('Continue booking')
            ->assertSee('Send booking request')
            ->assertSee('This is a booking request, not an instant confirmation.')
            // The storefront layout only prints the "head" and "scripts" stacks; the script goes in "scripts".
            ->assertSee("document.querySelector('[data-hrc]')", false);
    }

    public function test_the_form_opens_again_with_its_messages_after_a_failed_send(): void
    {
        $id = $this->installPongwe();
        $this->inPeakSeason();
        $category = (int) DB::table('hotel_room_categories')->where('hotel_id', $id)->where('name', 'Beachfront Rooms')->value('id');

        // The session here is stored as JSON, so the error bag is given the way it is read back: messages and format per bag.
        $errors = ['default' => ['messages' => ['checkin' => ['The check-in field is required.']], 'format' => ':message']];
        $page = $this->withSession([
            'errors' => $errors,
            '_old_input' => ['category_id' => (string) $category, 'occupancy' => 'Double', 'board' => 'Bed & Breakfast', 'quantity' => '2', 'contact' => ['first_name' => 'Amina'], 'guests' => [['first_name' => 'Amina', 'last_name' => 'Juma']]],
        ])->get('/details/hotels/'.$id)->assertOk();

        $page->assertSee('class="hrc-co-errors"', false)
            ->assertSee('The check-in field is required.')
            ->assertSee('name="contact[first_name]" maxlength="50" value="Amina"', false)
            ->assertSee('name="category_id" value="'.$category.'"', false)
            ->assertSee('data-old=\'{"category":"'.$category.'","occupancy":"Double"', false);
    }

    public function test_trade_rates_and_the_hotels_own_phone_numbers_never_appear(): void
    {
        $id = $this->installPongwe();

        $page = $this->get('/details/hotels/'.$id)->assertOk();
        $page->assertDontSee('trade rate', false)->assertDontSee('Special Trade', false)->assertDontSee('+255 773', false);
        // 294 is the Beachfront Peak Bed & Breakfast price on the trade sheet; the public rack rate is 368.
        $page->assertDontSee('<strong>294 USD</strong>', false);
    }

    public function test_photos_appear_in_their_category_and_a_category_without_photos_still_works(): void
    {
        $id = $this->installPongwe();
        $beachfront = (int) DB::table('hotel_room_categories')->where('hotel_id', $id)->where('name', 'Beachfront Rooms')->value('id');
        DB::table('hotel_room_category_images')->insert([
            ['category_id' => $beachfront, 'img' => 'inventory/hotels/'.$id.'/rooms/'.$beachfront.'/beach-room.jpg', 'sort_order' => 0],
            ['category_id' => $beachfront, 'img' => 'inventory/hotels/'.$id.'/rooms/'.$beachfront.'/beach-bath.jpg', 'sort_order' => 1],
        ]);

        $page = $this->get('/details/hotels/'.$id)->assertOk();
        $page->assertSee('/storage/inventory/hotels/'.$id.'/rooms/'.$beachfront.'/beach-room.jpg', false)
            ->assertSee('beach-bath.jpg', false)
            ->assertSee('View 2 photos of Beachfront Rooms')
            ->assertSee('hrc-pic-empty', false)
            ->assertDontSee('photos of Garden View Rooms')
            ->assertDontSee('photo of Garden View Rooms');
    }

    public function test_an_ordinary_hotel_page_is_unchanged(): void
    {
        $this->installPongwe();

        $this->get('/details/hotels/1')->assertOk()
            ->assertSee('Serengeti Plain Lodge')
            ->assertSee('Check room rates')
            ->assertDontSee('Rooms and rates')
            ->assertDontSee('Ask about this hotel');
    }

    public function test_pages_keep_working_before_the_tables_exist(): void
    {
        $this->get('/details/hotels/1')->assertOk()->assertSee('Check room rates');
        $this->get('/hotels')->assertOk();
    }

    public function test_the_hotels_page_features_pongwe_with_a_from_price_for_the_season_that_applies_today(): void
    {
        $this->installPongwe();

        // The lowest Bed & Breakfast price now: Peak season, Garden View, USD 333.
        $this->inPeakSeason();
        $this->get('/hotels')->assertOk()
            ->assertSee('Pongwe Beach Hotel')
            ->assertSee('From USD 333')
            ->assertSee('per room, per night');

        // In Low season the same room is USD 263, and in High season USD 292.
        $this->travelTo(Carbon::parse('2027-03-15 11:00', 'Africa/Dar_es_Salaam'));
        $this->get('/hotels')->assertOk()->assertSee('From USD 263')->assertDontSee('From USD 333');
        $this->travelTo(Carbon::parse('2027-06-15 11:00', 'Africa/Dar_es_Salaam'));
        $this->get('/hotels')->assertOk()->assertSee('From USD 292');

        // Closed (11 April to 31 May): the price from the day it reopens.
        $this->travelTo(Carbon::parse('2027-05-10 11:00', 'Africa/Dar_es_Salaam'));
        $this->get('/hotels')->assertOk()->assertSee('From USD 292');
    }

    public function test_staff_add_and_remove_category_photos(): void
    {
        Storage::fake('public');
        $id = $this->installPongwe();
        $category = (int) DB::table('hotel_room_categories')->where('hotel_id', $id)->where('name', 'Garden View Rooms')->value('id');
        $this->actingAs($this->staff());

        $edit = $this->get('/admin/inventory/hotels/'.$id)->assertOk();
        // The older "Managed room inventory" section is shown on hotel pages again, beside the categories.
        $edit->assertSee('Room categories and photos')->assertSee('Garden View Rooms')->assertSee('Managed room inventory');

        $this->post(route('admin.inventory.room-categories.images.store', [$id, $category]), ['images' => [$this->png('garden-room.png')]])
            ->assertRedirect();
        $image = DB::table('hotel_room_category_images')->where('category_id', $category)->first();
        $this->assertNotNull($image);
        $this->assertStringStartsWith('inventory/hotels/'.$id.'/rooms/'.$category.'/', $image->img);
        Storage::disk('public')->assertExists($image->img);

        $this->delete(route('admin.inventory.room-categories.images.destroy', [$id, $category, $image->id]))->assertRedirect();
        $this->assertSame(0, DB::table('hotel_room_category_images')->where('category_id', $category)->count());
        Storage::disk('public')->assertMissing($image->img);
    }

    public function test_photo_uploads_are_checked_and_limited_to_staff_with_hotel_permission(): void
    {
        Storage::fake('public');
        $id = $this->installPongwe();
        $category = (int) DB::table('hotel_room_categories')->where('hotel_id', $id)->value('id');
        $url = route('admin.inventory.room-categories.images.store', [$id, $category]);

        $this->post($url, ['images' => [$this->png('a.png')]])->assertRedirect(); // guests are sent to sign in
        $this->assertSame(0, DB::table('hotel_room_category_images')->count());

        $this->actingAs($this->staff(8));
        $this->post($url, ['images' => [$this->png('a.png')]])->assertForbidden();

        $this->actingAs($this->staff());
        $this->post($url, ['images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('images.0');
        $this->post(route('admin.inventory.room-categories.images.store', [$id + 50, $category]), ['images' => [$this->png('a.png')]])->assertNotFound();
        $this->assertSame(0, DB::table('hotel_room_category_images')->count());
    }

    public function test_category_photo_urls_are_generated_by_the_public_storage_disk(): void
    {
        Storage::fake('public');
        $path = 'inventory/hotels/32/rooms/6/room.jpg';
        Storage::disk('public')->put($path, 'image');

        $this->assertSame(Storage::disk('public')->url($path), HotelRoomCategories::imageUrl($path));
        $this->assertSame('https://images.example.test/room.jpg', HotelRoomCategories::imageUrl('https://images.example.test/room.jpg'));
    }
}
