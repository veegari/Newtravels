<?php

namespace Tests\Feature;

use App\Contracts\HotelSupplier;
use App\Models\LegacyUser;
use App\Services\HotelSuppliers\HotelSupplierQuoteService;
use App\Services\BookingQuoteService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class HotelSupplierQuoteTest extends TestCase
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
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'USD', 'rate' => '1', 'status' => '1'],
            ['id' => 2, 'name' => 'EUR', 'rate' => '0.9', 'status' => '1'],
        ]);

        Schema::create('modules', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('type');
            $table->string('status');
        });
        DB::table('modules')->insert([
            'id' => 9, 'name' => 'testhotel', 'type' => 'hotels', 'status' => '1',
        ]);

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
            'b2c_markup' => '10', 'user_markup' => null, 'location' => 'Arusha',
            'from_date' => '2027-01-01', 'to_date' => '2027-12-31',
        ]);

        config(['hotel_suppliers.providers.testhotel' => [
            'enabled' => true,
            'adapter' => FakeHotelSupplier::class,
        ]]);
        FakeHotelSupplier::$response = $this->supplierResponse(200);
    }

    public function test_external_hotel_quote_uses_supplier_offer_and_revalidates_current_rate(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_id' => 'hotel-customer',
            'user_type' => 'Customer',
            'status' => '1',
        ]);
        $service = app(HotelSupplierQuoteService::class);
        $issued = $service->quote($customer, $this->request());
        $this->assertSame(180.0, $issued['quote']['actual_price']);
        $this->assertSame(198.0, $issued['quote']['price_markup']);

        $payload = app(BookingQuoteService::class)->resolve(
            $issued['quote_token'],
            'hotels',
            'hotel-customer',
        );
        $this->assertTrue($payload['external_hotel_supplier']);
        $this->assertSame('provider-offer-1', $payload['record']['booking_data']['supplier_booking_data']['offer_token']);
        $this->assertSame(198.0, $service->revalidate($payload)['pricing']['price_markup']);

        FakeHotelSupplier::$response = $this->supplierResponse(210);
        $this->expectException(InvalidArgumentException::class);
        $service->revalidate($payload);
    }

    private function request(): array
    {
        return [
            'supplier' => 'testhotel',
            'hotel_id' => 'hotel-22',
            'room_id' => 'room-3',
            'option_id' => 'rate-7',
            'checkin' => '2027-02-10',
            'checkout' => '2027-02-12',
            'adults' => 2,
            'childs' => 0,
            'child_age' => [],
            'rooms' => 1,
            'language' => 'en',
            'currency' => 'EUR',
            'nationality' => 'TZ',
        ];
    }

    private function supplierResponse(float $price): array
    {
        return [
            'hotel' => [
                'id' => 'hotel-22',
                'name' => 'Provider Test Hotel',
                'city' => 'Arusha',
                'country' => 'Tanzania',
                'address' => 'Arusha',
                'stars' => '4',
                'image' => 'provider-hotel.jpg',
                'location_cords' => '-3.3,36.7',
            ],
            'rooms' => [[
                'id' => 'room-3',
                'name' => 'Deluxe Double',
                'options' => [[
                    'id' => 'rate-7',
                    'price' => $price,
                    'currency' => 'USD',
                    'booking_data' => ['offer_token' => 'provider-offer-1'],
                ]],
            ]],
        ];
    }
}

class FakeHotelSupplier implements HotelSupplier
{
    public static array $response = [];

    public function details(array $criteria): array
    {
        return self::$response;
    }

    public function book(array $bookingData, string $idempotencyKey): array
    {
        return ['status' => 'confirmed', 'pnr' => 'provider-reference', 'raw_response' => ['accepted' => true, 'key' => $idempotencyKey]];
    }
}