<?php

namespace App\Services;

use App\Models\LegacyUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LegacyManualQuoteService
{
    public function __construct(private readonly BookingQuoteService $quotes)
    {
    }

    public function quoteTour(LegacyUser $customer, array $input): array
    {
        $this->assertCustomer($customer);
        $built = $this->buildTour($input);
        $token = $this->quotes->issue('tours', (string) $customer->user_id, [
            'record' => $built['record'],
            'request' => $input,
            'pricing' => $built['pricing'],
        ]);

        return ['quote_token' => $token, 'quote' => $built['pricing'] + [
            'module' => 'tours',
            'item_name' => $built['record']['tours_name'],
            'item_id' => $built['record']['tours_id'],
            'date' => $input['date'],
        ]];
    }

    public function quoteCar(LegacyUser $customer, array $input): array
    {
        $this->assertCustomer($customer);
        $built = $this->buildCar($input);
        $token = $this->quotes->issue('cars', (string) $customer->user_id, [
            'record' => $built['record'],
            'request' => $input,
            'pricing' => $built['pricing'],
        ]);

        return ['quote_token' => $token, 'quote' => $built['pricing'] + [
            'module' => 'cars',
            'item_name' => $built['record']['cars_name'],
            'item_id' => $built['record']['car_id'],
            'date' => $input['date'],
        ]];
    }

    public function revalidate(string $module, array $quote): array
    {
        $request = $quote['request'] ?? null;
        if (! is_array($request)) {
            throw new InvalidArgumentException('This booking quote cannot be revalidated. Please request a fresh quote.');
        }

        $fresh = match ($module) {
            'tours' => $this->buildTour($request),
            'cars' => $this->buildCar($request),
            'flights' => $this->buildFlight($request),
            default => throw new InvalidArgumentException('Unsupported quote module.'),
        };

        foreach (['actual_price', 'price_markup', 'currency_original', 'currency_markup', 'supplier'] as $field) {
            if ((string) ($quote['record'][$field] ?? '') !== (string) ($fresh['record'][$field] ?? '')) {
                throw new InvalidArgumentException('The price or availability details have changed. Please request a fresh quote.');
            }
        }

        if (in_array($module, ['flights', 'cars'], true)) {
            foreach (['routes', 'booking_data'] as $field) {
                if (json_encode($quote['record'][$field] ?? null) !== json_encode($fresh['record'][$field] ?? null)) {
                    throw new InvalidArgumentException('The selected flight details have changed. Please request a fresh quote.');
                }
            }
        }

        return [
            'record' => $fresh['record'],
            'request' => $request,
            'pricing' => $fresh['pricing'],
        ];
    }

    private function buildTour(array $input): array
    {
        $date = $this->date($input['date'] ?? null);
        $adults = $this->count($input, 'adults', 1, 30);
        $children = $this->count($input, 'childs', 0, 30);
        $infants = $this->count($input, 'infants', 0, 20);
        $currency = $this->currency((string) ($input['currency'] ?? ''));

        if (strtolower((string) ($input['supplier'] ?? 'tours')) !== 'tours') {
            throw new InvalidArgumentException('This tour supplier does not yet support verified Laravel quotes.');
        }

        $module = DB::table('modules')
            ->where('name', 'tours')->where('type', 'tours')->where('status', '1')->first(['id']);
        if (! $module) {
            throw new InvalidArgumentException('Tours are currently unavailable.');
        }

        $tour = DB::table('tours')->where('id', (int) ($input['tour_id'] ?? 0))
            ->where('status', '1')->first();
        if (! $tour) {
            throw new InvalidArgumentException('The selected tour is no longer available.');
        }

        $this->assertParty($adults, $children, $infants, $tour);
        $location = DB::table('locations')->where('city', $tour->location)->value('id');
        $defaultCurrency = DB::table('currencies')->where('status', '1')->where('default', '1')->first(['name', 'rate']);
        if (! $defaultCurrency) {
            throw new InvalidArgumentException('The default currency is not configured.');
        }

        // Legacy tour prices are denominated in the platform default currency.
        $actual = $this->convert(
            ($adults * (float) $tour->tour_adult_price) + ($children * (float) $tour->tour_child_price),
            (float) $defaultCurrency->rate,
            (float) $currency->rate,
        );
        $markup = $this->markup('tours', (string) $module->id, $date, $location === null ? null : (string) $location);
        $total = round($actual * (1 + ($markup['percentage'] / 100)), 2);

        $type = $tour->tour_type
            ? DB::table('tours_types')->where('id', $tour->tour_type)->value('name')
            : null;
        $record = [
            'tours_id' => (int) $tour->id,
            'price_markup' => $total,
            'actual_price' => $actual,
            'currency_original' => $currency->name,
            'currency_markup' => $currency->name,
            'supplier' => 'tours',
            'tours_name' => (string) $tour->name,
            'tour_type' => (string) ($type ?: 'Tour'),
            'tour_img' => (string) ($tour->img ?: ''),
            'tour_location' => (string) ($tour->location ?: ''),
            'tour_latitude' => (string) ($tour->tour_latitude ?: ''),
            'tour_longitude' => (string) ($tour->tour_longitude ?: ''),
            'tour_stars' => (string) ($tour->stars ?? $tour->rating ?? 0),
            'module_type' => 'tours',
            'redirect' => '',
            'adults' => $adults,
            'childs' => $children,
            'infants' => $infants,
            'booking_data' => [
                'source' => 'legacy_manual_tours',
                'tour_id' => (int) $tour->id,
                'date' => $date->toDateString(),
                'currency' => $currency->name,
                'party' => ['adults' => $adults, 'children' => $children, 'infants' => $infants],
                'unit_prices_default_currency' => [
                    'adult' => (float) $tour->tour_adult_price,
                    'child' => (float) $tour->tour_child_price,
                ],
                'markup_percentage' => $markup['percentage'],
            ],
        ];

        return ['record' => $record, 'pricing' => [
            'actual_price' => $actual,
            'price_markup' => $total,
            'currency' => $currency->name,
            'markup_percentage' => $markup['percentage'],
            'adults' => $adults,
            'children' => $children,
            'infants' => $infants,
        ]];
    }

    private function buildCar(array $input): array
    {
        $date = $this->date($input['date'] ?? null);
        $returnDate = $this->date($input['return_date'] ?? $input['date'] ?? null);
        if (! $returnDate->isAfter($date)) {
            throw new InvalidArgumentException('The car return date must be after the pickup date.');
        }
        $rentalDays = (int) $date->diffInDays($returnDate);
        $adults = $this->count($input, 'adults', 1, 30);
        $children = $this->count($input, 'childs', 0, 30);
        $currency = $this->currency((string) ($input['currency'] ?? ''));

        $module = DB::table('modules')
            ->where('name', 'cars')->where('type', 'cars')->where('status', '1')->first(['id']);
        if (! $module) {
            throw new InvalidArgumentException('Car rentals are currently unavailable.');
        }

        $car = DB::table('cars')->where('id', (int) ($input['car_id'] ?? 0))
            ->where('airport_code', (string) ($input['from_airport'] ?? ''))
            ->where('status', '1')->first();
        if (! $car) {
            throw new InvalidArgumentException('The selected car is no longer available at this pickup location.');
        }

        $passengers = $adults + $children;
        if ($car->car_passengers !== null && $passengers > (int) $car->car_passengers) {
            throw new InvalidArgumentException('The selected car does not have enough passenger capacity.');
        }

        $sourceCurrency = $this->currency((string) $car->currency);
        $actual = $this->convert((float) $car->price, (float) $sourceCurrency->rate, (float) $currency->rate);
        $markup = $this->markup('cars', (string) $module->id, $date, (string) ($car->car_city ?? ''));
        $total = round($actual * (1 + ($markup['percentage'] / 100)), 2);

        $record = [
            'car_id' => (int) $car->id,
            'price_markup' => $total,
            'actual_price' => $actual,
            'currency_original' => $currency->name,
            'currency_markup' => $currency->name,
            'supplier' => 'cars',
            'cars_name' => (string) $car->name,
            'car_img' => (string) ($car->img ?: ''),
            'car_location' => (string) ($car->airport_code ?: $car->car_city ?: ''),
            'car_stars' => (string) ($car->stars ?? $car->rating ?? 0),
            'module_type' => 'cars',
            'redirect' => '',
            'adults' => $adults,
            'childs' => $children,
            'infants' => 0,
            'booking_data' => [
                'source' => 'legacy_manual_cars',
                'car_id' => (int) $car->id,
                'pickup_location' => (string) $car->airport_code,
                'date' => $date->toDateString(),
                'pickup_date' => $date->toDateString(),
                'return_date' => $returnDate->toDateString(),
                'rental_days' => $rentalDays,
                'price_basis' => 'catalogue_rate_total',
                'source_currency' => $sourceCurrency->name,
                'currency' => $currency->name,
                'party' => ['adults' => $adults, 'children' => $children],
                'source_price' => (float) $car->price,
                'markup_percentage' => $markup['percentage'],
            ],
        ];

        return ['record' => $record, 'pricing' => [
            'actual_price' => $actual,
            'price_markup' => $total,
            'currency' => $currency->name,
            'markup_percentage' => $markup['percentage'],
            'adults' => $adults,
            'children' => $children,
            'pickup_date' => $date->toDateString(),
            'return_date' => $returnDate->toDateString(),
            'rental_days' => $rentalDays,
            'price_basis' => 'catalogue_rate_total',
        ]];
    }

    private function markup(string $type, string $moduleId, CarbonImmutable $date, ?string $location): array
    {
        $rows = DB::table('markups')
            ->where('type', $type)
            ->where('module_id', $moduleId)
            ->where('status', '1')
            ->whereNull('user_id')
            ->orderBy('id')
            ->get();

        $selected = null;
        foreach ($rows as $row) {
            $locationMatches = $location !== null && $location !== '' && (string) $row->location === $location;
            $dateMatches = $row->from_date && $row->to_date
                && $date->betweenIncluded(CarbonImmutable::parse($row->from_date), CarbonImmutable::parse($row->to_date));
            if ($locationMatches || $dateMatches) {
                $selected = $row;
                break;
            }
        }

        $selected ??= $rows->first();
        $percentage = $selected
            ? (float) ($selected->b2c_markup !== null && $selected->b2c_markup !== '' ? $selected->b2c_markup : ($selected->user_markup ?? 0))
            : 0.0;

        return ['percentage' => max(0, $percentage)];
    }

    private function currency(string $code): object
    {
        if (! preg_match('/^[A-Z]{3}$/', strtoupper($code))) {
            throw new InvalidArgumentException('Select a valid three-letter currency code.');
        }

        $currency = DB::table('currencies')->where('name', strtoupper($code))
            ->where('status', '1')->first(['name', 'rate']);
        if (! $currency || ! is_numeric($currency->rate) || (float) $currency->rate <= 0) {
            throw new InvalidArgumentException('The selected currency is unavailable.');
        }

        return $currency;
    }

    private function convert(float $amount, float $sourceRate, float $targetRate): float
    {
        if ($sourceRate <= 0 || $targetRate <= 0) {
            throw new InvalidArgumentException('Currency conversion rates are invalid.');
        }

        return round(($amount / $sourceRate) * $targetRate, 2);
    }

    private function date(mixed $value): CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->toDateString() !== (string) $value || $date->isBefore(CarbonImmutable::today())) {
            throw new InvalidArgumentException('Select a valid booking date that is today or later.');
        }

        return $date;
    }

    private function count(array $input, string $field, int $minimum, int $maximum): int
    {
        $value = filter_var($input[$field] ?? ($field === 'childs' || $field === 'infants' ? 0 : null), FILTER_VALIDATE_INT);
        if ($value === false || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException('The selected passenger counts are invalid.');
        }

        return $value;
    }

    private function assertParty(int $adults, int $children, int $infants, object $tour): void
    {
        if ($adults > (int) $tour->tour_max_adults || $children > (int) $tour->tour_max_child || $infants > (int) $tour->tour_max_infant) {
            throw new InvalidArgumentException('The selected tour does not have capacity for this party.');
        }
        if (($children > 0 && (int) $tour->child_status !== 1) || ($infants > 0 && (int) $tour->infant_status !== 1)) {
            throw new InvalidArgumentException('The selected tour does not accept the requested child or infant category.');
        }
        if ((int) $tour->adult_status !== 1) {
            throw new InvalidArgumentException('The selected tour is not accepting adult bookings.');
        }
    }

    private function assertCustomer(LegacyUser $customer): void
    {
        if ((string) $customer->status !== '1' || $customer->user_type !== 'Customer' || ! $customer->user_id) {
            throw new InvalidArgumentException('An active customer account is required to request a booking quote.');
        }
    }

    public function quoteFlight(LegacyUser $customer, array $input): array
    {
        $this->assertCustomer($customer);
        $built = $this->buildFlight($input);
        $token = $this->quotes->issue('flights', (string) $customer->user_id, [
            'record' => $built['record'],
            'request' => $input,
            'pricing' => $built['pricing'],
        ]);

        return ['quote_token' => $token, 'quote' => $built['pricing'] + [
            'module' => 'flights',
            'item_name' => $built['record']['routes']['segments'][0]['airline'] ?? 'Flight',
            'item_id' => $built['record']['routes']['segments'][0]['flight_id'],
            'date' => $input['departure_date'],
            'return_date' => ($input['trip_type'] ?? 'oneway') === 'round' ? $input['return_date'] : null,
            'return_flight_id' => ($input['trip_type'] ?? 'oneway') === 'round' ? (int) $input['return_flight_id'] : null,
        ]];
    }

    private function buildFlight(array $input): array
    {
        $tripType = (string) ($input['trip_type'] ?? 'oneway');
        if ($tripType !== 'round') {
            return $this->buildOneWayFlight($input);
        }

        $outboundDate = $this->date($input['departure_date'] ?? null);
        $returnDate = $this->date($input['return_date'] ?? null);
        if (! $returnDate->isAfter($outboundDate)) {
            throw new InvalidArgumentException('The return date must be after the departure date.');
        }

        $outboundInput = $input;
        $outboundInput['trip_type'] = 'oneway';
        $returnInput = $input;
        $returnInput['flight_id'] = $input['return_flight_id'] ?? null;
        $returnInput['departure_date'] = $input['return_date'] ?? null;
        $returnInput['origin'] = $input['destination'] ?? null;
        $returnInput['destination'] = $input['origin'] ?? null;
        $returnInput['trip_type'] = 'oneway';

        $outbound = $this->buildOneWayFlight($outboundInput);
        $inbound = $this->buildOneWayFlight($returnInput);
        $outboundRecord = $outbound['record'];
        $inboundRecord = $inbound['record'];
        $actual = round($outbound['pricing']['actual_price'] + $inbound['pricing']['actual_price'], 2);
        $total = round($outbound['pricing']['price_markup'] + $inbound['pricing']['price_markup'], 2);
        $effectiveMarkup = $actual > 0 ? round((($total / $actual) - 1) * 100, 2) : 0.0;

        $record = $outboundRecord;
        $record['flight_type'] = 'round';
        $record['price_original'] = $actual;
        $record['price_markup'] = $total;
        $record['actual_price'] = $actual;
        $record['routes']['segments'] = array_merge(
            $outboundRecord['routes']['segments'],
            $inboundRecord['routes']['segments'],
        );
        $record['booking_data'] = [
            'source' => 'legacy_manual_flights',
            'flight_ids' => [
                (int) $outboundRecord['booking_data']['flight_ids'][0],
                (int) $inboundRecord['booking_data']['flight_ids'][0],
            ],
            'currency' => $outboundRecord['booking_data']['currency'],
            'departure_date' => $outboundRecord['booking_data']['departure_date'],
            'return_date' => $inboundRecord['booking_data']['departure_date'],
            'passengers' => $outboundRecord['booking_data']['passengers'],
            'legs' => [
                'outbound' => [
                    'unit_prices' => $outboundRecord['booking_data']['unit_prices'],
                    'markup_percentage' => $outboundRecord['booking_data']['markup_percentage'],
                    'actual_price' => $outbound['pricing']['actual_price'],
                    'price_markup' => $outbound['pricing']['price_markup'],
                ],
                'return' => [
                    'unit_prices' => $inboundRecord['booking_data']['unit_prices'],
                    'markup_percentage' => $inboundRecord['booking_data']['markup_percentage'],
                    'actual_price' => $inbound['pricing']['actual_price'],
                    'price_markup' => $inbound['pricing']['price_markup'],
                ],
            ],
        ];

        return ['record' => $record, 'pricing' => [
            'actual_price' => $actual,
            'price_markup' => $total,
            'currency' => $record['currency_markup'],
            'markup_percentage' => $effectiveMarkup,
            'adults' => $record['adults'],
            'children' => $record['childs'],
            'infants' => $record['infants'],
            'trip_type' => 'round',
        ]];
    }

    private function buildOneWayFlight(array $input): array
    {
        $date = $this->date($input['departure_date'] ?? null);
        $adults = $this->count($input, 'adults', 1, 9);
        $children = $this->count($input, 'childs', 0, 9);
        $infants = $this->count($input, 'infants', 0, 9);
        if ($adults + $children + $infants > 9 || $infants > $adults) {
            throw new InvalidArgumentException('The selected passenger combination is invalid.');
        }

        $currency = $this->currency((string) ($input['currency'] ?? ''));
        $module = DB::table('modules')
            ->where('name', 'flights')->where('type', 'flights')->where('status', '1')->first(['id']);
        if (! $module) {
            throw new InvalidArgumentException('Flights are currently unavailable.');
        }

        $flight = DB::table('flights')->where('id', (int) ($input['flight_id'] ?? 0))
            ->where('status', '1')
            ->where('from_airport', strtoupper((string) ($input['origin'] ?? '')))
            ->where('to_airport', strtoupper((string) ($input['destination'] ?? '')))
            ->first();
        if (! $flight) {
            throw new InvalidArgumentException('The selected manual flight is no longer available for this route.');
        }

        $defaultCurrency = DB::table('currencies')->where('status', '1')->where('default', '1')->first(['name', 'rate']);
        if (! $defaultCurrency || (float) $defaultCurrency->rate <= 0) {
            throw new InvalidArgumentException('The default currency is not configured.');
        }

        $requestedClass = (string) ($input['class_type'] ?? $flight->type);
        if ($requestedClass !== (string) $flight->type) {
            throw new InvalidArgumentException('The selected manual flight is not available in the requested cabin class.');
        }

        $adult = $this->convert((float) $flight->adult_seat_price, (float) $defaultCurrency->rate, (float) $currency->rate);
        $child = $this->convert((float) $flight->child_seat_price, (float) $defaultCurrency->rate, (float) $currency->rate);
        $infant = $this->convert((float) $flight->infant_seat_price, (float) $defaultCurrency->rate, (float) $currency->rate);
        $actual = round(($adult * $adults) + ($child * $children) + ($infant * $infants), 2);

        $originId = DB::table('flights_airports')->where('code', strtoupper((string) $input['origin']))->value('id');
        $destinationId = DB::table('flights_airports')->where('code', strtoupper((string) $input['destination']))->value('id');
        $markup = DB::table('markups')->where('type', 'flights')->where('module_id', (string) $module->id)
            ->where('status', '1')->whereNull('user_id')->orderBy('id')->get();
        $selected = $markup->first(function ($row) use ($originId, $destinationId, $date) {
            $routeMatches = $originId !== null && $destinationId !== null
                && (string) $row->origin === (string) $originId
                && (string) $row->destination === (string) $destinationId;
            $dateMatches = $row->from_date && $row->to_date
                && $date->betweenIncluded(CarbonImmutable::parse($row->from_date), CarbonImmutable::parse($row->to_date));
            return $routeMatches || $dateMatches;
        }) ?? $markup->first();
        $percentage = max(0, (float) ($selected->b2c_markup ?? $selected->user_markup ?? 0));
        $total = round($actual * (1 + ($percentage / 100)), 2);

        $airline = DB::table('flights_airlines')->where('iata', $flight->airline)->value('name') ?: (string) $flight->airline;
        $stops = DB::table('flights_routes')->where('flights_id', $flight->id)->orderBy('route_id')->get();
        $segments = [];
        $previousAirport = (string) $flight->from_airport;
        foreach ($stops as $stop) {
            $segments[] = [
                'departure_code' => $previousAirport,
                'arrival_code' => (string) $stop->from_airport,
                'departure_time' => (string) $stop->departure_time,
                'arrival_time' => (string) $stop->arrival_time,
                'duration' => (int) $stop->duration,
                'connection' => true,
            ];
            $previousAirport = (string) $stop->from_airport;
        }
        $segments[] = [
            'departure_code' => $previousAirport,
            'arrival_code' => (string) $flight->to_airport,
            'departure_time' => (string) $flight->departure_time,
            'arrival_time' => (string) $flight->arrival_time,
            'duration' => (string) $flight->duration,
            'connection' => false,
        ];

        $record = [
            'flight_type' => 'oneway',
            'price_original' => $actual,
            'price_markup' => $total,
            'actual_price' => $actual,
            'currency_original' => $currency->name,
            'currency_markup' => $currency->name,
            'supplier' => 'flights',
            'adults' => $adults,
            'childs' => $children,
            'infants' => $infants,
            'routes' => [
                'segments' => [[
                    'flight_id' => (int) $flight->id,
                    'airline' => $airline,
                    'class' => $requestedClass,
                    'baggage' => (string) $flight->baggage,
                    'cabin_baggage' => (string) $flight->cabin_baggage,
                    'departure_date' => $date->toDateString(),
                    'origin' => (string) $flight->from_airport,
                    'destination' => (string) $flight->to_airport,
                    'refundable' => (string) $flight->refundable,
                    'legs' => $segments,
                ]],
            ],
            'booking_data' => [
                'source' => 'legacy_manual_flights',
                'flight_ids' => [(int) $flight->id],
                'currency' => $currency->name,
                'departure_date' => $date->toDateString(),
                'passengers' => ['adults' => $adults, 'children' => $children, 'infants' => $infants],
                'unit_prices' => ['adult' => $adult, 'child' => $child, 'infant' => $infant],
                'markup_percentage' => $percentage,
            ],
        ];

        return ['record' => $record, 'pricing' => [
            'actual_price' => $actual, 'price_markup' => $total,
            'currency' => $currency->name, 'markup_percentage' => $percentage,
            'adults' => $adults, 'children' => $children, 'infants' => $infants,
        ]];
    }

}
