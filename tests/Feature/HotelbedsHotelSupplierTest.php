<?php

namespace Tests\Feature;

use App\Services\HotelSuppliers\HotelbedsHotelSupplier;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HotelbedsHotelSupplierTest extends TestCase
{
    private string $certificate;
    private string $privateKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->certificate = tempnam(sys_get_temp_dir(), 'hotelbeds-cert-');
        $this->privateKey = tempnam(sys_get_temp_dir(), 'hotelbeds-key-');
        file_put_contents($this->certificate, 'test-certificate');
        file_put_contents($this->privateKey, 'test-private-key');

        config(['hotel_suppliers.providers.hotelbeds' => [
            'enabled' => true,
            'base_url' => 'https://api-mtls.test.hotelbeds.com',
            'api_key' => 'test-api-key',
            'api_secret' => 'test-api-secret',
            'client_certificate' => $this->certificate,
            'client_private_key' => $this->privateKey,
            'timeout' => 5,
        ]]);
    }

    protected function tearDown(): void
    {
        @unlink($this->certificate);
        @unlink($this->privateKey);
        parent::tearDown();
    }

    public function test_availability_is_normalized_to_the_platform_hotel_quote_shape(): void
    {
        Http::fake(fn () => Http::response([
                'hotels' => ['hotels' => [[
                    'code' => 3424,
                    'name' => 'Test Hotel',
                    'destinationName' => 'Arusha',
                    'categoryName' => '4 STARS',
                    'latitude' => '-3.3',
                    'longitude' => '36.7',
                    'currency' => 'USD',
                    'rooms' => [[
                        'code' => 'DBL.ST',
                        'name' => 'DOUBLE STANDARD',
                        'rates' => [[
                            'rateKey' => 'hb-rate-key-123',
                            'rateType' => 'BOOKABLE',
                            'net' => '125.50',
                        ]],
                    ]],
                ]]],
            ], 200));

        $result = app(HotelbedsHotelSupplier::class)->details([
            'hotel_id' => '3424',
            'checkin' => '2027-03-10',
            'checkout' => '2027-03-12',
            'adults' => 2,
            'childs' => 0,
            'child_age' => [],
            'rooms' => 1,
            'language' => 'en',
            'currency' => 'USD',
            'nationality' => 'TZ',
        ]);

        $this->assertSame('3424', $result['hotel']['id']);
        $this->assertSame('Test Hotel', $result['hotel']['name']);
        $this->assertSame('DBL.ST', $result['rooms'][0]['id']);
        $this->assertSame('hb-rate-key-123', $result['rooms'][0]['options'][0]['id']);
        $this->assertSame(125.5, $result['rooms'][0]['options'][0]['price']);
        $this->assertSame('hb-rate-key-123', $result['rooms'][0]['options'][0]['booking_data']['rate_key']);
    }

    public function test_bookable_rate_submits_holder_and_named_paxes_and_returns_supplier_reference(): void
    {
        Http::fake(fn () => Http::response([
            'booking' => [
                'reference' => 'HBX-BOOKING-123',
                'status' => 'CONFIRMED',
            ],
        ], 200));

        $result = app(HotelbedsHotelSupplier::class)->book([
            'rate_key' => 'hb-rate-key-123',
            'rate_type' => 'BOOKABLE',
            'occupancies' => [['rooms' => 1, 'adults' => 2, 'children' => 0, 'childrenAges' => []]],
            'holder' => ['name' => 'Jane', 'surname' => 'Doe', 'email' => 'jane@example.com'],
            'guests' => [
                ['first_name' => 'Jane', 'last_name' => 'Doe'],
                ['first_name' => 'John', 'last_name' => 'Doe'],
            ],
        ], '20261212ABC123456');

        $this->assertSame('confirmed', $result['status']);
        $this->assertSame('HBX-BOOKING-123', $result['pnr']);

        Http::assertSent(function ($request): bool {
            return str_ends_with($request->url(), '/hotel-api/1.0/bookings')
                && $request['clientReference'] === '20261212ABC123456'
                && $request['holder']['name'] === 'Jane'
                && count($request['rooms'][0]['paxes']) === 2;
        });
    }

    public function test_hotelbeds_rejects_multiple_rooms_until_room_specific_rate_selection_is_supported(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(HotelbedsHotelSupplier::class)->details([
            'hotel_id' => '3424',
            'checkin' => '2027-03-10',
            'checkout' => '2027-03-12',
            'adults' => 4,
            'childs' => 0,
            'child_age' => [],
            'rooms' => 2,
            'language' => 'en',
            'currency' => 'USD',
            'nationality' => 'TZ',
        ]);
    }
}
