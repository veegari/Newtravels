<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Models\LegacyUserRole;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ManagedInventoryAdministrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users_roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->text('permissions')->nullable();
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('status');
        });
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'USD', 'status' => '1'],
            ['id' => 2, 'name' => 'EUR', 'status' => '1'],
        ]);
        Schema::create('locations', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('city');
        });
        DB::table('locations')->insert(['id' => 1, 'city' => 'Arusha']);
                Schema::create('hotels', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('status');
            $table->string('featured')->default('0');
            $table->string('location')->nullable();
            $table->string('address')->nullable();
            $table->string('hotel_phone')->nullable();
            $table->string('hotel_email')->nullable();
            $table->string('hotel_website')->nullable();
            $table->string('stars')->nullable();
            $table->string('currency');
            $table->string('checkin')->nullable();
            $table->string('checkout')->nullable();
            $table->text('desc')->nullable();
            $table->text('policy')->nullable();
            $table->string('img')->nullable();
            $table->text('cancellation')->nullable();
            $table->integer('booking_age_requirement')->default(18);
        });
        DB::table('hotels')->insert([
            'id' => 5, 'name' => 'Old Lodge', 'status' => '1', 'featured' => '0',
            'location' => 'Arusha', 'address' => 'Old address', 'currency' => 'USD',
            'desc' => '<p>Keep this existing description</p>', 'img' => 'legacy.jpg',
            'cancellation' => 'Legacy cancellation policy',
        ]);

        Schema::create('hotels_settings', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('setting_type');
            $table->string('name');
        });
        DB::table('hotels_settings')->insert([
            ['id' => 3, 'setting_type' => 'rooms_type', 'name' => 'Double'],
            ['id' => 4, 'setting_type' => 'rooms_type', 'name' => 'Triple'],
            ['id' => 5, 'setting_type' => 'room_amenities', 'name' => 'Air conditioning'],
        ]);
        Schema::create('hotels_rooms', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('hotel_id');
            $table->integer('room_type_id');
            $table->integer('room_quantity');
            $table->text('room_desc')->nullable();
            $table->string('status');
            $table->integer('room_min_stay')->default(1);
            $table->integer('room_order')->default(0);
            $table->integer('extra_bed')->default(0);
            $table->integer('extra_bed_charges')->default(0);
            $table->integer('room_added_on')->default(0);
            $table->decimal('room_adult_price',10,2)->default(0);
            $table->decimal('room_child_price',10,2)->default(0);
            $table->integer('price_type')->default(0);
        });
        DB::table('hotels_rooms')->insert([
            'id' => 1, 'hotel_id' => 5, 'room_type_id' => 3, 'room_quantity' => 2,
            'room_desc' => 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.',
            'status' => '1',
        ]);
        DB::table('hotels_rooms')->insert([
            'id' => 2, 'hotel_id' => 5, 'room_type_id' => 3, 'room_quantity' => 9,
            'room_desc' => 'Legacy PHPTravel room record', 'status' => '1',
        ]);

        Schema::create('rooms_amenties_fk', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('room_id');
            $table->integer('amenity_id');
        });
        Schema::create('hotel_rate_contracts', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('contract_name');
            $table->string('supplier_name');
            $table->integer('contract_year');
            $table->string('currency');
            $table->string('meal_plan')->nullable();
            $table->string('taxes_included');
            $table->string('status');
            $table->text('availability_terms')->nullable();
            $table->text('excluded_fees')->nullable();
            $table->text('child_policy')->nullable();
            $table->text('payment_terms')->nullable();
            $table->text('room_allocation_terms')->nullable();
            $table->text('cancellation_policy')->nullable();
            $table->text('other_terms')->nullable();
            $table->string('supplier_email')->nullable();
            $table->string('supplier_phone')->nullable();
            $table->string('supplier_website')->nullable();
            $table->string('checkin_time')->nullable();
            $table->string('checkout_time')->nullable();
            $table->string('source_document')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        DB::table('hotel_rate_contracts')->insert([
            'id' => 8, 'contract_name' => '2027 Managed Rack Rates', 'supplier_name' => 'Test Supplier',
            'contract_year' => 2027, 'currency' => 'USD', 'taxes_included' => '0', 'status' => 'active',
        ]);
        Schema::create('hotel_contract_rates', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('contract_id');
            $table->integer('hotel_id');
            $table->string('season_name');
            $table->string('period_label');
            $table->string('rate_label');
            $table->decimal('rate_amount',12,2);
            $table->string('currency');
            $table->string('rate_unit');
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('tours_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        DB::table('tours_types')->insert(['id' => 2, 'name' => 'Private']);
        Schema::create('tours', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->text('desc')->nullable();
            $table->text('policy')->nullable();
            $table->text('location')->nullable();
            $table->integer('tour_type')->nullable();
            $table->string('currency')->nullable();
            $table->integer('tour_days')->nullable();
            $table->integer('tour_nights')->nullable();
            $table->integer('tour_hours')->nullable();
            $table->integer('tour_max_adults')->default(1);
            $table->integer('tour_max_child')->default(0);
            $table->integer('tour_max_infant')->default(0);
            $table->decimal('tour_adult_price',10,2)->default(0);
            $table->decimal('tour_child_price',10,2)->default(0);
            $table->decimal('tour_infant_price',10,2)->default(0);
            $table->string('status');
            $table->string('tour_status');
            $table->string('featured');
        });
        DB::table('tours')->insert([
            'id' => 11, 'name' => 'Serengeti Safari', 'location' => 'Tanzania', 'tour_type' => 2,
            'currency' => 'USD', 'tour_days' => 3, 'tour_nights' => 2, 'tour_hours' => 0,
            'tour_max_adults' => 6, 'tour_max_child' => 2, 'tour_max_infant' => 1,
            'tour_adult_price' => 500, 'tour_child_price' => 250, 'tour_infant_price' => 0,
            'status' => '1', 'tour_status' => 'Yes', 'featured' => '0',
        ]);

        Schema::create('tours_itinerary', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('tour_id');
            $table->text('itinerary');
        });
        DB::table('tours_itinerary')->insert(['id' => 1, 'tour_id' => 11, 'itinerary' => 'Day one']);
        
        Schema::create('cars', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->text('desc')->nullable();
            $table->text('policy')->nullable();
            $table->string('airport_code')->nullable();
            $table->integer('car_passengers')->nullable();
            $table->integer('car_doors')->nullable();
            $table->string('car_transmission')->nullable();
            $table->string('car_baggage')->nullable();
            $table->integer('price');
            $table->string('currency');
            $table->string('car_address')->nullable();
            $table->string('car_city')->nullable();
            $table->string('car_country')->nullable();
            $table->string('status');
            $table->string('car_status');
            $table->string('featured');
        });
        DB::table('cars')->insert([
            'id' => 6, 'name' => 'Toyota RAV4', 'airport_code' => 'JRO', 'car_passengers' => 5,
            'car_doors' => 5, 'car_transmission' => 'Auto', 'car_baggage' => 'x3',
            'price' => 80, 'currency' => 'USD', 'car_city' => 'Arusha', 'car_country' => 'Tanzania',
            'status' => '1', 'car_status' => 'Yes', 'featured' => '0',
        ]);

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
        Schema::create('car_images', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->integer('car_id');
            $table->string('img');
            $table->timestamp('image_created_at')->useCurrent();
            $table->integer('sort_order')->default(0);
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
        DB::table('languages')->insert(['id' => 1, 'status' => '1', 'default' => '0', 'name' => 'Swahili', 'type' => 'LTR', 'country_id' => 'TZ', 'language_code' => 'sw']);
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
        Schema::create('cars_translations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->integer('car_id');
            $table->integer('language_id');
            $table->string('name')->nullable();
            $table->text('desc')->nullable();
            $table->text('policy')->nullable();
            $table->unique(['car_id', 'language_id']);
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
    }

    public function test_hotel_edit_preserves_legacy_fields_and_only_manages_marked_room_inventory(): void
    {
        $this->grant('hotels.page_access', 'hotels.edit', 'hotels.add');
        $this->actingAs($this->staff());

        $this->get('/admin/inventory/hotels/5')->assertOk()->assertSee('Managed room inventory');
        $this->put('/admin/inventory/hotels/5', [
            'name' => 'Updated Lodge', 'location' => 'Arusha', 'address' => 'New address',
            'hotel_phone' => '', 'hotel_email' => '', 'hotel_website' => '',
            'stars' => '4', 'currency' => 'EUR', 'checkin' => '14:00', 'checkout' => '10:00',
            'status' => '1', 'featured' => '1',
        ])->assertRedirect('/admin/inventory/hotels/5');

        $this->assertDatabaseHas('hotels', [
            'id' => 5, 'name' => 'Updated Lodge', 'desc' => '<p>Keep this existing description</p>',
            'img' => 'legacy.jpg', 'cancellation' => 'Legacy cancellation policy', 'currency' => 'EUR',
        ]);

        $this->post('/admin/inventory/hotels/5/rooms', [
            'room_type_id' => 4, 'room_quantity' => 4, 'status' => '1', 'amenities' => [5],
        ])->assertRedirect();
        $this->assertDatabaseHas('hotels_rooms', [
            'hotel_id' => 5, 'room_type_id' => 4, 'room_quantity' => 4,
            'room_desc' => 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.',
        ]);
        $this->assertDatabaseHas('rooms_amenties_fk', ['room_id' => 3, 'amenity_id' => 5]);
        $this->assertDatabaseHas('hotels_rooms', ['id' => 2, 'room_quantity' => 9, 'room_desc' => 'Legacy PHPTravel room record']);
    }

    public function test_hotel_rack_rate_lines_can_only_be_added_to_active_contracts(): void
    {
        $this->grant('hotels.page_access', 'hotels.add', 'hotels.edit');
        $this->actingAs($this->staff());

        $this->post('/admin/inventory/hotels/5/rates', [
            'contract_id' => 8, 'season_name' => 'High season', 'period_label' => '01 Jan - 31 Dec',
            'rate_label' => 'Double sharing', 'rate_amount' => '95.00',
            'currency' => 'USD', 'rate_unit' => 'Per person per night', 'notes' => 'Test rate',
        ])->assertRedirect();

        $rateId = DB::table('hotel_contract_rates')->where('hotel_id', 5)->value('id');
        $this->assertDatabaseHas('hotel_contract_rates', [
            'contract_id' => 8, 'hotel_id' => 5, 'rate_label' => 'Double sharing', 'rate_amount' => '95.00',
        ]);

        $this->put('/admin/inventory/hotels/5/rates/'.$rateId, [
            'season_name' => 'Low season', 'period_label' => '01 Jan - 31 Dec',
            'rate_label' => 'Double sharing', 'rate_amount' => '90.00',
            'currency' => 'USD', 'rate_unit' => 'Per person per night', 'notes' => 'Revised rate',
        ])->assertRedirect();
        $this->put('/admin/inventory/hotel-contracts/8', ['status' => 'expired'])->assertRedirect();
        $this->assertDatabaseHas('hotel_contract_rates', ['id' => $rateId, 'rate_amount' => '90.00', 'season_name' => 'Low season']);
        $this->assertDatabaseHas('hotel_rate_contracts', ['id' => 8, 'status' => 'expired']);
    }

    public function test_hotel_rate_contract_can_be_created_without_touching_existing_contracts(): void
    {
        $this->grant('hotels.page_access', 'hotels.add');
        $this->actingAs($this->staff());

        $this->post('/admin/inventory/hotel-contracts', [
            'contract_name' => '2028 New Supplier Rates', 'supplier_name' => 'New Supplier',
            'contract_year' => 2028, 'currency' => 'USD', 'meal_plan' => 'Bed and breakfast',
            'taxes_included' => '0', 'status' => 'draft',
        ])->assertRedirect();

        $this->assertDatabaseHas('hotel_rate_contracts', [
            'contract_name' => '2028 New Supplier Rates', 'supplier_name' => 'New Supplier',
            'contract_year' => 2028, 'status' => 'draft',
        ]);
        $this->assertDatabaseHas('hotel_rate_contracts', ['id' => 8, 'contract_name' => '2027 Managed Rack Rates']);
    }

    public function test_tour_and_car_catalogue_fields_are_updated_in_place(): void
    {
        $this->grant('tours.page_access', 'tours.edit', 'cars.page_access', 'cars.edit');
        $this->actingAs($this->staff());

        $this->put('/admin/inventory/tours/11', [
            'name' => 'Serengeti Safari Extended', 'location' => 'Northern Tanzania', 'tour_type' => 2,
            'currency' => 'USD', 'tour_days' => 4, 'tour_nights' => 3, 'tour_hours' => 0,
            'tour_max_adults' => 6, 'tour_max_child' => 2, 'tour_max_infant' => 1,
            'tour_adult_price' => 550, 'tour_child_price' => 275, 'tour_infant_price' => 0,
            'status' => '1', 'tour_status' => 'Yes', 'featured' => '1',
        ])->assertRedirect('/admin/inventory/tours/11');

        $this->put('/admin/inventory/cars/6', [
            'name' => 'Toyota RAV4 4WD', 'airport_code' => 'JRO', 'car_passengers' => 5,
            'car_doors' => 5, 'car_transmission' => 'Auto', 'car_baggage' => 'x3',
            'price' => 85, 'currency' => 'USD', 'car_address' => '', 'car_city' => 'Arusha',
            'car_country' => 'Tanzania', 'status' => '1', 'car_status' => 'Yes', 'featured' => '0',
        ])->assertRedirect('/admin/inventory/cars/6');

        $this->assertDatabaseHas('tours', ['id' => 11, 'name' => 'Serengeti Safari Extended', 'tour_adult_price' => 550]);
        $this->assertDatabaseHas('cars', ['id' => 6, 'name' => 'Toyota RAV4 4WD', 'price' => 85]);
    }

    public function test_tour_itinerary_entries_can_be_appended_without_replacing_existing_entries(): void
    {
        $this->grant('tours.edit');
        $this->actingAs($this->staff());

        $this->post('/admin/inventory/tours/11/itinerary', ['itinerary' => 'Day two: visit the crater'])
            ->assertRedirect();

        $this->assertDatabaseHas('tours_itinerary', ['id' => 1, 'tour_id' => 11, 'itinerary' => 'Day one']);
        $this->assertDatabaseHas('tours_itinerary', ['tour_id' => 11, 'itinerary' => 'Day two: visit the crater']);
    }

    public function test_customer_and_staff_without_module_permission_are_denied(): void
    {
        $this->actingAs($this->user('Customer'));
        $this->get('/admin/inventory/hotels')->assertForbidden();

        $this->actingAs($this->user('Support'));
        $this->get('/admin/inventory/hotels')->assertForbidden();
    }

    private function grant(string ...$keys): void
    {
        $permissions = [];
        foreach ($keys as $key) {
            [$module, $permission] = explode('.', $key, 2);
            $permissions[$module][$permission] = '';
        }
        LegacyUserRole::query()->forceCreate([
            'type_name' => 'Admin',
            'permissions' => json_encode($permissions),
        ]);
    }

    private function staff(): LegacyUser
    {
        return $this->user('Admin');
    }

    private function user(string $type): LegacyUser
    {
        return (new LegacyUser())->forceFill([
            'user_id' => 'staff-1', 'user_type' => $type, 'status' => '1',
            'email' => 'admin@example.test', 'first_name' => 'Admin', 'last_name' => 'User',
        ]);
    }
}
