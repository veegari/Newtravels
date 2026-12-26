<?php

namespace App\Services\FlightSuppliers;

use Carbon\CarbonImmutable;
use DateInterval;
use Illuminate\Container\Container;
use Throwable;

/**
 * Turns Duffel offers into the plain data the results page displays.
 * Anything the supplier does not send stays null, so the page never guesses.
 */
class FlightOfferPresenter
{
    /** Where an airline's logo is looked up from its two-letter code when the supplier sends none. */
    public const DEFAULT_LOGO_URL = 'https://assets.duffel.com/img/airlines/for-light-background/full-color-logo/{code}.svg';

    private readonly ?string $logoUrl;

    /** @param  string|null  $logoUrl  Logo address with {code} for the airline code; empty switches the lookup off. Null reads the setting. */
    public function __construct(?string $logoUrl = null)
    {
        $this->logoUrl = $logoUrl;
    }

    /**
     * Duffel offers, ranked best first.
     *
     * @param  array<int, array<string, mixed>>  $offers
     * @return array<int, array<string, mixed>>
     */
    public function present(array $offers): array
    {
        return $this->rank($this->normalise($offers, 'duffel'));
    }

    /**
     * Reads one supplier's offers into the shared shape, dropping any that
     * have no flights or no price.
     *
     * @param  array<int, array<string, mixed>>  $offers
     * @return array<int, array<string, mixed>>
     */
    public function normalise(array $offers, string $supplier = 'duffel'): array
    {
        $read = match ($supplier) {
            'flightota' => fn (array $offer): array => $this->flightOtaOffer($offer),
            'nuitee' => fn (array $offer): array => $this->nuiteeOffer($offer),
            default => fn (array $offer): array => $this->offer($offer),
        };

        return array_values(array_filter(
            array_map(fn (array $offer): array => ['supplier' => $supplier] + $read($offer), array_filter($offers, 'is_array')),
            fn (array $flight): bool => $flight['slices'] !== [] && $flight['amount'] !== null,
        ));
    }

    /**
     * The airline's logo address: the one the supplier sent, or one made from the
     * two-letter airline code. Null when there is neither, so the page shows the
     * letters badge instead of a guess.
     */
    private function logo(string $airlineCode, string $sent = ''): ?string
    {
        if (str_starts_with($sent, 'https://')) {
            return $sent;
        }

        $template = $this->logoUrl ?? $this->configuredLogoUrl();
        $code = strtoupper(trim($airlineCode));
        if (! str_starts_with($template, 'https://') || ! str_contains($template, '{code}') || preg_match('/^[A-Z0-9]{2}$/', $code) !== 1) {
            return null;
        }

        return str_replace('{code}', $code, $template);
    }

    private function configuredLogoUrl(): string
    {
        $container = Container::getInstance();

        return $container->bound('config')
            ? (string) $container->make('config')->get('flight_suppliers.airline_logo_url', self::DEFAULT_LOGO_URL)
            : self::DEFAULT_LOGO_URL;
    }

    /**
     * Orders flights best first and adds each one's score.
     *
     * @param  array<int, array<string, mixed>>  $flights
     * @return array<int, array<string, mixed>>
     */
    public function rank(array $flights): array
    {
        if ($flights === []) {
            return [];
        }

        $cheapest = max(0.01, min(array_column($flights, 'amount')));
        $durations = array_filter(array_column($flights, 'duration'));
        $quickest = $durations !== [] ? max(1, min($durations)) : 1;
        // A flight whose travel time the supplier did not send counts as average, not as slow.
        $typical = $durations !== [] ? array_sum($durations) / count($durations) : $quickest;

        // "Best" weighs price first, then total travel time, then stops.
        foreach ($flights as &$flight) {
            $flight['score'] = $flight['amount'] / $cheapest
                + 0.5 * (($flight['duration'] ?? $typical) / $quickest)
                + 0.2 * $flight['stops'];
        }
        unset($flight);

        usort($flights, fn (array $a, array $b): int => [$a['score'], $a['amount']] <=> [$b['score'], $b['amount']]);

        return $flights;
    }

