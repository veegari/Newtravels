<?php

namespace App\Http\Controllers;

use App\Services\FlightSuppliers\DuffelClient;
use App\Services\FlightSuppliers\FlightOtaClient;
use Carbon\CarbonImmutable;
use Throwable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TravelSearchController extends \Illuminate\Routing\Controller
{
    public function __invoke(string $module, Request $request): View
    {
        abort_unless(in_array($module, ['flights', 'hotels', 'tours', 'cars'], true), 404);

        return match ($module) {
            'hotels' => $this->hotels($request),
            'tours' => $this->tours($request),
            'cars' => $this->cars($request),
            default => $this->flights($request),
        };
    }


    /**
     * Public, read-only Duffel sandbox search for reviewing the customer results UI.
     * This deliberately bypasses the supplier enabled flag only through the
     * test-token-only client method; no order or booking endpoint is called.
     */
    private function flights(Request $request): View
    {
        $criteria = $request->validate([
            'origin' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'destination' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/', 'different:origin'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'return_date' => ['nullable', 'date_format:Y-m-d', 'after:departure_date'],
            'travellers' => ['nullable', 'integer', 'min:1', 'max:9'],
            'cabin' => ['nullable', 'in:economy,premium_economy,business,first'],
            'trip_type' => ['nullable', 'in:one_way,round_trip'],
        ]);

        $results = collect();
        $notice = 'Sandbox flight preview. These are test-mode fares only; booking and checkout are disabled.';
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

        try {
            $passengers = array_fill(0, $criteria['travellers'], ['type' => 'adult']);
            $response = app(DuffelClient::class)->testSearch([
                'slices' => $slices,
                'passengers' => $passengers,
                'cabin_class' => $criteria['cabin'],
            ]);

            foreach (($response['offers'] ?? []) as $offer) {
                $segments = [];
                foreach (($offer['slices'] ?? []) as $slice) {
                    foreach (($slice['segments'] ?? []) as $segment) {
                        $segments[] = [
                            'from' => data_get($segment, 'origin.iata_code', ''),
                            'to' => data_get($segment, 'destination.iata_code', ''),
                            'departure' => data_get($segment, 'departing_at'),
                            'arrival' => data_get($segment, 'arriving_at'),
                            'carrier' => data_get($segment, 'marketing_carrier.name', data_get($segment, 'operating_carrier.name', 'Airline')),
                            'flight_number' => data_get($segment, 'marketing_carrier_flight_number', ''),
                        ];
                    }
                }
                $results->push((object) [
                    'id' => $offer['id'] ?? '',
                    'supplier' => 'duffel',
                    'airline' => data_get($offer, 'owner.name', 'Airline'),
                    'amount' => $offer['total_amount'] ?? null,
                    'currency' => $offer['total_currency'] ?? 'USD',
                    'expires_at' => $offer['expires_at'] ?? null,
                    'segments' => $segments,
                    'stops' => max(0, count($segments) - count($offer['slices'] ?? [])),
                ]);
            }

            // Keep the shared sandbox notice; offers from all configured test providers are merged below.
        } catch (Throwable $exception) {
            report($exception);
            $notice .= ' Duffel Sandbox search was unavailable; check its Test credentials in Admin > Suppliers.';
        }

        // FlightOTA sandbox search is added as a second read-only source.
        // It is never used for customer booking or ticket issuance in this phase.
        $flightOta = DB::table('supplier_integrations')->where('provider', 'flightota')->first();
        if ($flightOta && $flightOta->environment === 'sandbox' && $flightOta->credentials) {
            try {
                $flightOtaResponse = app(FlightOtaClient::class)->testSearch([
                    'slices' => $slices,
                    'passengers' => ['adults' => $criteria['travellers'], 'children' => 0, 'infants' => 0],
                    'cabin' => $criteria['cabin'],
                    'fares' => 'standard',
                    'filters' => ['max_offers' => 50],
                ]);

                foreach (($flightOtaResponse['offers'] ?? []) as $offer) {
                    $segments = [];
                    foreach (($offer['slices'] ?? []) as $slice) {
                        foreach (($slice['segments'] ?? []) as $segment) {
                            $segments[] = [
                                'from' => $segment['origin'] ?? '',
                                'to' => $segment['destination'] ?? '',
                                // FlightOTA supplies airport-local times without a UTC offset.
                                'departure' => $segment['departs_at'] ?? null,
                                'arrival' => $segment['arrives_at'] ?? null,
                                'carrier' => $segment['marketing_carrier'] ?? $offer['carrier'] ?? '',
                                'flight_number' => $segment['flight_number'] ?? '',
                            ];
                        }
                    }
                    // "total" is supplier cost; "sell.total" is present only when
                    // a markup/commission rule has been configured in FlightOTA.
                    $total = data_get($offer, 'sell.total', data_get($offer, 'total'));
                    $rawAmount = data_get($total, 'amount');
                    $displayAmount = is_numeric($rawAmount)
                        ? (is_float($rawAmount) || (is_string($rawAmount) && str_contains($rawAmount, '.')) ? (float) $rawAmount : ((float) $rawAmount / 100))
                        : null;
                    $results->push((object) [
                        'id' => $offer['offer_id'] ?? '',
                        'supplier' => 'flightota',
                        'airline' => $offer['carrier'] ?? ($segments[0]['carrier'] ?? 'Airline'),
                        'amount' => $displayAmount,
                        'currency' => data_get($total, 'currency', $offer['currency'] ?? ''),
                        'expires_at' => $offer['expires_at'] ?? null,
                        'segments' => $segments,
                        'stops' => max(0, count($segments) - count($offer['slices'] ?? [])),
                    ]);
                }
            } catch (Throwable $exception) {
                report($exception);
                $notice .= ' FlightOTA Sandbox search was unavailable; check its credentials and server IP allowlist in Admin > Suppliers.';
            }
        }

        

        return view('travel.search', [
            'module' => 'flights',
            'criteria' => $criteria,
            'results' => $results,
            'currency' => null,
            'notice' => $notice,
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
            $hotels = DB::table('hotels')
                ->join('locations', 'locations.city', '=', 'hotels.location')
                ->where('hotels.status', '1')
                ->where(function ($query) use ($city): void {
                    $term = '%'.$city.'%';
                    $query->where('locations.city', 'like', $term)->orWhere('locations.country', 'like', $term)
                        ->orWhere('hotels.name', 'like', $term);
                })
                ->select('hotels.*', 'locations.city as city_name', 'locations.country as country_name')
                ->orderByDesc('hotels.featured')->orderBy('hotels.hotel_order')->limit(100)->get();

            foreach ($hotels as $hotel) {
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
