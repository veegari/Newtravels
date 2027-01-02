<?php

namespace App\Http\Controllers;

use App\Services\AvailabilityFeeds;
use App\Services\FlightSuppliers\DuffelClient;
use App\Services\FlightSuppliers\FlightOfferPresenter;
use App\Services\FlightSuppliers\FlightOtaClient;
use App\Services\FlightSuppliers\NuiteeClient;
use App\Services\FlightSuppliers\NuiteeFlightSupplier;
use App\Services\HouseCatalogue;
use App\Services\VacationRentalCatalogue;
use Carbon\CarbonImmutable;
use Throwable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TravelSearchController extends \Illuminate\Routing\Controller
{
    public function __invoke(string $module, Request $request): View
    {
        abort_unless(in_array($module, ['flights', 'hotels', 'vacation-rentals', 'tours', 'cars'], true), 404);

        return match ($module) {
            'hotels' => $this->hotels($request),
            'vacation-rentals' => $this->vacationRentals($request),
            'tours' => $this->tours($request),
            'cars' => $this->cars($request),
            default => $this->flights($request),
        };
    }


    /**
     * Public autocomplete proxy for city and airport suggestions.
     * Duffel credentials remain server-side; supplier booking activation is not required.
     */
    public function placeSuggestions(Request $request)
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        try {
            $places = app(DuffelClient::class)->placeSuggestions(trim($validated['query']));

            return response()->json([
                'places' => collect($places)->filter(fn ($place) => ! empty($place['iata_code']))
                    ->take(8)->map(fn ($place) => [
                        'type' => $place['type'] ?? 'airport',
                        'iata_code' => strtoupper((string) $place['iata_code']),
                        'name' => $place['name'] ?? '',
                        'city_name' => $place['city_name'] ?? ($place['name'] ?? ''),
                        'country_code' => $place['iata_country_code'] ?? '',
                    ])->values(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['places' => [], 'message' => 'Airport suggestions are temporarily unavailable.'], 503);
        }
    }

    /**
     * Public, read-only sandbox flight search for reviewing the customer results UI.
     * Duffel is searched through its test-token-only client method, and FlightOTA is
     * added when its sandbox credentials are saved; no order or booking endpoint is called.
     */
    private function flights(Request $request): View
    {
        $criteria = $request->validate([
            'origin' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'destination' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/', 'different:origin'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'return_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:departure_date'],
            'travellers' => ['nullable', 'integer', 'min:1', 'max:9'],
            'cabin' => ['nullable', 'in:economy,premium_economy,business,first'],
            'trip_type' => ['nullable', 'in:one_way,round_trip'],
        ]);

        $criteria['travellers'] = (int) ($criteria['travellers'] ?? 1);
        $criteria['cabin'] = $criteria['cabin'] ?? 'economy';
        $slices = [[
            'origin' => strtoupper($criteria['origin']),
            'destination' => strtoupper($criteria['destination']),
            'departure_date' => $criteria['departure_date'],
        ]];
        if (!empty($criteria['return_date'])) {
            $slices[] = [
                'origin' => strtoupper($criteria['destination']),
                'destination' => strtoupper($criteria['origin']),
                'departure_date' => $criteria['return_date'],
            ];
        }

        $presenter = app(FlightOfferPresenter::class);
        $flights = [];
        $searched = 0;
        $warnings = [];

        // Public customer results must never mix sandbox/test inventory.
        // Duffel and FlightOTA sandbox searches remain available only in Admin
        // supplier certification; Nuitee public search below uses its selected
        // environment and the matching encrypted API key.

        // Nuitee uses the environment selected in Admin > Suppliers. Public
        // search remains read-only: this enables live Production offers, not booking.
        $nuiteeClient = app(NuiteeClient::class);
        $nuiteeIntegration = DB::table('supplier_integrations')->where('provider', 'nuitee')->first();
        if ($nuiteeIntegration && (bool) $nuiteeIntegration->enabled) {
            $nuiteeEnvironment = (string) ($nuiteeIntegration->environment ?? 'sandbox');
            $isNuiteeProduction = $nuiteeEnvironment === 'production';
            $nuiteeConfigured = $isNuiteeProduction
                ? $nuiteeClient->productionConfigured()
                : $nuiteeClient->sandboxConfigured();

            if ($nuiteeConfigured) {
                $searched++;
                try {
                    $response = app(NuiteeFlightSupplier::class)->search([
                        'origin' => strtoupper($criteria['origin']),
                        'destination' => strtoupper($criteria['destination']),
                        'departure_date' => $criteria['departure_date'],
                        'return_date' => $criteria['return_date'] ?? null,
                        'adults' => $criteria['travellers'],
                        'children' => 0,
                        'infants' => 0,
                        'cabin_class' => $criteria['cabin'],
                        'currency' => 'USD',
                        'country' => 'TZ',
                        'test_mode' => ! $isNuiteeProduction,
                    ]);
                    $nuiteeOffers = collect($response['data'] ?? [])->flatMap(function (array $batch): array {
                        return collect($batch['journeys'] ?? [])->flatMap(function (array $journey): array {
                            return collect($journey['offers'] ?? [])->map(function (array $offer) use ($journey): array {
                                $offer['_journey'] = $journey;
                                return $offer;
                            })->all();
                        })->all();
                    })->all();
                    $nuiteeFlights = $presenter->normalise($nuiteeOffers, 'nuitee');
                    foreach ($nuiteeFlights as &$nuiteeFlight) {
                        $nuiteeFlight['checkout_token'] = \Illuminate\Support\Facades\Crypt::encryptString(json_encode([
                            'offer_id' => $nuiteeFlight['id'],
                            'session_id' => $response['session_id'] ?? null,
                            'expires_at' => now()->addMinutes(15)->timestamp,
                            'original_amount' => $nuiteeFlight['amount'],
                            'original_currency' => $nuiteeFlight['currency'],
                            'travellers' => $criteria['travellers'],
                            'flight' => [
                                'airline' => $nuiteeFlight['airline'],
                                'airline_code' => $nuiteeFlight['airline_code'] ?? null,
                                'logo' => $nuiteeFlight['logo'] ?? null,
                                'currency' => $nuiteeFlight['currency'],
                                'amount' => $nuiteeFlight['amount'],
                                'slices' => array_map(fn (array $slice): array => [
                                    'label' => $slice['label'],
                                    'from' => $slice['from'],
                                    'to' => $slice['to'],
                                    'departure' => $slice['departure']?->format(DATE_ATOM),
                                    'arrival' => $slice['arrival']?->format(DATE_ATOM),
                                    // Shown on the checkout ticket; older tokens without them still work.
                                    'duration' => $slice['duration'] ?? null,
                                    'stops' => $slice['stops'] ?? null,
                                ], $nuiteeFlight['slices']),
                            ],
                        ], JSON_THROW_ON_ERROR));
                    }
                    unset($nuiteeFlight);
                    $flights = array_merge($flights, $nuiteeFlights);
                } catch (Throwable $exception) {
                    report($exception);
                    // Keep the exact supplier failure available to staff in Admin > Suppliers.
                    // Do not expose raw supplier responses to public customers.
                    DB::table('supplier_integrations')->where('provider', 'nuitee')->update([
                        'last_error' => mb_substr($exception->getMessage(), 0, 2000),
                        'last_tested_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $warnings[] = $isNuiteeProduction
                        ? 'Nuitee Production search failed. Check the recorded supplier error in Admin > Suppliers.'
                        : 'Nuitee Sandbox search failed. Check the recorded supplier error in Admin > Suppliers.';
                }
            } else {
                $warnings[] = $isNuiteeProduction
                    ? 'Nuitee is activated in Production, but its Production API key is missing. Save the Production key in Admin > Suppliers.'
                    : 'Nuitee is activated, but its Sandbox API key is missing. Select Sandbox and save its key in Admin > Suppliers.';
            }
        }

        return view('travel.flights', [
            'criteria' => $criteria,
            'flights' => collect($presenter->rank($flights)),
            'failed' => count($warnings) === $searched,
            'warnings' => $warnings,
        ]);
    }

    private function tours(Request $request): View
    {
        $criteria = $request->validate([
            'destination' => ['required', 'string', 'max:150'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'adults' => ['required', 'integer', 'min:1', 'max:30'],
            'children' => ['nullable', 'integer', 'min:0', 'max:30'],
        ]);
        $module = DB::table('modules')->where('name', 'tours')->where('type', 'tours')->where('status', '1')->exists();
        $results = $module ? DB::table('tours')
            ->where('status', '1')->where('tour_status', 'Yes')
            ->where(function ($query) use ($criteria): void {
                $term = '%'.trim($criteria['destination']).'%';
                $query->where('location', 'like', $term)->orWhere('name', 'like', $term);
            })
            ->orderByDesc('tour_is_featured')->orderBy('tour_order')->limit(60)->get() : collect();

        $currency = DB::table('currencies')->where('status', '1')->where('default', '1')->value('name') ?? 'USD';

        return view('travel.search', [
            'module' => 'tours', 'criteria' => $criteria, 'results' => $results,
            'currency' => $currency, 'notice' => null,
        ]);
    }

    private function cars(Request $request): View
    {
        $criteria = $request->validate([
            'pickup_location' => ['required', 'string', 'max:150'],
            'pickup_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'return_date' => ['required', 'date_format:Y-m-d', 'after:pickup_date'],
            'pickup_time' => ['nullable', 'date_format:H:i'],
            'passengers' => ['required', 'integer', 'min:1', 'max:30'],
        ]);
        $module = DB::table('modules')->where('name', 'cars')->where('type', 'cars')->where('status', '1')->exists();
        $results = $module ? DB::table('cars')
            ->where('status', '1')->where('car_status', 'Yes')
            ->where(function ($query) use ($criteria): void {
                $term = '%'.trim($criteria['pickup_location']).'%';
                $query->where('airport_code', 'like', $term)->orWhere('car_city', 'like', $term)
                    ->orWhere('car_city_address', 'like', $term)->orWhere('car_country', 'like', $term);
            })
            ->where(function ($query) use ($criteria): void {
                $query->whereNull('car_passengers')->orWhere('car_passengers', '>=', (int) $criteria['passengers']);
            })
            ->orderByDesc('featured')->orderBy('car_order')->limit(60)->get() : collect();

        return view('travel.search', [
            'module' => 'cars', 'criteria' => $criteria, 'results' => $results,
            'currency' => null, 'notice' => null,
        ]);
    }

    /** Houses for rent or for sale. Only the purpose is needed; every other filter narrows the list. */
    private function houses(Request $request): View
    {
        $rules = [
            'purpose' => ['nullable', 'in:rent,sale'],
            'destination' => ['nullable', 'string', 'max:150'],
            'property_type' => ['nullable', 'in:'.implode(',', HouseCatalogue::KINDS)],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:10'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
        ];
        if ($request->filled('min_price')) {
            $rules['max_price'][] = 'gte:min_price';
        }
        $criteria = $request->validate($rules);
        $criteria['purpose'] = $criteria['purpose'] ?? 'rent';
        $criteria['destination'] = trim((string) ($criteria['destination'] ?? ''));
        $criteria['bedrooms'] = (int) ($criteria['bedrooms'] ?? 0);

        return view('travel.houses', [
            'criteria' => $criteria,
            'houses' => HouseCatalogue::search($criteria),
            'ready' => HouseCatalogue::ready(),
        ]);
    }

    /**
     * Vacation rentals (bnb): hotel records that carry nightly-rate details. Dates only
     * apply each listing's minimum and maximum stay because rentals have no booking
     * calendar yet; availability is confirmed when booking opens.
     */
    private function vacationRentals(Request $request): View
    {
        $criteria = $request->validate([
            'destination' => ['required', 'string', 'max:150'],
            'checkin' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'checkout' => ['required', 'date_format:Y-m-d', 'after:checkin'],
            'adults' => ['required', 'integer', 'min:1', 'max:30'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:10'],
        ]);
        $criteria['children'] = (int) ($criteria['children'] ?? 0);
        $criteria['bedrooms'] = (int) ($criteria['bedrooms'] ?? 0);

        return view('travel.vacation-rentals', [
            'criteria' => $criteria,
            'rentals' => VacationRentalCatalogue::search($criteria),
            'ready' => VacationRentalCatalogue::ready(),
        ]);
    }

    private function hotels(Request $request): View
    {
        $criteria = $request->validate([
            'destination' => ['required', 'string', 'max:150'],
            'checkin' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'checkout' => ['required', 'date_format:Y-m-d', 'after:checkin'],
            'rooms' => ['required', 'integer', 'min:1', 'max:10'],
            'adults' => ['required', 'integer', 'min:1', 'max:30'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
        ]);

        $module = DB::table('modules')->where('name', 'hotels')->where('type', 'hotels')->where('status', '1')->first(['id']);
        $currency = DB::table('currencies')->where('status', '1')->where('default', '1')->first(['name', 'rate']);
        $results = collect();
        $notice = null;

        if ($module && $currency && (int) ($criteria['children'] ?? 0) === 0) {
            $city = trim($criteria['destination']);
            // Vacation rentals (bnb) share the hotel tables but are searched on their own tab.
            $hotels = VacationRentalCatalogue::withoutRentals(DB::table('hotels')
                ->join('locations', 'locations.city', '=', 'hotels.location')
                ->where('hotels.status', '1')
                ->where(function ($query) use ($city): void {
                    $term = '%'.$city.'%';
                    $query->where('locations.city', 'like', $term)->orWhere('locations.country', 'like', $term)
                        ->orWhere('hotels.name', 'like', $term);
                }))
                ->select('hotels.*', 'locations.city as city_name', 'locations.country as country_name')
                ->orderByDesc('hotels.featured')->orderBy('hotels.hotel_order')->limit(100)->get();

            // Hotels whose own iCal calendar says the dates are taken are left out.
            $calendar = AvailabilityFeeds::propertyStatuses($hotels->pluck('id')->map(fn ($id): int => (int) $id)->all(), $criteria['checkin'], $criteria['checkout']);

            foreach ($hotels as $hotel) {
                if (($calendar[(int) $hotel->id] ?? null) === AvailabilityFeeds::UNAVAILABLE) {
                    continue;
                }
                $rooms = DB::table('hotels_rooms')
                    ->join('hotels_settings', 'hotels_settings.id', '=', 'hotels_rooms.room_type_id')
                    ->where('hotels_rooms.hotel_id', $hotel->id)
                    ->where('hotels_rooms.status', '1')
                    ->where('hotels_rooms.room_desc', 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.')
                    ->where('hotels_settings.setting_type', 'rooms_type')
                    ->select('hotels_rooms.*', 'hotels_settings.name as room_name')
                    ->get();
                $best = null;
                foreach ($rooms as $room) {
                    $available = $this->availableRooms($hotel->id, $room->id, (int) $room->room_quantity, $criteria['checkin'], $criteria['checkout']);
                    $price = $this->managedStayPrice((int) $hotel->id, (string) $room->room_name, (int) $criteria['adults'], (int) $criteria['rooms'], $criteria['checkin'], $criteria['checkout']);
                    if ($available < (int) $criteria['rooms'] || $price === null) {
                        continue;
                    }
                    if ($best === null || $price < $best['base_total']) {
                        $best = ['room_name' => $room->room_name, 'available_rooms' => $available, 'base_total' => $price];
                    }
                }
                if ($best === null) {
                    continue;
                }
                $base = round($best['base_total'] * (float) $currency->rate, 2);
                $markup = $this->hotelMarkup((string) $module->id, $criteria['checkin'], (string) $hotel->city_name, $base);
                $results->push((object) [
                    'id' => $hotel->id, 'name' => $hotel->name, 'img' => $hotel->img,
                    'location' => $hotel->city_name.', '.$hotel->country_name, 'address' => $hotel->address,
                    'stars' => $hotel->stars, 'room_name' => $best['room_name'],
                    'available_rooms' => $best['available_rooms'], 'price' => $markup,
                    'currency' => $currency->name, 'nights' => CarbonImmutable::parse($criteria['checkin'])->diffInDays(CarbonImmutable::parse($criteria['checkout'])),
                ]);
            }
        } elseif ((int) ($criteria['children'] ?? 0) > 0) {
            $notice = 'Managed hotel inventory currently supports adult-only rack-rate searches. Child pricing will be enabled when the child-rate rules are connected.';
        } elseif (!$module || !$currency) {
            $notice = 'Managed hotel inventory is not currently configured.';
        }

        return view('travel.search', [
            'module' => 'hotels', 'criteria' => $criteria, 'results' => $results,
            'currency' => $currency?->name ?? 'USD', 'notice' => $notice,
        ]);
    }

    private function availableRooms(int $hotelId, int $roomId, int $capacity, string $checkin, string $checkout): int
    {
        $bookings = DB::table('hotels_bookings')->where('hotel_id', $hotelId)->where('supplier', 'hotels')
            ->where('booking_status', '!=', 'cancelled')->where('checkin', '<', $checkout)->where('checkout', '>', $checkin)
            ->get(['checkin', 'checkout', 'room_data']);
        $nightly = [];
        for ($night = CarbonImmutable::parse($checkin); $night->lt(CarbonImmutable::parse($checkout)); $night = $night->addDay()) {
            $booked = 0;
            foreach ($bookings as $booking) {
                if ($booking->checkin <= $night->toDateString() && $booking->checkout > $night->toDateString()) {
                    $lines = is_array($booking->room_data) ? $booking->room_data : json_decode((string) $booking->room_data, true);
                    foreach (is_array($lines) ? $lines : [] as $line) {
                        if ((int) ($line['room_id'] ?? 0) === $roomId) {
                            $booked += max(0, (int) ($line['room_qaunitity'] ?? $line['quantity'] ?? 0));
                        }
                    }
                }
            }
            $nightly[] = $booked;
        }

        return max(0, $capacity - (count($nightly) ? max($nightly) : 0));
    }

    private function managedStayPrice(int $hotelId, string $roomName, int $adults, int $roomCount, string $checkin, string $checkout): ?float
    {
        $capacity = ['Single' => 1, 'Double' => 2, 'Triple' => 3];
        if (!isset($capacity[$roomName]) || $roomCount < 1 || $adults < $roomCount
            || $adults > $capacity[$roomName] * $roomCount
            || ($roomName === 'Single' && $adults !== $roomCount)) {
            return null;
        }
        $start = CarbonImmutable::parse($checkin);
        $end = CarbonImmutable::parse($checkout);
        $year = (int) $start->format('Y');
        if ((int) $end->subDay()->format('Y') !== $year) {
            return null;
        }
        $rates = DB::table('hotel_contract_rates')->join('hotel_rate_contracts', 'hotel_rate_contracts.id', '=', 'hotel_contract_rates.contract_id')
            ->where('hotel_contract_rates.hotel_id', $hotelId)
            ->where('hotel_rate_contracts.contract_name', $year.' Tanzania Wild Camps Rack Rates')
            ->where('hotel_rate_contracts.contract_year', $year)->where('hotel_rate_contracts.status', 'active')
            ->get(['hotel_contract_rates.period_label', 'hotel_contract_rates.rate_label', 'hotel_contract_rates.rate_amount']);
        if ($rates->isEmpty()) return null;

        $doubleRooms = 0; $singleRooms = 0; $thirdGuests = 0;
        if ($roomName === 'Double') { $doubleRooms = $adults - $roomCount; $singleRooms = $roomCount - $doubleRooms; }
        elseif ($roomName === 'Triple') { $thirdGuests = max(0, $adults - 2 * $roomCount); $doubleRooms = min($roomCount, $adults - $roomCount); $singleRooms = $roomCount - $doubleRooms; }
        else { $singleRooms = $roomCount; }

        $total = 0.0;
        for ($night = $start; $night->lt($end); $night = $night->addDay()) {
            $single = $this->rackRate($rates, 'Single room', $night);
            $double = $this->rackRate($rates, 'Double sharing', $night);
            $third = $this->rackRate($rates, 'Third person sharing', $night);
            if ($single === null || $double === null || $third === null) return null;
            $total += ($singleRooms * $single) + ($doubleRooms * 2 * $double) + ($thirdGuests * $third);
        }
        return round($total, 2);
    }

    private function rackRate($rates, string $label, CarbonImmutable $date): ?float
    {
        foreach ($rates as $rate) {
            if ($rate->rate_label !== $label) continue;
            preg_match_all('/(\d{1,2})\s+([A-Za-z]{3})\s*-\s*(\d{1,2})\s+([A-Za-z]{3})/', $rate->period_label, $matches, PREG_SET_ORDER);
            foreach ($matches as $range) {
                $start = CarbonImmutable::createFromFormat('!j M', $range[1].' '.$range[2]);
                $end = CarbonImmutable::createFromFormat('!j M', $range[3].' '.$range[4]);
                if (!$start || !$end) continue;
                $md = (int) $date->format('md'); $from = (int) $start->format('md'); $to = (int) $end->format('md');
                if ($from <= $to ? ($md >= $from && $md <= $to) : ($md >= $from || $md <= $to)) return (float) $rate->rate_amount;
            }
        }
        return null;
    }

    private function hotelMarkup(string $moduleId, string $date, string $city, float $base): float
    {
        $cityId = (string) DB::table('locations')->where('city', $city)->value('id');
        $rows = DB::table('markups')->where('type', 'hotels')->where('module_id', $moduleId)
            ->where('status', '1')->whereNull('user_id')->orderBy('id')->get();
        $selected = null;
        foreach ($rows as $row) {
            $locationMatches = $cityId !== '' && (string) $row->location === $cityId;
            $dateMatches = $row->from_date && $row->to_date && $date >= $row->from_date && $date <= $row->to_date;
            if ($locationMatches || $dateMatches) { $selected = $row; break; }
        }
        $selected ??= $rows->first();
        $percentage = $selected ? (float) ($selected->b2c_markup !== null && $selected->b2c_markup !== '' ? $selected->b2c_markup : ($selected->user_markup ?? 0)) : 0;
        return round($base * (1 + max(0, $percentage) / 100), 2);
    }
}
