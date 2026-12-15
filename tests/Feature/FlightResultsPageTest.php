<?php

namespace Tests\Feature;

use App\Services\FlightSuppliers\DuffelClient;
use App\Services\FlightSuppliers\FlightOtaClient;
use RuntimeException;
use Tests\TestCase;

class FlightResultsPageTest extends TestCase
{
    private function fakeSupplier(array $offers, ?array $flightOtaOffers = null): void
    {
        $this->app->instance(DuffelClient::class, new class($offers) extends DuffelClient
        {
            public function __construct(private array $offers) {}

            public function testSearch(array $payload): array
            {
                return ['offers' => $this->offers];
            }
        });

        // FlightOTA is only searched when its sandbox credentials are saved.
        $this->app->instance(FlightOtaClient::class, new class($flightOtaOffers) extends FlightOtaClient
        {
            public function __construct(private ?array $offers) {}

            public function sandboxConfigured(): bool
            {
                return $this->offers !== null;
            }

            public function testSearch(array $payload): array
            {
                return ['offers' => $this->offers ?? []];
            }
        });
    }

    private function offer(string $id, string $amount, array $segments, string $duration): array
    {
        return [
            'id' => $id,
            'owner' => ['name' => 'Duffel Airways', 'iata_code' => 'ZZ'],
            'total_amount' => $amount,
            'total_currency' => 'USD',
            'expires_at' => '2027-01-01T10:00:00.000Z',
            'slices' => [['duration' => $duration, 'segments' => $segments]],
        ];
    }

    private function segment(string $from, string $to, string $departs, string $arrives, string $duration, string $number): array
    {
        return [
            'origin' => ['iata_code' => $from, 'name' => $from.' International Airport'],
            'destination' => ['iata_code' => $to, 'name' => $to.' International Airport'],
            'departing_at' => $departs,
            'arriving_at' => $arrives,
            'duration' => $duration,
            'marketing_carrier' => ['name' => 'Duffel Airways', 'iata_code' => 'ZZ'],
            'operating_carrier' => ['name' => 'Duffel Airways'],
            'marketing_carrier_flight_number' => $number,
        ];
    }

    private function searchUrl(array $overrides = []): string
    {
        return '/search/flights?'.http_build_query($overrides + [
            'origin' => 'DAR',
            'destination' => 'DXB',
            'departure_date' => now()->addDays(30)->format('Y-m-d'),
            'travellers' => 2,
            'cabin' => 'economy',
        ]);
    }

    public function test_results_show_fares_times_stops_and_layovers(): void
    {
        $this->fakeSupplier([
            $this->offer('off_direct', '612.40', [
                $this->segment('DAR', 'DXB', '2027-01-15T01:00:00', '2027-01-15T07:20:00', 'PT5H20M', '100'),
            ], 'PT5H20M'),
            $this->offer('off_stop', '560.20', [
                $this->segment('DAR', 'NBO', '2027-01-15T06:15:00', '2027-01-15T07:50:00', 'PT1H35M', '201'),
                $this->segment('NBO', 'DXB', '2027-01-15T09:55:00', '2027-01-15T15:55:00', 'PT5H', '301'),
            ], 'PT8H40M'),
        ]);

        $this->withoutVite()->get($this->searchUrl())
            ->assertOk()
            ->assertSee('DAR')
            ->assertSee('DXB')
            ->assertSee('2 adults')
            ->assertSee('Duffel Airways')
            ->assertSee('612.40')
            ->assertSee('560.20')
            ->assertSee('Non-stop')
            ->assertSee('1 stop')
            ->assertSee('2h 05m layover in NBO')
            ->assertSee('Cheapest')
            ->assertSee('Test fares only')
            ->assertSee('data-flight-results', false)
            ->assertDontSee('Flight search is unavailable');
    }

