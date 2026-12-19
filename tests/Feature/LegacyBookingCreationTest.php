<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Services\BookingQuoteService;
use App\Services\LegacyBookingCreationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class LegacyBookingCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('user_id')->unique();
            $table->string('first_name')->default('');
            $table->string('last_name')->default('');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('status')->default('1');
            $table->string('user_type')->nullable();
            $table->string('currency_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('countries', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('phonecode');
        });
        DB::table('countries')->insert(['id' => 1, 'phonecode' => '255']);

        Schema::create('currencies', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 3);
            $table->string('rate');
            $table->string('status');
            $table->string('default');
        });
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'USD', 'rate' => '1', 'status' => '1', 'default' => '1'],
            ['id' => 2, 'name' => 'EUR', 'rate' => '0.9', 'status' => '1', 'default' => '0'],
        ]);
        Schema::create('modules', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('type');
            $table->string('status');
        });
        DB::table('modules')->insert([
            ['id' => 3, 'name' => 'tours', 'type' => 'tours', 'status' => '1'],
            ['id' => 4, 'name' => 'cars', 'type' => 'cars', 'status' => '1'],
        ]);
        Schema::create('locations', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('city');
        });
        DB::table('locations')->insert(['id' => 1, 'city' => 'Arusha']);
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
        Schema::create('tours_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        DB::table('tours_types')->insert(['id' => 1, 'name' => 'Private']);
        Schema::create('tours', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('status');
            $table->integer('tour_type')->nullable();
            $table->string('location')->nullable();
            $table->string('img')->nullable();
            $table->string('stars')->nullable();
            $table->string('rating')->nullable();
            $table->string('tour_latitude')->nullable();
            $table->string('tour_longitude')->nullable();
            $table->string('policy')->nullable();
            $table->decimal('tour_adult_price', 12, 2);
            $table->decimal('tour_child_price', 12, 2);
            $table->decimal('tour_infant_price', 12, 2);
            $table->integer('tour_max_adults');
            $table->integer('tour_max_child');
            $table->integer('tour_max_infant');
            $table->integer('adult_status');
            $table->integer('child_status');
            $table->integer('infant_status');
        });
        DB::table('tours')->insert([
            'id' => 7, 'name' => 'Test Tour', 'status' => '1', 'tour_type' => 1,
            'location' => 'Arusha', 'img' => 'tour.jpg', 'stars' => '5',
            'tour_latitude' => '-3.3', 'tour_longitude' => '36.7', 'policy' => 'Terms',
            'tour_adult_price' => 100, 'tour_child_price' => 50, 'tour_infant_price' => 0,
            'tour_max_adults' => 8, 'tour_max_child' => 8, 'tour_max_infant' => 4,
            'adult_status' => 1, 'child_status' => 1, 'infant_status' => 1,
        ]);
        Schema::create('cars', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('status');
            $table->string('airport_code');
            $table->string('currency');
            $table->string('car_city');
            $table->string('img')->nullable();
            $table->string('stars')->nullable();
            $table->integer('car_passengers')->nullable();
            $table->decimal('price', 12, 2);
            $table->string('rating')->nullable();
        });
        DB::table('cars')->insert([
            'id' => 8, 'name' => 'Test Car', 'status' => '1', 'airport_code' => 'ARK',
            'currency' => 'USD', 'car_city' => 'Arusha', 'img' => 'car.jpg',
            'stars' => '4', 'car_passengers' => 4, 'price' => 80, 'rating' => '4',
        ]);


        foreach (['flights_bookings', 'hotels_bookings', 'tours_bookings', 'cars_bookings'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->increments('booking_id');
                $table->string('booking_ref_no')->nullable();
                $table->string('module_type')->nullable();
                $table->string('booking_date')->nullable();
                $table->string('booking_status')->nullable();
                $table->string('payment_status')->nullable();
                $table->string('user_id')->nullable();
                $table->text('user_data')->nullable();
                $table->text('guest')->nullable();
                $table->string('price_original')->nullable();
                $table->string('price_markup')->nullable();
                $table->string('actual_price')->nullable();
                $table->string('currency_original')->nullable();
                $table->string('currency_markup')->nullable();
                $table->string('supplier')->nullable();
                $table->text('booking_data')->nullable();
                $table->text('routes')->nullable();
                $table->string('flight_type')->nullable();
                $table->string('checkin')->nullable();
                $table->string('checkout')->nullable();
                $table->string('hotel_id')->nullable();
                $table->string('hotel_name')->nullable();
                $table->string('hotel_phone')->nullable();
                $table->string('hotel_email')->nullable();
                $table->string('hotel_website')->nullable();
                $table->string('hotel_address')->nullable();
                $table->text('room_data')->nullable();
                $table->string('vat')->nullable();
                $table->text('tax')->nullable();
                $table->string('gst')->nullable();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->nullable();
                $table->string('address')->nullable();
                $table->string('phone_country_code')->nullable();
                $table->string('phone')->nullable();
                $table->string('phone_e164')->nullable();
                $table->string('country')->nullable();
                $table->string('stars')->nullable();
                $table->string('hotel_img')->nullable();
                $table->string('location')->nullable();
                $table->string('location_cords')->nullable();
                $table->string('nationality')->nullable();
                $table->string('tours_id')->nullable();
                $table->string('tours_name')->nullable();
                $table->string('tour_type')->nullable();
                $table->string('tour_img')->nullable();
                $table->string('tour_location')->nullable();
                $table->string('tour_latitude')->nullable();
                $table->string('tour_longitude')->nullable();
                $table->string('tour_stars')->nullable();
                $table->string('car_id')->nullable();
                $table->string('cars_name')->nullable();
                $table->string('car_img')->nullable();
                $table->string('car_location')->nullable();
                $table->string('car_stars')->nullable();
                $table->string('redirect')->nullable();
                $table->string('booking_nights')->nullable();
                $table->string('adults')->nullable();
                $table->string('childs')->nullable();
                $table->string('infants')->nullable();
                $table->string('child_ages')->nullable();
                $table->string('agent_fee')->nullable();
                $table->text('booking_additional_notes')->nullable();
                $table->string('pnr')->nullable();
            });
        }

        Schema::create('booking_quote_claims', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function test_quote_claim_is_persisted_and_cannot_be_replayed(): void
    {
        $quotes = app(BookingQuoteService::class);
        $token = $quotes->issue('flights', 'customer-1', [
            'record' => ['price_markup' => '100.00'],
        ]);

        $quotes->claim($token, 'flights', 'customer-1');

        $this->expectException(InvalidArgumentException::class);
        $quotes->claim($token, 'flights', 'customer-1');
    }

    public function test_signed_quotes_create_pending_unpaid_bookings_in_each_legacy_module_table(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'id' => 42,
            'user_id' => 'customer-42',
            'user_type' => 'Customer',
            'status' => '1',
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'email' => 'asha@example.test',
            'phone' => '700000000',
        ]);

        $records = [
            'flights' => [
                'price_original' => '400.00', 'price_markup' => '450.00',
                'currency_original' => 'USD', 'currency_markup' => 'USD',
                'supplier' => 'Duffel', 'booking_data' => ['offer_id' => 'offer-1'],
                'routes' => ['segments' => []],
            ],
            'hotels' => [
                'price_original' => '200.00', 'price_markup' => '230.00',
                'currency_original' => 'USD', 'currency_markup' => 'USD',
                'supplier' => 'hotels', 'hotel_id' => 5, 'hotel_name' => 'Test Hotel',
                'hotel_phone' => '123', 'hotel_email' => 'hotel@example.test',
                'hotel_website' => 'https://example.test', 'hotel_address' => 'Test address',
                'room_data' => [['room_id' => 3]], 'checkin' => '2027-01-10', 'checkout' => '2027-01-12',
                'stars' => '4', 'hotel_img' => 'hotel.jpg', 'location' => 'Arusha',
                'location_cords' => '-3.3,36.7', 'child_ages' => '',
            ],
            'tours' => [
                'tours_id' => 7, 'price_markup' => 150, 'actual_price' => 130,
                'currency_original' => 'USD', 'currency_markup' => 'USD',
                'supplier' => 'tours', 'tours_name' => 'Test Tour', 'tour_type' => 'private',
                'tour_img' => 'tour.jpg', 'tour_location' => 'Arusha',
                'tour_latitude' => '-3.3', 'tour_longitude' => '36.7', 'tour_stars' => '5',
            ],
            'cars' => [
                'car_id' => 8, 'price_markup' => 90, 'actual_price' => 80,
                'currency_original' => 'USD', 'currency_markup' => 'USD',
                'supplier' => 'cars', 'cars_name' => 'Test Car', 'car_img' => 'car.jpg',
                'car_location' => 'Arusha', 'car_stars' => '4',
            ],
        ];

        $creator = app(LegacyBookingCreationService::class);
        foreach ($records as $module => $record) {
            if ($module === 'tours') {
                $quote = app(\App\Services\LegacyManualQuoteService::class)->quoteTour($customer, [
                    'tour_id' => 7, 'date' => '2027-01-10', 'adults' => 1, 'childs' => 0,
                    'infants' => 0, 'currency' => 'USD',
                ])['quote_token'];
            } elseif ($module === 'cars') {
                $quote = app(\App\Services\LegacyManualQuoteService::class)->quoteCar($customer, [
                    'car_id' => 8, 'from_airport' => 'ARK', 'date' => '2027-01-10', 'return_date' => '2027-01-12',
                    'adults' => 1, 'childs' => 0, 'currency' => 'USD',
                ])['quote_token'];
            } else {
                $quote = app(BookingQuoteService::class)->issue($module, 'customer-42', ['record' => $record]);
            }
            $booking = $creator->create($module, $quote, $customer, [
                'first_name' => 'Asha', 'last_name' => 'Mushi', 'email' => 'asha@example.test',
                'address' => 'Arusha', 'phone_country_code' => 1, 'phone' => '700000000', 'country' => 'TZ',
            ], [['first_name' => 'Asha', 'last_name' => 'Mushi']]);

            $expectedOwnerId = in_array($module, ['tours', 'cars'], true) ? '42' : 'customer-42';
            $this->assertSame($expectedOwnerId, (string) $booking->user_id);
            $this->assertSame('pending', $booking->booking_status);
            $this->assertSame('unpaid', $booking->payment_status);
            $this->assertSame($module, $booking->module_type);
            if ($module !== 'flights') {
                $this->assertSame('+255700000000', $booking->phone_e164);
            }
            $this->assertSame(17, strlen($booking->booking_ref_no));
            $this->assertDatabaseHas($booking->getTable(), [
                'booking_ref_no' => $booking->booking_ref_no,
                'user_id' => $expectedOwnerId,
                'payment_status' => 'unpaid',
            ]);
        }
    }



    public function test_car_booking_requires_all_quoted_travellers_and_saves_requested_pickup_details(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'car-party-customer', 'user_type' => 'Customer', 'status' => '1',
            'first_name' => 'Asha', 'last_name' => 'Mushi', 'email' => 'asha@example.test',
        ]);
        $quotes = app(\App\Services\LegacyManualQuoteService::class);
        $creator = app(LegacyBookingCreationService::class);
        $contact = [
            'first_name' => 'Asha', 'last_name' => 'Mushi', 'email' => 'asha@example.test',
            'address' => 'Arusha', 'phone_country_code' => 1, 'phone' => '700000000', 'country' => 'TZ',
        ];
        $token = $quotes->quoteCar($customer, [
            'car_id' => 8, 'from_airport' => 'ARK', 'date' => '2027-01-10', 'return_date' => '2027-01-12',
            'adults' => 2, 'childs' => 0, 'currency' => 'USD',
        ])['quote_token'];

        try {
            $creator->create('cars', $token, $customer, $contact, [
                ['first_name' => 'Asha', 'last_name' => 'Mushi'],
            ]);
            $this->fail('A booking must include every traveller in the quote.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('full name of every traveller', $exception->getMessage());
        }

        $token = $quotes->quoteCar($customer, [
            'car_id' => 8, 'from_airport' => 'ARK', 'date' => '2027-01-10', 'return_date' => '2027-01-12',
            'adults' => 2, 'childs' => 0, 'currency' => 'USD',
        ])['quote_token'];
        $booking = $creator->create('cars', $token, $customer, $contact, [
            ['first_name' => 'Asha', 'last_name' => 'Mushi'],
            ['first_name' => 'Juma', 'last_name' => 'Mushi'],
        ], [
            'pickup_location' => 'Kilimanjaro International Airport',
            'pickup_time' => '10:30',
            'return_location' => 'Arusha town',
            'return_time' => '15:00',
        ]);

        $data = json_decode($booking->booking_data, true);
        $this->assertSame('Kilimanjaro International Airport', $data['rental_preferences']['pickup_location']);
        $this->assertSame('10:30', $data['rental_preferences']['pickup_time']);
        $this->assertSame('Arusha town', $data['rental_preferences']['return_location']);
        $this->assertSame('15:00', $data['rental_preferences']['return_time']);
    }

    public function test_tour_and_car_quotes_use_current_catalog_prices_currency_rates_and_markup(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'quote-customer', 'user_type' => 'Customer', 'status' => '1',
        ]);

        DB::table('markups')->insert([
            [
                'type' => 'tours', 'module_id' => '3', 'user_id' => null, 'status' => '1',
                'b2c_markup' => '10', 'user_markup' => null, 'location' => '1',
                'from_date' => '2027-01-01', 'to_date' => '2027-12-31',
            ],
            [
                'type' => 'cars', 'module_id' => '4', 'user_id' => null, 'status' => '1',
                'b2c_markup' => '15', 'user_markup' => null, 'location' => 'Arusha',
                'from_date' => '2027-01-01', 'to_date' => '2027-12-31',
            ],
        ]);

        $quotes = app(\App\Services\LegacyManualQuoteService::class);
        $tour = $quotes->quoteTour($customer, [
            'tour_id' => 7, 'date' => '2027-01-10', 'adults' => 2, 'childs' => 1,
            'infants' => 0, 'currency' => 'EUR',
        ]);
        $this->assertSame(225.0, $tour['quote']['actual_price']);
        $this->assertSame(247.5, $tour['quote']['price_markup']);

        $car = $quotes->quoteCar($customer, [
            'car_id' => 8, 'from_airport' => 'ARK', 'date' => '2027-01-10', 'return_date' => '2027-01-12',
            'adults' => 1, 'childs' => 1, 'currency' => 'EUR',
        ]);
        $this->assertSame(72.0, $car['quote']['actual_price']);
        $this->assertSame(82.8, $car['quote']['price_markup']);
        $this->assertSame(2, $car['quote']['rental_days']);
        $this->assertSame('2027-01-12', $car['quote']['return_date']);
    }

    public function test_tour_quote_is_rejected_when_catalog_price_changes_before_booking(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'quote-customer', 'user_type' => 'Customer', 'status' => '1',
        ]);
        $quotes = app(\App\Services\LegacyManualQuoteService::class);
        $issued = $quotes->quoteTour($customer, [
            'tour_id' => 7, 'date' => '2027-01-10', 'adults' => 1, 'childs' => 0,
            'infants' => 0, 'currency' => 'USD',
        ]);
        $payload = app(BookingQuoteService::class)->resolve($issued['quote_token'], 'tours', 'quote-customer');
        DB::table('tours')->where('id', 7)->update(['tour_adult_price' => 125]);

        $this->expectException(InvalidArgumentException::class);
        $quotes->revalidate('tours', $payload);
    }


    public function test_authenticated_customer_can_request_server_priced_tour_and_car_quotes(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'quote-customer', 'user_type' => 'Customer', 'status' => '1',
        ]);
        $this->actingAs($customer);

        $tour = $this->postJson(route('customer.quotes.tours'), [
            'tour_id' => 7, 'date' => '2027-01-10', 'adults' => 1,
            'childs' => 0, 'infants' => 0, 'currency' => 'USD',
            'price' => 1,
        ]);
        $tour->assertOk()
            ->assertJsonStructure(['quote', 'summary' => ['module', 'item_name', 'actual_price', 'price_markup', 'currency']])
            ->assertJsonPath('summary.actual_price', 100);

        $car = $this->postJson(route('customer.quotes.cars'), [
            'car_id' => 8, 'from_airport' => 'ARK', 'date' => '2027-01-10', 'return_date' => '2027-01-12',
            'adults' => 1, 'childs' => 0, 'currency' => 'USD',
            'price' => 1,
        ]);
        $car->assertOk()
            ->assertJsonPath('summary.actual_price', 80)
            ->assertJsonPath('summary.price_markup', 80);
    }

    public function test_guest_can_request_tour_or_car_quote_without_an_account(): void
    {
        $tour = $this->postJson(route('customer.quotes.tours'), [
            'tour_id' => 7, 'date' => '2027-01-10', 'adults' => 1, 'currency' => 'USD',
        ]);
        $tour->assertOk()->assertJsonPath('summary.module', 'tours');

        $car = $this->postJson(route('customer.quotes.cars'), [
            'car_id' => 8, 'from_airport' => 'ARK', 'date' => '2027-01-10', 'return_date' => '2027-01-12',
            'adults' => 1, 'currency' => 'USD',
        ]);
        $car->assertOk()->assertJsonPath('summary.module', 'cars');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_quote_cannot_be_replayed_for_another_customer_or_module(): void
    {
        $quotes = app(BookingQuoteService::class);
        $token = $quotes->issue('flights', 'customer-1', ['record' => ['price_markup' => '10']]);

        try {
            $quotes->resolve($token, 'flights', 'customer-2');
            $this->fail('A quote bound to another customer must be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        $quotes->resolve($token, 'cars', 'customer-1');
    }

    public function test_expired_quote_is_rejected(): void
    {
        Carbon::setTestNow('2026-12-12 10:00:00');
        $quotes = app(BookingQuoteService::class);
        $token = $quotes->issue('tours', 'customer-1', ['record' => ['price_markup' => 20]], 60);
        Carbon::setTestNow('2026-12-12 10:02:00');

        $this->expectException(InvalidArgumentException::class);
        $quotes->resolve($token, 'tours', 'customer-1');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}