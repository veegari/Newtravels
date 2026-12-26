<?php

namespace Tests\Unit;

use App\Services\FlightSuppliers\FlightOfferPresenter;
use PHPUnit\Framework\TestCase;

class FlightOfferPresenterTest extends TestCase
{
    private function segment(string $from, string $to, string $departs, string $arrives, string $duration, array $extra = []): array
    {
        return array_replace_recursive([
            'origin' => ['iata_code' => $from, 'name' => $from.' airport'],
            'destination' => ['iata_code' => $to, 'name' => $to.' airport'],
            'departing_at' => $departs,
            'arriving_at' => $arrives,
            'duration' => $duration,
            'marketing_carrier' => ['name' => 'Duffel Airways', 'iata_code' => 'ZZ'],
            'operating_carrier' => ['name' => 'Duffel Airways'],
            'marketing_carrier_flight_number' => '100',
        ], $extra);
    }

    private function offer(string $id, string $amount, array $segments, string $sliceDuration, array $extra = []): array
    {
        return array_replace_recursive([
            'id' => $id,
            'owner' => ['name' => 'Duffel Airways', 'iata_code' => 'ZZ'],
            'total_amount' => $amount,
            'total_currency' => 'USD',
            'slices' => [['duration' => $sliceDuration, 'segments' => $segments]],
        ], $extra);
    }

    public function test_best_flight_weighs_price_travel_time_and_stops(): void
    {
        $cheapButSlow = $this->offer('slow', '100.00', [
            $this->segment('DAR', 'NBO', '2027-01-15T06:00:00', '2027-01-15T07:30:00', 'PT1H30M'),
            $this->segment('NBO', 'DXB', '2027-01-15T10:00:00', '2027-01-15T16:00:00', 'PT4H'),
        ], 'PT10H');
        $pricierButDirect = $this->offer('direct', '110.00', [
            $this->segment('DAR', 'DXB', '2027-01-15T06:00:00', '2027-01-15T11:00:00', 'PT5H'),
        ], 'PT5H');

        $flights = (new FlightOfferPresenter)->present([$cheapButSlow, $pricierButDirect]);

        $this->assertSame(['direct', 'slow'], array_column($flights, 'id'));
        $this->assertSame(0, $flights[0]['stops']);
        $this->assertSame(1, $flights[1]['stops']);
        $this->assertSame(300, $flights[0]['duration']);
    }

    public function test_offers_without_a_price_or_flights_are_dropped(): void
    {
        $segments = [$this->segment('DAR', 'DXB', '2027-01-15T06:00:00', '2027-01-15T11:00:00', 'PT5H')];

        $flights = (new FlightOfferPresenter)->present([
            $this->offer('ok', '120.00', $segments, 'PT5H'),
            $this->offer('no-price', '', $segments, 'PT5H', ['total_amount' => null]),
            ['id' => 'no-slices', 'total_amount' => '90.00', 'total_currency' => 'USD', 'slices' => []],
        ]);

        $this->assertSame(['ok'], array_column($flights, 'id'));
        $this->assertSame([], (new FlightOfferPresenter)->present([]));
    }

    public function test_layovers_overnight_arrivals_and_return_flights_are_described(): void
    {
        $offer = $this->offer('multi', '300.00', [
            $this->segment('DAR', 'NBO', '2027-01-15T06:15:00', '2027-01-15T07:50:00', 'PT1H35M'),
            $this->segment('NBO', 'DXB', '2027-01-15T09:55:00', '2027-01-16T04:10:00', 'PT5H'),
        ], 'PT20H55M');
        $offer['slices'][] = [
            'duration' => 'P1DT2H30M',
            'segments' => [$this->segment('DXB', 'DAR', '2027-01-22T22:30:00', '2027-01-23T05:00:00', 'PT5H30M')],
        ];

        $flight = (new FlightOfferPresenter)->present([$offer])[0];
        [$outbound, $return] = $flight['slices'];

        $this->assertSame('Outbound', $outbound['label']);
        $this->assertSame('Return', $return['label']);
        $this->assertSame(['NBO'], $outbound['via']);
        $this->assertSame(125, $outbound['segments'][0]['layover']);
        $this->assertNull($outbound['segments'][1]['layover']);
        $this->assertSame(1, $outbound['day_offset']);
        $this->assertSame(1, $return['day_offset']);
        $this->assertSame(0, $return['stops']);
        $this->assertSame(1255 + 1590, $flight['duration']);
        $this->assertSame('ZZ 100', $outbound['segments'][0]['flight']);
    }

