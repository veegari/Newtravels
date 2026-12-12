<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Services\BookingQuoteService;
use App\Services\LegacyManualQuoteService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class LegacyManualFlightQuoteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
        DB::table('modules')->insert(['id' => 5, 'name' => 'flights', 'type' => 'flights', 'status' => '1']);

        Schema::create('flights', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('status');
            $table->string('from_airport');
            $table->string('to_airport');
            $table->string('airline');
            $table->decimal('adult_seat_price', 12, 2);
            $table->decimal('child_seat_price', 12, 2);
            $table->decimal('infant_seat_price', 12, 2);
            $table->string('type');
            $table->string('departure_time');
            $table->string('arrival_time');
            $table->string('duration');
            $table->string('baggage');
            $table->string('cabin_baggage');
            $table->string('refundable');
        });
        DB::table('flights')->insert([
            [
                'id' => 12, 'status' => '1', 'from_airport' => 'JRO', 'to_airport' => 'DAR',
                'airline' => 'PW', 'adult_seat_price' => 100, 'child_seat_price' => 75,
                'infant_seat_price' => 20, 'type' => 'economy', 'departure_time' => '09:00:00',
                'arrival_time' => '10:15:00', 'duration' => '75', 'baggage' => '20kg',
                'cabin_baggage' => '7kg', 'refundable' => '1',
            ],
            [
                'id' => 13, 'status' => '1', 'from_airport' => 'DAR', 'to_airport' => 'JRO',
                'airline' => 'PW', 'adult_seat_price' => 150, 'child_seat_price' => 110,
                'infant_seat_price' => 30, 'type' => 'economy', 'departure_time' => '14:00:00',
                'arrival_time' => '15:15:00', 'duration' => '75', 'baggage' => '20kg',
                'cabin_baggage' => '7kg', 'refundable' => '1',
            ],
        ]);

        Schema::create('flights_airports', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('code');
        });
        DB::table('flights_airports')->insert([
            ['id' => 1, 'code' => 'JRO'], ['id' => 2, 'code' => 'DAR'],
        ]);
        Schema::create('flights_airlines', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('iata');
            $table->string('name');
        });
        DB::table('flights_airlines')->insert(['id' => 1, 'iata' => 'PW', 'name' => 'Precision Air']);

        Schema::create('flights_routes', function (Blueprint $table): void {
            $table->increments('route_id');
            $table->string('from_airport');
            $table->string('arrival_time');
            $table->string('departure_time');
            $table->integer('flights_id');
            $table->integer('duration');
        });
        Schema::create('markups', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->string('module_id');
            $table->string('origin')->nullable();
            $table->string('destination')->nullable();
            $table->string('user_id')->nullable();
            $table->string('status');
            $table->string('b2c_markup')->nullable();
            $table->string('user_markup')->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
        });
        DB::table('markups')->insert([
            [
                'type' => 'flights', 'module_id' => '5', 'origin' => '1', 'destination' => '2',
                'status' => '1', 'b2c_markup' => '10',
            ],
            [
                'type' => 'flights', 'module_id' => '5', 'origin' => '2', 'destination' => '1',
                'status' => '1', 'b2c_markup' => '20',
            ],
        ]);
    }

    public function test_manual_flight_quote_uses_database_fares_currency_and_route_markup(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'flight-customer', 'user_type' => 'Customer', 'status' => '1',
        ]);

        $result = app(LegacyManualQuoteService::class)->quoteFlight($customer, [
            'flight_id' => 12, 'origin' => 'JRO', 'destination' => 'DAR',
            'departure_date' => now()->addDays(2)->toDateString(),
            'adults' => 1, 'childs' => 1, 'infants' => 1, 'currency' => 'EUR',
            'class_type' => 'economy',
        ]);

        $this->assertSame(175.5, $result['quote']['actual_price']);
        $this->assertSame(193.05, $result['quote']['price_markup']);
        $this->assertSame('Precision Air', $result['quote']['item_name']);
        $payload = app(BookingQuoteService::class)->resolve($result['quote_token'], 'flights', 'flight-customer');
        $this->assertSame('legacy_manual_flights', $payload['record']['booking_data']['source']);
        $this->assertSame(12, $payload['record']['routes']['segments'][0]['flight_id']);
    }

    public function test_manual_flight_quote_is_rejected_if_fare_changes_before_revalidation(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'flight-customer', 'user_type' => 'Customer', 'status' => '1',
        ]);
        $quotes = app(LegacyManualQuoteService::class);
        $result = $quotes->quoteFlight($customer, [
            'flight_id' => 12, 'origin' => 'JRO', 'destination' => 'DAR',
            'departure_date' => now()->addDays(2)->toDateString(),
            'adults' => 1, 'childs' => 0, 'infants' => 0, 'currency' => 'USD',
            'class_type' => 'economy',
        ]);
        $payload = app(BookingQuoteService::class)->resolve($result['quote_token'], 'flights', 'flight-customer');
        DB::table('flights')->where('id', 12)->update(['adult_seat_price' => 125]);

        $this->expectException(InvalidArgumentException::class);
        $quotes->revalidate('flights', $payload);
    }

    public function test_manual_flight_quote_rejects_wrong_route_or_cabin_class(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'flight-customer', 'user_type' => 'Customer', 'status' => '1',
        ]);
        $quotes = app(LegacyManualQuoteService::class);
        $input = [
            'flight_id' => 12, 'origin' => 'DAR', 'destination' => 'JRO',
            'departure_date' => now()->addDays(2)->toDateString(),
            'adults' => 1, 'currency' => 'USD', 'class_type' => 'economy',
        ];

        try {
            $quotes->quoteFlight($customer, $input);
            $this->fail('A flight outside the requested route must not be quoted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $input['origin'] = 'JRO';
        $input['destination'] = 'DAR';
        $input['class_type'] = 'business';
        $this->expectException(InvalidArgumentException::class);
        $quotes->quoteFlight($customer, $input);
    }
    public function test_manual_round_trip_quote_prices_and_snapshots_both_legs_independently(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'flight-customer', 'user_type' => 'Customer', 'status' => '1',
        ]);
        $departure = now()->addDays(2)->toDateString();
        $return = now()->addDays(7)->toDateString();

        $result = app(LegacyManualQuoteService::class)->quoteFlight($customer, [
            'flight_id' => 12, 'return_flight_id' => 13,
            'origin' => 'JRO', 'destination' => 'DAR',
            'departure_date' => $departure, 'return_date' => $return,
            'trip_type' => 'round', 'adults' => 1, 'childs' => 0, 'infants' => 0,
            'currency' => 'USD', 'class_type' => 'economy',
        ]);

        $this->assertSame(250.0, $result['quote']['actual_price']);
        $this->assertSame(290.0, $result['quote']['price_markup']);
        $payload = app(BookingQuoteService::class)->resolve($result['quote_token'], 'flights', 'flight-customer');
        $this->assertSame('round', $payload['record']['flight_type']);
        $this->assertSame([12, 13], $payload['record']['booking_data']['flight_ids']);
        $this->assertSame($departure, $payload['record']['routes']['segments'][0]['departure_date']);
        $this->assertSame('JRO', $payload['record']['routes']['segments'][0]['origin']);
        $this->assertSame($return, $payload['record']['routes']['segments'][1]['departure_date']);
        $this->assertSame('DAR', $payload['record']['routes']['segments'][1]['origin']);
        $this->assertEquals(10.0, $payload['record']['booking_data']['legs']['outbound']['markup_percentage']);
        $this->assertEquals(20.0, $payload['record']['booking_data']['legs']['return']['markup_percentage']);
    }

    public function test_round_trip_quote_rejects_a_return_flight_on_the_wrong_route(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'flight-customer', 'user_type' => 'Customer', 'status' => '1',
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(LegacyManualQuoteService::class)->quoteFlight($customer, [
            'flight_id' => 12, 'return_flight_id' => 12,
            'origin' => 'JRO', 'destination' => 'DAR',
            'departure_date' => now()->addDays(2)->toDateString(),
            'return_date' => now()->addDays(7)->toDateString(),
            'trip_type' => 'round', 'adults' => 1, 'currency' => 'USD',
            'class_type' => 'economy',
        ]);
    }

    public function test_round_trip_quote_is_rejected_if_return_fare_changes_before_revalidation(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'flight-customer', 'user_type' => 'Customer', 'status' => '1',
        ]);
        $quotes = app(LegacyManualQuoteService::class);
        $result = $quotes->quoteFlight($customer, [
            'flight_id' => 12, 'return_flight_id' => 13,
            'origin' => 'JRO', 'destination' => 'DAR',
            'departure_date' => now()->addDays(2)->toDateString(),
            'return_date' => now()->addDays(7)->toDateString(),
            'trip_type' => 'round', 'adults' => 1, 'currency' => 'USD',
            'class_type' => 'economy',
        ]);
        $payload = app(BookingQuoteService::class)->resolve($result['quote_token'], 'flights', 'flight-customer');
        DB::table('flights')->where('id', 13)->update(['adult_seat_price' => 175]);

        $this->expectException(InvalidArgumentException::class);
        $quotes->revalidate('flights', $payload);
    }

}