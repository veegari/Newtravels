<?php

namespace Tests\Feature\Concerns;

use App\Models\LegacyUser;
use App\Services\HotelRoomCategories;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tables an admin hotel page and a hotel detail page read (as small stand-ins), a staff member with hotel
 * permission and one without, and the real migrations that create the room-rate tables and the Pongwe listing.
 */
trait BuildsHotelTables
{
    private const SCHEMA = 'database/migrations/2026_12_19_000001_create_hotel_room_categories_tables.php';

    private const PONGWE = 'database/migrations/2026_12_19_000002_add_pongwe_beach_hotel.php';

    /** Later additive migrations to the room tables, run after the first one. */
    private const LATER = [
        'database/migrations/2026_12_23_000001_create_hotel_managed_room_content_tables.php',
        'database/migrations/2026_12_23_000002_add_rack_rate_source_to_hotel_room_categories.php',
        'database/migrations/2026_12_23_000003_add_rack_rate_import_name_to_hotel_room_categories.php',
        'database/migrations/2026_12_23_000004_add_pricing_basis_to_hotel_room_categories.php',
        'database/migrations/2026_12_23_000005_add_occupancy_to_hotel_room_category_images.php',
    ];

    /** Staff 7 (Admin, may add, edit and delete hotels) and 8 (Support, no hotel permission), and an ordinary hotel. */
    private function buildStubTables(): void
    {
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
        DB::table('users_roles')->insert(['type_name' => 'Admin', 'permissions' => json_encode(['hotels' => ['page_access' => '', 'add' => '', 'edit' => '', 'delete' => '']])]);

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

        // The columns and tables added to the room tables afterwards (pricing basis, per-occupancy photos,
        // room amenities and so on) come from their real migrations too, so tests see the live shape.
        foreach (self::LATER as $migration) {
            (require base_path($migration))->up();
        }

        HotelRoomCategories::forget();
    }

    /** Create the tables and add Pongwe Beach Hotel from the real migrations. */
    private function installPongwe(): int
    {
        $this->createTables();
        (require base_path(self::PONGWE))->up();

        return (int) DB::table('hotels')->where('name', 'Pongwe Beach Hotel')->value('id');
    }

    private function staff(int $id = 7): LegacyUser
    {
        return LegacyUser::query()->findOrFail($id);
    }
}