    public function test_only_what_the_airline_sends_is_reported(): void
    {
        $plain = $this->offer('plain', '100.00', [
            $this->segment('DAR', 'DXB', '2027-01-15T06:00:00', '2027-01-15T11:00:00', 'PT5H'),
        ], 'PT5H', ['owner' => ['logo_symbol_url' => 'http://insecure.example/logo.svg']]);

        $detailed = $this->offer('detailed', '120.00', [
            $this->segment('DAR', 'DXB', '2027-01-15T06:00:00', '2027-01-15T11:00:00', 'PT5H', [
                'passengers' => [[
                    'cabin_class_marketing_name' => 'Economy Flex',
                    'baggages' => [['type' => 'carry_on', 'quantity' => 1], ['type' => 'checked', 'quantity' => 2]],
                ]],
            ]),
        ], 'PT5H', [
            'owner' => ['logo_symbol_url' => 'https://assets.duffel.com/logo.svg'],
            'conditions' => [
                'refund_before_departure' => ['allowed' => true, 'penalty_amount' => '50.00', 'penalty_currency' => 'USD'],
                'change_before_departure' => ['allowed' => false],
            ],
        ]);

        $byId = [];
        foreach ((new FlightOfferPresenter)->present([$plain, $detailed]) as $flight) {
            $byId[$flight['id']] = $flight;
        }

        // The offer's own logo address was not https, so it is ignored and the logo is looked up from the airline code.
        $this->assertSame('https://assets.duffel.com/img/airlines/for-light-background/full-color-logo/ZZ.svg', $byId['plain']['logo']);
        $this->assertNull($byId['plain']['cabin']);
        $this->assertNull($byId['plain']['carry_on']);
        $this->assertNull($byId['plain']['checked']);
        $this->assertNull($byId['plain']['refund']);
        $this->assertNull($byId['plain']['change']);

        $this->assertSame('https://assets.duffel.com/logo.svg', $byId['detailed']['logo']);
        $this->assertSame('Economy Flex', $byId['detailed']['cabin']);
        $this->assertSame(1, $byId['detailed']['carry_on']);
        $this->assertSame(2, $byId['detailed']['checked']);
        $this->assertTrue($byId['detailed']['refund']['allowed']);
        $this->assertSame(50.0, $byId['detailed']['refund']['penalty']);
        $this->assertFalse($byId['detailed']['change']['allowed']);
        $this->assertNull($byId['detailed']['change']['penalty']);
    }

    public function test_flightota_offers_are_read_without_guessing_missing_details(): void
    {
        $segments = [[
            'origin' => 'DAR', 'destination' => 'NBO',
            'departs_at' => '2027-01-15T06:15:00', 'arrives_at' => '2027-01-15T07:50:00',
            'marketing_carrier' => 'KQ', 'flight_number' => '481',
        ], [
            'origin' => 'NBO', 'destination' => 'DXB',
            'departs_at' => '2027-01-15T09:55:00', 'arrives_at' => '2027-01-15T15:55:00',
            'marketing_carrier' => 'KQ', 'flight_number' => '302',
        ]];

        $flights = (new FlightOfferPresenter)->normalise([
            ['offer_id' => 'minor', 'carrier' => 'Kenya Airways', 'total' => ['amount' => 52000, 'currency' => 'USD'], 'slices' => [['segments' => $segments]]],
            ['offer_id' => 'decimal', 'carrier' => 'Kenya Airways', 'total' => ['amount' => '520.50', 'currency' => 'USD'], 'slices' => [['segments' => $segments]]],
            ['offer_id' => 'marked-up', 'carrier' => 'Kenya Airways', 'total' => ['amount' => '500.00', 'currency' => 'USD'], 'sell' => ['total' => ['amount' => '560.00', 'currency' => 'USD']], 'slices' => [['segments' => $segments]]],
            ['offer_id' => 'no-price', 'carrier' => 'Kenya Airways', 'slices' => [['segments' => $segments]]],
        ], 'flightota');

        $byId = [];
        foreach ($flights as $flight) {
            $byId[$flight['id']] = $flight;
        }

        $this->assertSame(['minor', 'decimal', 'marked-up'], array_keys($byId));
        $this->assertSame(520.0, $byId['minor']['amount']);
        $this->assertSame(520.5, $byId['decimal']['amount']);
        $this->assertSame(560.0, $byId['marked-up']['amount']);
        $this->assertSame('flightota', $byId['minor']['supplier']);
        $this->assertSame('Kenya Airways', $byId['minor']['airline']);
        $this->assertSame(1, $byId['minor']['stops']);
        $this->assertSame(['NBO'], $byId['minor']['slices'][0]['via']);
        $this->assertSame(125, $byId['minor']['slices'][0]['segments'][0]['layover']);
        $this->assertSame('KQ 481', $byId['minor']['slices'][0]['segments'][0]['flight']);
        $this->assertNull($byId['minor']['duration']);
        $this->assertNull($byId['minor']['slices'][0]['duration']);
        $this->assertSame('KQ', $byId['minor']['airline_code']);
        $this->assertSame('https://assets.duffel.com/img/airlines/for-light-background/full-color-logo/KQ.svg', $byId['minor']['logo']);
        $this->assertNull($byId['minor']['carry_on']);
        $this->assertNull($byId['minor']['refund']);
    }