    private function offer(array $offer): array
    {
        $slices = [];
        foreach (array_values($offer['slices'] ?? []) as $index => $slice) {
            $presented = $this->slice($slice, $index);
            if ($presented !== null) {
                $slices[] = $presented;
            }
        }

        $durations = array_column($slices, 'duration');
        $logo = (string) data_get($offer, 'owner.logo_symbol_url', '');
        $amount = data_get($offer, 'total_amount');

        return [
            'id' => (string) ($offer['id'] ?? ''),
            'airline' => (string) data_get($offer, 'owner.name', 'Airline'),
            'airline_code' => (string) data_get($offer, 'owner.iata_code', ''),
            'logo' => $this->logo((string) data_get($offer, 'owner.iata_code', ''), $logo),
            'amount' => is_numeric($amount) ? (float) $amount : null,
            'currency' => (string) data_get($offer, 'total_currency', 'USD'),
            'expires_at' => $this->time(data_get($offer, 'expires_at')),
            'slices' => $slices,
            'duration' => $slices !== [] && ! in_array(null, $durations, true) ? array_sum($durations) : null,
            'stops' => $slices !== [] ? max(array_column($slices, 'stops')) : 0,
            'cabin' => data_get($offer, 'slices.0.segments.0.passengers.0.cabin_class_marketing_name'),
            'carry_on' => $this->bags($offer, 'carry_on'),
            'checked' => $this->bags($offer, 'checked'),
            'refund' => $this->condition($offer, 'refund_before_departure'),
            'change' => $this->condition($offer, 'change_before_departure'),
        ];
    }

    /**
     * FlightOTA offers. Only the fields the supplier is known to send are read:
     * times have no UTC offset, and travel time, aircraft, baggage and fare
     * rules are left empty rather than guessed.
     */
    private function flightOtaOffer(array $offer): array
    {
        $slices = [];
        foreach (array_values($offer['slices'] ?? []) as $index => $slice) {
            $segments = [];
            foreach (array_values($slice['segments'] ?? []) as $segment) {
                $carrier = (string) ($segment['marketing_carrier'] ?? $offer['carrier'] ?? 'Airline');
                $segments[] = [
                    'from' => (string) ($segment['origin'] ?? ''),
                    'from_name' => '',
                    'from_terminal' => null,
                    'to' => (string) ($segment['destination'] ?? ''),
                    'to_name' => '',
                    'to_terminal' => null,
                    'departure' => $this->time($segment['departs_at'] ?? null),
                    'arrival' => $this->time($segment['arrives_at'] ?? null),
                    'duration' => null,
                    'carrier' => $carrier,
                    'flight' => trim($carrier.' '.($segment['flight_number'] ?? '')),
                    'operated_by' => null,
                    'aircraft' => null,
                    'layover' => null,
                ];
            }
            $presented = $this->sliceFromSegments($segments, $index, null, null, null, null);
            if ($presented !== null) {
                $slices[] = $presented;
            }
        }

        // "sell.total" appears only when a markup rule is set; otherwise the supplier "total" is shown.
        $total = data_get($offer, 'sell.total', data_get($offer, 'total'));
        $raw = data_get($total, 'amount');
        $amount = is_numeric($raw)
            ? (is_float($raw) || (is_string($raw) && str_contains($raw, '.')) ? (float) $raw : (float) $raw / 100)
            : null;
        $airline = (string) ($offer['carrier'] ?? ($slices[0]['segments'][0]['carrier'] ?? 'Airline'));
        // FlightOTA names the airline by its two-letter code on each flight; use it when it looks like one.
        $firstCarrier = strtoupper(trim((string) data_get($offer, 'slices.0.segments.0.marketing_carrier', '')));
        $airlineCode = preg_match('/^[A-Z0-9]{2}$/', $firstCarrier) === 1 ? $firstCarrier : '';

        return [
            'id' => (string) ($offer['offer_id'] ?? ''),
            'airline' => $airline,
            'airline_code' => $airlineCode,
            'logo' => $this->logo($airlineCode),
            'amount' => $amount,
            'currency' => (string) data_get($total, 'currency', $offer['currency'] ?? ''),
            'expires_at' => $this->time($offer['expires_at'] ?? null),
            'slices' => $slices,
            'duration' => null,
            'stops' => $slices !== [] ? max(array_column($slices, 'stops')) : 0,
            'cabin' => null,
            'carry_on' => null,
            'checked' => null,
            'refund' => null,
            'change' => null,
        ];
    }


