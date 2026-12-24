<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InventoryCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('user_id');
            $table->string('user_type');
            $table->string('status');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
        });
        DB::table('users')->insert([
            'id' => 7, 'user_id' => 'legacy-admin-7', 'user_type' => 'Admin',
            'status' => '1', 'first_name' => 'Staff', 'last_name' => 'Member',
            'email' => 'staff@example.test',
        ]);
        Schema::create('users_roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->text('permissions')->nullable();
        });
        DB::table('users_roles')->insert([
            'type_name' => 'Admin',
            'permissions' => json_encode([
                'hotels' => ['add' => '', 'edit' => ''],
                'tours' => ['add' => '', 'edit' => ''],
                'cars' => ['add' => '', 'edit' => ''],
            ]),
        ]);
        Schema::create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('status');
        });
        DB::table('currencies')->insert(['name' => 'USD', 'status' => '1']);
        Schema::create('tours_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        DB::table('tours_types')->insert(['id' => 2, 'name' => 'Private']);
        Schema::create('hotels', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('status');
            $table->string('img')->nullable();
            $table->integer('hotel_type_id');
            $table->string('accommodation_type', 100)->nullable();
            $table->text('desc')->nullable();
            $table->string('stars')->nullable();
            $table->string('featured');
            $table->string('user_id');
            $table->string('location')->nullable();
            $table->text('amenities')->nullable();
            $table->text('policy')->nullable();
            $table->string('hotel_email')->nullable();
            $table->string('hotel_phone')->nullable();
            $table->string('hotel_website')->nullable();
            $table->string('refundable');
            $table->string('currency');
            $table->string('address')->nullable();
            $table->string('checkin')->nullable();
            $table->string('checkout')->nullable();
            $table->text('cancellation');
            $table->integer('booking_age_requirement');
        });
        Schema::create('tours', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->integer('tour_owned_by');
            $table->integer('tour_type')->nullable();
            $table->text('location')->nullable();
            $table->integer('tour_max_adults');
            $table->integer('tour_max_child');
            $table->integer('tour_max_infant');
            $table->decimal('tour_adult_price', 12, 2);
            $table->decimal('tour_child_price', 12, 2);
            $table->decimal('tour_infant_price', 12, 2);
            $table->integer('tour_days')->nullable();
            $table->integer('tour_nights')->nullable();
            $table->integer('tour_hours')->nullable();
            $table->string('tour_status');
            $table->string('img')->nullable();
            $table->string('module');
            $table->string('status');
            $table->string('featured');
            $table->string('user_id');
            $table->string('module_type');
            $table->string('currency');
            $table->string('refundable');
            $table->integer('rating');
            $table->text('desc')->nullable();
            $table->text('policy')->nullable();
            $table->integer('tour_created_at')->nullable();
        });
        Schema::create('hotels_settings', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('setting_type');
            $table->string('name');
            $table->integer('map_id')->default(0);
        });
        Schema::create('hotels_amenties_fk', function (Blueprint $table): void {
            $table->integer('hotel_id');
            $table->integer('amenity_id');
            $table->primary(['hotel_id', 'amenity_id']);
        });
        Schema::create('tours_inclusions', function (Blueprint $table): void {
            $table->integer('inclusions_id')->primary();
            $table->string('name');
        });
        Schema::create('tours_exclusions', function (Blueprint $table): void {
            $table->integer('exclusions_id')->primary();
            $table->string('name');
        });
        Schema::create('tours_inclusions_rel', function (Blueprint $table): void {
            $table->integer('tour_id');
            $table->integer('inclusions_id');
        });
        Schema::create('tours_exclusions_rel', function (Blueprint $table): void {
            $table->integer('tour_id');
            $table->integer('exclusions_id');
        });
        Schema::create('hotels_images', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('img');
            $table->string('source_url')->nullable();
            $table->string('source_page')->nullable();
            $table->string('hotel_id');
            $table->dateTime('image_created_at');
            $table->string('order')->nullable();
        });
        Schema::create('tours_images', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('img');
            $table->string('tour_id');
            $table->dateTime('image_created_at');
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
        Schema::create('tours_translations', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('tour_id');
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
        DB::table('languages')->insert(['id' => 1, 'name' => 'Swahili', 'language_code' => 'sw', 'country_id' => 'TZ', 'status' => '1']);
        Schema::create('car_images', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('car_id');
            $table->string('img');
            $table->timestamp('image_created_at')->useCurrent();
            $table->unsignedInteger('sort_order')->default(0);
        });
        Schema::create('cars_translations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('car_id');
            $table->unsignedInteger('language_id');
            $table->string('name')->nullable();
            $table->text('desc')->nullable();
            $table->text('policy')->nullable();
            $table->unique(['car_id', 'language_id']);
        });
        Schema::create('hotels_rooms', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('hotel_id');
            $table->integer('room_type_id');
            $table->integer('room_quantity');
            $table->text('room_desc');
            $table->string('status');
        });
        Schema::create('hotel_room_blocked_dates', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->integer('hotel_id');
            $table->integer('room_id');
            $table->date('blocked_date');
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['room_id', 'blocked_date']);
        });

        Schema::create('cars', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->integer('user_id');
            $table->integer('car_passengers')->nullable();
            $table->integer('car_doors')->nullable();
            $table->string('car_transmission')->nullable();
            $table->string('car_baggage')->nullable();
            $table->integer('price');
            $table->text('policy')->nullable();
            $table->text('desc')->nullable();
            $table->string('car_address')->nullable();
            $table->string('airport_code')->nullable();
            $table->string('car_country');
            $table->string('car_city');
            $table->string('car_status');
            $table->string('img')->nullable();
            $table->string('module');
            $table->string('status');
            $table->string('featured');
            $table->string('currency');
            $table->string('refundable');
            $table->integer('car_created_at')->nullable();
        });
    }

    public function test_staff_can_create_hotel_with_uploaded_image_and_legacy_owner_reference(): void
    {
        $this->actingAs($this->staff());
        $this->post('/admin/inventory/hotels', [
            'name' => 'New Safari Lodge', 'currency' => 'USD', 'status' => '0', 'featured' => '0',
            'location' => 'Serengeti', 'booking_age_requirement' => 18, 'accommodation_type' => 'Safari Lodge',
            'image' => UploadedFile::fake()->image('lodge.jpg'),
        ])->assertRedirect('/admin/inventory/hotels/1');

        $hotel = DB::table('hotels')->first();
        $this->assertSame('legacy-admin-7', $hotel->user_id);
        $this->assertSame('0', $hotel->status);
        $this->assertSame('Safari Lodge', $hotel->accommodation_type);
        $this->assertStringStartsWith('inventory/hotels/', $hotel->img);
        Storage::disk('public')->assertExists($hotel->img);
    }

    public function test_staff_can_create_tour_and_car_with_their_distinct_legacy_owner_fields(): void
    {
        $this->actingAs($this->staff());
        $this->post('/admin/inventory/tours', [
            'name' => 'Crater Day Tour', 'currency' => 'USD', 'status' => '0', 'featured' => '0',
            'location' => 'Ngorongoro', 'tour_type' => 2,
            'tour_max_adults' => 6, 'tour_max_child' => 2, 'tour_max_infant' => 1,
            'tour_adult_price' => 300, 'tour_child_price' => 150, 'tour_infant_price' => 0,
            'tour_status' => 'Yes',
        ])->assertRedirect('/admin/inventory/tours/1');

        $this->post('/admin/inventory/cars', [
            'name' => 'Toyota Land Cruiser', 'currency' => 'USD', 'status' => '0', 'featured' => '0',
            'price' => 180, 'car_city' => 'Arusha', 'car_country' => 'Tanzania', 'car_status' => 'Yes',
        ])->assertRedirect('/admin/inventory/cars/1');

        $this->assertDatabaseHas('tours', [
            'id' => 1, 'tour_owned_by' => 7, 'user_id' => 'legacy-admin-7',
            'module_type' => 'tours', 'refundable' => '0', 'rating' => 0,
        ]);
        $this->assertDatabaseHas('cars', [
            'id' => 1, 'user_id' => 7, 'car_city' => 'Arusha', 'currency' => 'USD',
        ]);
    }

    public function test_staff_can_assign_hotel_amenities_using_legacy_pivot_table(): void
    {
        DB::table('hotels')->insert([
            'id' => 11, 'name' => 'Amenity Lodge', 'status' => '1', 'img' => 'blank.jpg', 'hotel_type_id' => 1,
            'featured' => '0', 'user_id' => 'legacy-admin-7', 'refundable' => '0', 'currency' => 'USD',
            'cancellation' => '', 'booking_age_requirement' => 18,
        ]);
        DB::table('hotels_settings')->insert(['id' => 3, 'setting_type' => 'hotel_amenities', 'name' => 'Swimming pool']);
        $this->actingAs($this->staff())->put('/admin/inventory/hotels/11/amenities', ['amenities' => [3]])
            ->assertRedirect();
        $this->assertDatabaseHas('hotels_amenties_fk', ['hotel_id' => 11, 'amenity_id' => 3]);
    }

    public function test_staff_can_assign_existing_and_new_tour_inclusions_and_exclusions(): void
    {
        DB::table('tours')->insert([
            'id' => 12, 'name' => 'Tour', 'tour_owned_by' => 7, 'tour_max_adults' => 2, 'tour_max_child' => 0,
            'tour_max_infant' => 0, 'tour_adult_price' => 100, 'tour_child_price' => 0, 'tour_infant_price' => 0,
            'tour_status' => 'Yes', 'module' => 'tours', 'status' => '1', 'featured' => '0',
            'user_id' => 'legacy-admin-7', 'module_type' => 'tours', 'currency' => 'USD', 'refundable' => '0', 'rating' => 0,
        ]);
        DB::table('tours_exclusions')->insert(['exclusions_id' => 4, 'name' => 'Flights']);
        $this->actingAs($this->staff())->put('/admin/inventory/tours/12/lists', [
            'new_inclusion' => 'Park fees', 'exclusions' => [4],
        ])->assertRedirect();
        $this->assertDatabaseHas('tours_inclusions', ['name' => 'Park fees']);
        $this->assertDatabaseHas('tours_inclusions_rel', ['tour_id' => 12, 'inclusions_id' => 1]);
        $this->assertDatabaseHas('tours_exclusions_rel', ['tour_id' => 12, 'exclusions_id' => 4]);
    }

    public function test_staff_can_upload_gallery_images_and_save_car_translation(): void
    {
        DB::table('cars')->insert([
            'id' => 13, 'name' => 'Safari Vehicle', 'user_id' => 7, 'price' => 100, 'car_country' => 'Tanzania',
            'car_city' => 'Arusha', 'car_status' => 'Yes', 'module' => 'cars', 'status' => '1', 'featured' => '0',
            'currency' => 'USD', 'refundable' => '0',
        ]);
        $this->actingAs($this->staff())->post('/admin/inventory/cars/13/gallery', [
            'images' => [UploadedFile::fake()->image('vehicle.jpg')],
        ])->assertRedirect();
        $image = DB::table('car_images')->where('car_id', 13)->first();
        $this->assertNotNull($image);
        Storage::disk('public')->assertExists($image->img);

        $this->post('/admin/inventory/cars/13/translations', [
            'language_id' => 1, 'name' => 'Gari la Safari', 'desc' => 'Maelezo', 'policy' => 'Sera',
        ])->assertRedirect();
        $this->assertDatabaseHas('cars_translations', ['car_id' => 13, 'language_id' => 1, 'name' => 'Gari la Safari']);
    }

    public function test_staff_can_block_managed_hotel_room_dates(): void
    {
        DB::table('hotels')->insert([
            'id' => 14, 'name' => 'Calendar Lodge', 'status' => '1', 'img' => 'blank.jpg', 'hotel_type_id' => 1,
            'featured' => '0', 'user_id' => 'legacy-admin-7', 'refundable' => '0', 'currency' => 'USD',
            'cancellation' => '', 'booking_age_requirement' => 18,
        ]);
        DB::table('hotels_rooms')->insert([
            'id' => 15, 'hotel_id' => 14, 'room_type_id' => 1, 'room_quantity' => 2,
            'room_desc' => 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.',
            'status' => '1',
        ]);
        $this->actingAs($this->staff())->post('/admin/inventory/hotels/14/rooms/15/blocked-dates', [
            'from_date' => now()->addDays(3)->toDateString(), 'to_date' => now()->addDays(4)->toDateString(), 'reason' => 'Maintenance',
        ])->assertRedirect();
        $this->assertDatabaseCount('hotel_room_blocked_dates', 2);
    }

    private function staff(): LegacyUser
    {
        return LegacyUser::query()->findOrFail(7);
    }
}