    public function test_flights_with_unknown_travel_time_are_not_ranked_as_slow(): void
    {
        $direct = $this->offer('known', '100.00', [
            $this->segment('DAR', 'DXB', '2027-01-15T06:00:00', '2027-01-15T11:00:00', 'PT5H'),
        ], 'PT5H');
        $unknown = [
            'offer_id' => 'unknown', 'carrier' => 'Kenya Airways', 'total' => ['amount' => '100.00', 'currency' => 'USD'],
            'slices' => [['segments' => [[
                'origin' => 'DAR', 'destination' => 'DXB',
                'departs_at' => '2027-01-15T06:00:00', 'arrives_at' => '2027-01-15T11:00:00',
                'marketing_carrier' => 'KQ', 'flight_number' => '1',
            ]]]],
        ];

        $presenter = new FlightOfferPresenter;
        $ranked = $presenter->rank(array_merge(
            $presenter->normalise([$direct], 'duffel'),
            $presenter->normalise([$unknown], 'flightota'),
        ));

        // Same price and stops, and the unknown trip counts as average, so the scores tie.
        $this->assertEqualsWithDelta($ranked[0]['score'], $ranked[1]['score'], 0.0001);
    }

    private function nuiteeOffer(string $code, string $name = 'Air Tanzania'): array
    {
        return [
            'offerId' => 'n-'.$code,
            'pricing' => ['display' => ['total' => 200, 'currency' => 'USD']],
            '_journey' => ['segments' => [[
                'direction' => 'OUTBOUND', 'originCode' => 'DAR', 'destinationCode' => 'NBO',
                'departureTime' => '2027-01-15T06:00:00', 'arrivalTime' => '2027-01-15T07:30:00', 'duration' => 90,
                'carrier' => ['marketingName' => $name, 'marketingCode' => $code],
                'flight' => ['marketingNumber' => '123'],
            ]]],
        ];
    }

    public function test_suppliers_that_send_no_logo_get_one_looked_up_from_the_airline_code(): void
    {
        $flights = (new FlightOfferPresenter)->normalise([$this->nuiteeOffer('TC')], 'nuitee');

        $this->assertSame('TC', $flights[0]['airline_code']);
        $this->assertSame('https://assets.duffel.com/img/airlines/for-light-background/full-color-logo/TC.svg', $flights[0]['logo']);
    }

    public function test_the_logo_address_can_be_changed_or_switched_off(): void
    {
        $custom = (new FlightOfferPresenter('https://logos.example.com/{code}.png'))->normalise([$this->nuiteeOffer('pw')], 'nuitee');
        $this->assertSame('https://logos.example.com/PW.png', $custom[0]['logo']);

        $off = (new FlightOfferPresenter(''))->normalise([$this->nuiteeOffer('TC')], 'nuitee');
        $this->assertNull($off[0]['logo']);
        $this->assertSame('TC', $off[0]['airline_code']);

        // An address that is not https, or has no place for the code, is never used.
        $this->assertNull((new FlightOfferPresenter('http://logos.example.com/{code}.png'))->normalise([$this->nuiteeOffer('TC')], 'nuitee')[0]['logo']);
        $this->assertNull((new FlightOfferPresenter('https://logos.example.com/fixed.png'))->normalise([$this->nuiteeOffer('TC')], 'nuitee')[0]['logo']);
    }

    public function test_a_code_that_is_not_two_letters_never_makes_a_logo_address(): void
    {
        foreach (['', 'T', 'TCX', '../', 'T C'] as $code) {
            $flights = (new FlightOfferPresenter)->normalise([$this->nuiteeOffer($code)], 'nuitee');
            $this->assertNull($flights[0]['logo'], 'code "'.$code.'"');
        }
    }

    public function test_a_flightota_airline_name_in_place_of_a_code_gets_no_logo(): void
    {
        $offer = ['offer_id' => 'o', 'carrier' => 'Kenya Airways', 'total' => ['amount' => '100.00', 'currency' => 'USD'], 'slices' => [['segments' => [[
            'origin' => 'DAR', 'destination' => 'NBO', 'departs_at' => '2027-01-15T06:00:00', 'arrives_at' => '2027-01-15T07:30:00',
            'marketing_carrier' => 'Kenya Airways', 'flight_number' => '481',
        ]]]]];
        $flights = (new FlightOfferPresenter)->normalise([$offer], 'flightota');

        $this->assertSame('', $flights[0]['airline_code']);
        $this->assertNull($flights[0]['logo']);
    }
}