    /** Nuitee Connect flattened journey offer, preserving unknown fields as null. */
    private function nuiteeOffer(array $offer): array
    {
        $journey = is_array($offer['_journey'] ?? null) ? $offer['_journey'] : [];
        $byDirection = [];
        foreach (array_values($journey['segments'] ?? []) as $segment) {
            $direction = strtoupper((string) ($segment['direction'] ?? 'OUTBOUND'));
            $from = (string) data_get($segment, 'originCode', data_get($segment, 'origin.iataCode', data_get($segment, 'origin.iata_code', data_get($segment, 'origin', ''))));
            $to = (string) data_get($segment, 'destinationCode', data_get($segment, 'destination.iataCode', data_get($segment, 'destination.iata_code', data_get($segment, 'destination', ''))));
            $carrier = (string) data_get($segment, 'carrier.marketingName', data_get($segment, 'carrier.name', data_get($segment, 'marketingCarrier.name', data_get($segment, 'airline.name', 'Airline'))));
            $carrierCode = (string) data_get($segment, 'carrier.marketingCode', data_get($segment, 'carrier.iataCode', ''));
            $flightNumber = (string) data_get($segment, 'flight.marketingNumber', data_get($segment, 'flight.number', data_get($segment, 'flightNumber', '')));
            $byDirection[$direction][] = [
                'from' => $from,
                'from_name' => (string) data_get($segment, 'originName', data_get($segment, 'origin.name', $from)),
                'from_terminal' => data_get($segment, 'originTerminal'),
                'to' => $to,
                'to_name' => (string) data_get($segment, 'destinationName', data_get($segment, 'destination.name', $to)),
                'to_terminal' => data_get($segment, 'destinationTerminal'),
                'departure' => $this->time(data_get($segment, 'departureTime', data_get($segment, 'departure'))),
                'arrival' => $this->time(data_get($segment, 'arrivalTime', data_get($segment, 'arrival'))),
                'duration' => $this->minutes(data_get($segment, 'duration.minutes', data_get($segment, 'duration'))),
                'carrier' => $carrier,
                'flight' => trim($carrierCode.' '.$flightNumber),
                'operated_by' => data_get($segment, 'carrier.operatingName'),
                'aircraft' => data_get($segment, 'aircraftType'),
                'layover' => null,
                'stops' => (int) ($segment['stopCount'] ?? 0),
            ];
        }

        $slices = [];
        $index = 0;
        foreach ($byDirection as $direction => $segments) {
            $duration = null;
            if (count($byDirection) === 1) {
                $duration = data_get($journey, 'totalDuration.minutes', data_get($journey, 'totalDuration'));
            } else {
                $duration = array_reduce($segments, fn ($total, $segment) => $total + ($segment['duration'] ?? 0), 0);
            }
            $slice = $this->sliceFromSegments($segments, $index++, $this->minutes($duration), null, null, null);
            if ($slice !== null) {
                $slice['label'] = $direction === 'INBOUND' ? 'Return' : 'Outbound';
                $slices[] = $slice;
            }
        }

        // Nuitee's current Flights schema returns pricing.display.total as a number.
        $price = data_get($offer, 'pricing.display', data_get($offer, 'pricing', []));
        $rawAmount = data_get($price, 'total.amount', data_get($price, 'total', data_get($offer, 'total.amount')));
        $amount = is_numeric($rawAmount) ? (float) $rawAmount : null;
        $currency = (string) data_get($price, 'currency', data_get($offer, 'currency', ''));
        $firstSegment = data_get($journey, 'segments.0', []);
        $totalStops = array_sum(array_map(
            fn (array $segment): int => (int) ($segment['stops'] ?? 0),
            array_merge(...array_values($byDirection ?: [[]]))
        ));

        return [
            'id' => (string) ($offer['offerId'] ?? ''),
            'airline' => (string) data_get($firstSegment, 'carrier.marketingName', data_get($firstSegment, 'carrier.name', 'Airline')),
            'airline_code' => (string) data_get($firstSegment, 'carrier.marketingCode', ''),
            'logo' => $this->logo((string) data_get($firstSegment, 'carrier.marketingCode', '')),
            'amount' => $amount,
            'currency' => $currency,
            'expires_at' => $this->time($offer['expiration'] ?? null),
            'slices' => $slices,
            'duration' => $slices !== [] && ! in_array(null, array_column($slices, 'duration'), true)
                ? array_sum(array_column($slices, 'duration')) : null,
            'stops' => $totalStops,
            'cabin' => data_get($offer, 'fare.cabin', data_get($journey, 'cabinClass')),
            'carry_on' => null,
            'checked' => null,
            'refund' => null,
            'change' => null,
        ];
    }

