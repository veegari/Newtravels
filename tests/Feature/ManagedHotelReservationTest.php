<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Services\AvailabilityFeeds;
use App\Services\LegacyBookingCreationService;
use App\Services\ManagedHotelReservationService;
use App\Services\BookingQuoteService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class ManagedHotelReservationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 3);
            $table->string('rate');
            $table->string('status');
        });
        DB::table('currencies')->insert(['id' => 1, 'name' => 'USD', 'rate' => '1', 'status' => '1']);

        Schema::create('modules', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('type');
            $table->string('status');
        });
        DB::table('modules')->insert(['id' => 9, 'name' => 'hotels', 'type' => 'hotels', 'status' => '1']);

        Schema::create('locations', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('city');
            $table->string('country')->nullable();
        });
        DB::table('locations')->insert(['id' => 1, 'city' => 'Arusha', 'country' => 'Tanzania']);

        Schema::create('markups', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->string('module_id');
            $table->string('user_id')->nullable();
            $table->string('status');
            $table->string('b2c_markup')->nullable();
            $table->string('user_markup')->nullable();
            $table->string('location')->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
        });
        DB::table('markups')->insert([
            'type' => 'hotels', 'module_id' => '9', 'user_id' => null, 'status' => '1',
            'b2c_markup' => '10', 'user_markup' => null, 'location' => '1',
            'from_date' => '2027-01-01', 'to_date' => '2027-12-31',
        ]);

        Schema::create('hotels', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('status');
            $table->string('location');
            $table->string('address')->nullable();
            $table->string('stars')->nullable();
            $table->string('hotel_phone')->nullable();
            $table->string('hotel_email')->nullable();
            $table->string('hotel_website')->nullable();
            $table->string('location_cords')->nullable();
            $table->string('img')->nullable();
        });
        DB::table('hotels')->insert([
            'id' => 5, 'name' => 'Managed Test Lodge', 'status' => '1', 'location' => 'Arusha',
            'address' => 'Arusha, Tanzania', 'stars' => '4', 'hotel_phone' => '+255700000000',
            'hotel_email' => 'stay@example.test', 'hotel_website' => 'https://example.test',
            'location_cords' => '-3.3,36.7', 'img' => 'lodge.jpg',
        ]);

        Schema::create('hotels_settings', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('setting_type');
            $table->string('name');
        });
        DB::table('hotels_settings')->insert(['id' => 4, 'setting_type' => 'rooms_type', 'name' => 'Double']);

        Schema::create('hotels_rooms', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('hotel_id');
            $table->integer('room_type_id');
            $table->integer('room_quantity');
            $table->text('room_desc');
            $table->string('status');
        });
        DB::table('hotels_rooms')->insert([
            'id' => 12, 'hotel_id' => 5, 'room_type_id' => 4, 'room_quantity' => 1,
            'room_desc' => 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.',
            'status' => '1',
        ]);

        Schema::create('hotel_rate_contracts', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('contract_name');
            $table->integer('contract_year');
            $table->string('status');
        });
        DB::table('hotel_rate_contracts')->insert([
            'id' => 2, 'contract_name' => '2027 Tanzania Wild Camps Rack Rates',
            'contract_year' => 2027, 'status' => 'active',
        ]);

        Schema::create('hotel_contract_rates', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('contract_id');
            $table->integer('hotel_id');
            $table->string('period_label');
            $table->string('rate_label');
            $table->decimal('rate_amount', 12, 2);
        });
        DB::table('hotel_contract_rates')->insert([
            ['contract_id' => 2, 'hotel_id' => 5, 'period_label' => '01 Jan - 31 Dec', 'rate_label' => 'Single room', 'rate_amount' => 100],
            ['contract_id' => 2, 'hotel_id' => 5, 'period_label' => '01 Jan - 31 Dec', 'rate_label' => 'Double sharing', 'rate_amount' => 80],
            ['contract_id' => 2, 'hotel_id' => 5, 'period_label' => '01 Jan - 31 Dec', 'rate_label' => 'Third person sharing', 'rate_amount' => 30],
        ]);

        Schema::create('countries', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('phonecode');
        });
        DB::table('countries')->insert(['id' => 1, 'phonecode' => '255']);

        Schema::create('booking_quote_claims', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('created_at')->useCurrent();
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

        Schema::create('hotels_bookings', function (Blueprint $table): void {
            $table->increments('booking_id');
            foreach (['booking_ref_no','module_type','booking_date','booking_status','payment_status','user_id','price_original','price_markup','currency_original','currency_markup','supplier','hotel_id','hotel_name','hotel_phone','hotel_email','hotel_website','hotel_address','stars','location','location_cords','hotel_img','checkin','checkout','booking_nights','adults','childs','child_ages','first_name','last_name','email','address','phone_country_code','phone','phone_e164','country','nationality','vat','tax','gst'] as $column) {
                $table->text($column)->nullable();
            }
            $table->longText('user_data')->nullable();
            $table->longText('guest')->nullable();
            $table->longText('booking_data')->nullable();
            $table->longText('room_data')->nullable();
        });
    }

    public function test_managed_hotel_quote_creates_reservation_within_room_lock_transaction(): void
    {
        $customer = $this->customer();
        $managed = app(ManagedHotelReservationService::class);
        $issued = $managed->quote($customer, $this->request(), app(BookingQuoteService::class));

        $booking = app(LegacyBookingCreationService::class)->create(
            'hotels',
            $issued['quote_token'],
            $customer,
            $this->contact(),
            [
                ['first_name' => 'Asha', 'last_name' => 'Mushi'],
                ['first_name' => 'Juma', 'last_name' => 'Mushi'],
            ],
        );

        $this->assertSame('pending', $booking->booking_status);
        $this->assertSame('unpaid', $booking->payment_status);
        $this->assertSame('hotels', $booking->supplier);
        $this->assertSame('320.00', $booking->price_original);
        $this->assertSame('352.00', $booking->price_markup);
        $this->assertSame('hotel_twc_managed_inventory', json_decode($booking->booking_data, true)['source']);
        $this->assertDatabaseHas('hotels_bookings', ['booking_id' => $booking->booking_id, 'hotel_id' => '5']);
    }

    public function test_managed_hotel_inventory_rejects_second_overlapping_reservation(): void
    {
        $customer = $this->customer();
        $managed = app(ManagedHotelReservationService::class);
        $quotes = app(BookingQuoteService::class);
        $first = $managed->quote($customer, $this->request(), $quotes);
        $second = $managed->quote($customer, $this->request(), $quotes);

        app(LegacyBookingCreationService::class)->create('hotels', $first['quote_token'], $customer, $this->contact(), [
            ['first_name' => 'Asha', 'last_name' => 'Mushi'],
            ['first_name' => 'Juma', 'last_name' => 'Mushi'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(LegacyBookingCreationService::class)->create('hotels', $second['quote_token'], $customer, $this->contact(), [
            ['first_name' => 'Asha', 'last_name' => 'Mushi'],
            ['first_name' => 'Juma', 'last_name' => 'Mushi'],
        ]);
    }

    public function test_managed_hotel_quote_rejects_room_nights_blocked_by_admin(): void
    {
        DB::table('hotel_room_blocked_dates')->insert([
            'hotel_id' => 5, 'room_id' => 12, 'blocked_date' => '2027-02-11', 'reason' => 'Maintenance',
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(ManagedHotelReservationService::class)->quote(
            $this->customer(),
            $this->request(),
            app(BookingQuoteService::class),
        );
    }

    public function test_managed_hotel_quote_rejects_nights_taken_in_the_hotels_ical_calendar_and_accepts_the_others(): void
    {
        (require base_path('database/migrations/2027_01_02_000001_create_availability_feeds_table.php'))->up();
        AvailabilityFeeds::forget();
        DB::table('availability_feeds')->insert([
            'hotel_id' => 5, 'room_category_id' => 0, 'url' => Crypt::encryptString('https://calendar.example.test/hotel.ics'), 'enabled' => true,
            'ranges' => json_encode([['2027-02-11', '2027-02-13']]), 'events_count' => 1,
            'last_checked_at' => now(), 'last_success_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            app(ManagedHotelReservationService::class)->quote($this->customer(), $this->request(), app(BookingQuoteService::class));
            $this->fail('The nights are taken in the hotel calendar, so the quote should have been refused.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        // The same stay when the calendar only has other dates: the quote is issued as before.
        DB::table('availability_feeds')->update(['ranges' => json_encode([['2027-03-01', '2027-03-04']])]);
        $issued = app(ManagedHotelReservationService::class)->quote($this->customer(), $this->request(), app(BookingQuoteService::class));
        $this->assertNotEmpty($issued['quote_token']);
    }

    private function customer(): LegacyUser
    {
        return (new LegacyUser())->forceFill([
            'user_id' => 'managed-hotel-customer', 'user_type' => 'Customer', 'status' => '1',
            'first_name' => 'Asha', 'last_name' => 'Mushi', 'email' => 'asha@example.test', 'phone' => '700000000',
        ]);
    }

    private function request(): array
    {
        return [
            'hotel_id' => 5, 'room_id' => 12, 'checkin' => '2027-02-10', 'checkout' => '2027-02-12',
            'rooms' => 1, 'adults' => 2, 'currency' => 'USD', 'nationality' => 'TZ',
        ];
    }

    private function contact(): array
    {
        return [
            'first_name' => 'Asha', 'last_name' => 'Mushi', 'email' => 'asha@example.test',
            'address' => 'Arusha', 'phone_country_code' => 1, 'phone' => '700000000', 'country' => 'TZ',
        ];
    }
}
