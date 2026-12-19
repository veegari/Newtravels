<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Services\HotelRoomCategories;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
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

        $page = $this->get('/details/hotels/'.$id)->assertOk();
        $page->assertSee('Pongwe Beach Hotel')
            ->assertSee('Zanzibar')
            ->assertSee('Rooms and rates')
            ->assertSee('Beachfront Rooms')
            ->assertSee('13 rooms')
            ->assertSee('1 room')
            ->assertSee('Sea View Suites with Private Pool')
            ->assertSee('No children under 12 in these suites.')
            ->assertSee('1 Jan - 28 Feb, 1 Jul - 31 Aug and 14 - 31 Dec')
            ->assertSee('Bed & Breakfast')
            ->assertSee('Half Board (B&amp;B and dinner)', false)
            ->assertSee('Triple (2 adults + 1 child 5-11 yrs)')
            ->assertSee('>368<', false)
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

    public function test_trade_rates_and_the_hotels_own_phone_numbers_never_appear(): void
    {
        $id = $this->installPongwe();

        $page = $this->get('/details/hotels/'.$id)->assertOk();
        $page->assertDontSee('trade rate', false)->assertDontSee('Special Trade', false)->assertDontSee('+255 773', false);
        // 294 is the Beachfront Peak Bed & Breakfast price on the trade sheet; the public rack rate is 368.
        $page->assertDontSee('>294<', false);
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
            ->assertSee('hrc-photos-2', false)
            ->assertSee('Beachfront Rooms, photo 2')
            ->assertDontSee('Garden View Rooms, photo 1');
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

    public function test_the_hotels_page_features_pongwe_with_a_from_price(): void
    {
        $this->installPongwe();

        // The lowest Bed & Breakfast rate on the sheet is the Garden View Low season price of USD 263.
        $this->get('/hotels')->assertOk()
            ->assertSee('Pongwe Beach Hotel')
            ->assertSee('From USD 263')
            ->assertSee('per room, per night');
    }

    public function test_staff_add_and_remove_category_photos(): void
    {
        Storage::fake('public');
        $id = $this->installPongwe();
        $category = (int) DB::table('hotel_room_categories')->where('hotel_id', $id)->where('name', 'Garden View Rooms')->value('id');
        $this->actingAs($this->staff());

        $edit = $this->get('/admin/inventory/hotels/'.$id)->assertOk();
        $edit->assertSee('Room categories and photos')->assertSee('Garden View Rooms')->assertDontSee('Managed room inventory');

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
}