    private function slice(array $slice, int $index): ?array
    {
        $segments = [];
        foreach (array_values($slice['segments'] ?? []) as $segment) {
            $carrier = (string) data_get($segment, 'marketing_carrier.name', data_get($segment, 'operating_carrier.name', 'Airline'));
            $operator = data_get($segment, 'operating_carrier.name');

            $segments[] = [
                'from' => (string) data_get($segment, 'origin.iata_code', ''),
                'from_name' => (string) data_get($segment, 'origin.name', ''),
                'from_terminal' => data_get($segment, 'origin_terminal'),
                'to' => (string) data_get($segment, 'destination.iata_code', ''),
                'to_name' => (string) data_get($segment, 'destination.name', ''),
                'to_terminal' => data_get($segment, 'destination_terminal'),
                'departure' => $this->time(data_get($segment, 'departing_at')),
                'arrival' => $this->time(data_get($segment, 'arriving_at')),
                'duration' => $this->minutes(data_get($segment, 'duration')),
                'carrier' => $carrier,
                'flight' => trim(data_get($segment, 'marketing_carrier.iata_code', '').' '.data_get($segment, 'marketing_carrier_flight_number', '')),
                'operated_by' => $operator && $operator !== $carrier ? (string) $operator : null,
                'aircraft' => data_get($segment, 'aircraft.name'),
                'layover' => null,
            ];
        }

        return $this->sliceFromSegments(
            $segments,
            $index,
            $this->minutes($slice['duration'] ?? null),
            $slice['fare_brand_name'] ?? null,
            (string) (data_get($slice, 'origin.city_name') ?: data_get($slice, 'origin.name', '')),
            (string) (data_get($slice, 'destination.city_name') ?: data_get($slice, 'destination.name', '')),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $segments
     */
    private function sliceFromSegments(array $segments, int $index, ?int $duration, ?string $fareBrand, ?string $fromCity, ?string $toCity): ?array
    {
        if ($segments === []) {
            return null;
        }

        // Both times of a layover are local to the same airport.
        for ($i = 0; $i < count($segments) - 1; $i++) {
            if ($segments[$i]['arrival'] && $segments[$i + 1]['departure']) {
                $segments[$i]['layover'] = (int) $segments[$i]['arrival']->diffInMinutes($segments[$i + 1]['departure']);
            }
        }

        $first = $segments[0];
        $last = $segments[count($segments) - 1];

        return [
            'label' => $index === 0 ? 'Outbound' : 'Return',
            'from' => $first['from'],
            'from_city' => $fromCity ?: $first['from'],
            'to' => $last['to'],
            'to_city' => $toCity ?: $last['to'],
            'departure' => $first['departure'],
            'arrival' => $last['arrival'],
            'day_offset' => $first['departure'] && $last['arrival']
                ? (int) round($first['departure']->startOfDay()->diffInDays($last['arrival']->startOfDay()))
                : 0,
            'duration' => $duration,
            'stops' => count($segments) - 1,
            'via' => array_column(array_slice($segments, 0, -1), 'to'),
            'fare_brand' => $fareBrand,
            'segments' => $segments,
        ];
    }

    /** The smallest allowance across all flights for one traveller, or null if not supplied. */
    private function bags(array $offer, string $type): ?int
    {
        $allowances = [];
        foreach ($offer['slices'] ?? [] as $slice) {
            foreach ($slice['segments'] ?? [] as $segment) {
                $baggages = data_get($segment, 'passengers.0.baggages');
                if (! is_array($baggages)) {
                    return null;
                }
                $allowances[] = (int) array_sum(array_column(
                    array_filter($baggages, fn (array $bag): bool => ($bag['type'] ?? '') === $type),
                    'quantity',
                ));
            }
        }

        return $allowances !== [] ? min($allowances) : null;
    }

    private function condition(array $offer, string $key): ?array
    {
        $condition = data_get($offer, 'conditions.'.$key);
        if (! is_array($condition) || ! isset($condition['allowed'])) {
            return null;
        }
        $penalty = $condition['penalty_amount'] ?? null;

        return [
            'allowed' => (bool) $condition['allowed'],
            'penalty' => is_numeric($penalty) ? (float) $penalty : null,
            'currency' => (string) ($condition['penalty_currency'] ?? ''),
        ];
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** Reads an ISO 8601 duration such as P1DT2H30M as minutes. */
    private function minutes(mixed $value): ?int
    {
        if (is_numeric($value)) {
            return max(0, (int) round((float) $value));
        }
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $interval = new DateInterval($value);
        } catch (Throwable) {
            return null;
        }

        return $interval->d * 1440 + $interval->h * 60 + $interval->i;
    }
}