    public function test_round_trip_shows_both_directions(): void
    {
        $this->fakeSupplier([[
            'id' => 'off_round',
            'owner' => ['name' => 'Duffel Airways', 'iata_code' => 'ZZ'],
            'total_amount' => '700.00',
            'total_currency' => 'USD',
            'slices' => [
                ['duration' => 'PT5H', 'segments' => [$this->segment('DAR', 'DXB', '2027-01-15T01:00:00', '2027-01-15T07:00:00', 'PT5H', '100')]],
                ['duration' => 'PT5H', 'segments' => [$this->segment('DXB', 'DAR', '2027-01-22T01:00:00', '2027-01-22T05:00:00', 'PT5H', '101')]],
            ],
        ]]);

        // A same-day return is allowed by the search form, so it must not be rejected.
        $this->withoutVite()->get($this->searchUrl(['return_date' => now()->addDays(30)->format('Y-m-d')]))
            ->assertOk()
            ->assertSee('Outbound')
            ->assertSee('Return')
            ->assertSee('Round trip');
    }

    public function test_flightota_fares_appear_beside_duffel_fares(): void
    {
        $this->fakeSupplier([
            $this->offer('off_duffel', '612.40', [
                $this->segment('DAR', 'DXB', '2027-01-15T01:00:00', '2027-01-15T07:20:00', 'PT5H20M', '100'),
            ], 'PT5H20M'),
        ], [[
            'offer_id' => 'ota_1',
            'carrier' => 'Kenya Airways',
            'total' => ['amount' => 52000, 'currency' => 'USD'],
            'expires_at' => '2027-01-01T10:00:00Z',
            'slices' => [['segments' => [[
                'origin' => 'DAR', 'destination' => 'DXB',
                'departs_at' => '2027-01-15T08:00:00', 'arrives_at' => '2027-01-15T13:00:00',
                'marketing_carrier' => 'KQ', 'flight_number' => '480',
            ]]]],
        ]]);

        $this->withoutVite()->get($this->searchUrl())
            ->assertOk()
            ->assertSee('Duffel Airways')
            ->assertSee('Kenya Airways')
            ->assertSee('520.00')
            ->assertSee('612.40')
            ->assertSee('FlightOTA sandbox')
            ->assertSee('data-filter="supplier"', false)
            ->assertDontSee('Flight search is unavailable');
    }

    public function test_one_supplier_failing_still_shows_the_other_suppliers_fares(): void
    {
        $this->fakeSupplier([], [[
            'offer_id' => 'ota_1',
            'carrier' => 'Kenya Airways',
            'total' => ['amount' => '520.00', 'currency' => 'USD'],
            'slices' => [['segments' => [[
                'origin' => 'DAR', 'destination' => 'DXB',
                'departs_at' => '2027-01-15T08:00:00', 'arrives_at' => '2027-01-15T13:00:00',
                'marketing_carrier' => 'KQ', 'flight_number' => '480',
            ]]]],
        ]]);
        $this->app->instance(DuffelClient::class, new class extends DuffelClient
        {
            public function testSearch(array $payload): array
            {
                throw new RuntimeException('Duffel access token has not been configured.');
            }
        });

        $this->withoutVite()->get($this->searchUrl())
            ->assertOk()
            ->assertSee('Kenya Airways')
            ->assertSee('520.00')
            ->assertDontSee('access token')
            ->assertDontSee('Admin')
            ->assertDontSee('Flight search is unavailable');
    }

    public function test_no_offers_shows_a_helpful_empty_state(): void
    {
        $this->fakeSupplier([]);

        $this->withoutVite()->get($this->searchUrl())
            ->assertOk()
            ->assertSee('No flights found')
            ->assertDontSee('Flight search is unavailable')
            ->assertDontSee('Test fares only');
    }

    public function test_supplier_failure_shows_a_calm_message_and_no_internal_details(): void
    {
        $this->fakeSupplier([]);
        $this->app->instance(DuffelClient::class, new class extends DuffelClient
        {
            public function testSearch(array $payload): array
            {
                throw new RuntimeException('Duffel access token has not been configured.');
            }
        });

        $this->withoutVite()->get($this->searchUrl())
            ->assertOk()
            ->assertSee('Flight search is unavailable right now')
            ->assertDontSee('access token')
            ->assertDontSee('Admin')
            ->assertDontSee('Test fares only');
    }

    public function test_invalid_airport_codes_are_still_rejected(): void
    {
        $this->fakeSupplier([]);

        $this->withoutVite()->get($this->searchUrl(['origin' => 'DARES']))->assertSessionHasErrors('origin');
    }
}
