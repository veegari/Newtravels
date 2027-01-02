<?php

namespace App\Services;

use App\Models\HotelBooking;
use App\Models\LegacyUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ManagedHotelReservationService
{
    private const MARKER = 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.';
    private const CAPACITY = ['Single' => 1, 'Double' => 2, 'Triple' => 3];

    public function quote(LegacyUser $customer, array $input, BookingQuoteService $quotes): array
    {
        $this->assertCustomer($customer);
        $request = $this->validateRequest($input);
        $built = $this->build($request, false);
        $token = $quotes->issue('hotels', (string) $customer->user_id, [
            'managed_inventory' => true,
            'request' => $request,
            'record' => $built['record'],
            'pricing' => $built['pricing'],
        ]);

        return ['quote_token' => $token, 'quote' => $built['pricing']];
    }

    public function reserve(array $quote, LegacyUser $customer, array $contact, array $guests): HotelBooking
    {
        $this->assertCustomer($customer);
        if (empty($quote['managed_inventory']) || ! is_array($quote['request'] ?? null)) {
            throw new InvalidArgumentException('This is not a managed hotel inventory quote.');
        }

        $request = $this->validateRequest($quote['request']);
        $booking = DB::transaction(function () use ($request, $quote, $customer, $contact, $guests): HotelBooking {
            $room = DB::table('hotels_rooms')
                ->where('id', $request['room_id'])
                ->where('hotel_id', $request['hotel_id'])
                ->lockForUpdate()
                ->first();

            if (! $room || (string) $room->status !== '1' || $room->room_desc !== self::MARKER) {
                throw new InvalidArgumentException('The selected room is no longer accepting online reservations.');
            }

            $fresh = $this->build($request, true, $room);
            $oldRecord = $quote['record'] ?? [];
            foreach (['price_original', 'price_markup', 'currency_original', 'hotel_id', 'room_data', 'booking_data'] as $field) {
                $oldValue = $oldRecord[$field] ?? null;
                $newValue = $fresh['record'][$field] ?? null;
                $oldValue = is_array($oldValue) ? json_encode($oldValue) : (string) $oldValue;
                $newValue = is_array($newValue) ? json_encode($newValue) : (string) $newValue;
                if ($oldValue !== $newValue) {
                    throw new InvalidArgumentException('The room rate, selection or availability has changed. Please request a fresh quote.');
                }
            }

            $record = $fresh['record'];
            $country = DB::table('countries')->where('id', $contact['phone_country_code'] ?? null)->first(['phonecode']);
            if (! $country) {
                throw new InvalidArgumentException('Select a valid phone country code.');
            }

            $dialCode = preg_replace('/\\D+/', '', (string) $country->phonecode);
            $nationalNumber = preg_replace('/\\D+/', '', (string) ($contact['phone'] ?? ''));
            if ($dialCode === '' || $nationalNumber === '') {
                throw new InvalidArgumentException('Enter a valid contact phone number.');
            }
            if (str_starts_with($nationalNumber, $dialCode)) {
                $nationalNumber = substr($nationalNumber, strlen($dialCode));
            }
            $nationalNumber = ltrim($nationalNumber, '0');

            $attributes = $record;
            $attributes['module_type'] = 'hotels';
            $attributes['booking_ref_no'] = $this->newReference();
            $attributes['booking_date'] = now()->toDateString();
            $attributes['booking_status'] = 'pending';
            $attributes['payment_status'] = 'unpaid';
            $attributes['user_id'] = (string) $customer->user_id;
            $attributes['user_data'] = json_encode([
                'user_id' => (string) $customer->user_id,
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ], JSON_THROW_ON_ERROR);
            $attributes['guest'] = json_encode($guests, JSON_THROW_ON_ERROR);
            $attributes = array_merge($attributes, $contact);
            $attributes['phone'] = $nationalNumber;
            $attributes['phone_e164'] = '+'.$dialCode.$nationalNumber;
            $attributes['booking_data'] = json_encode($record['booking_data'], JSON_THROW_ON_ERROR);
            $attributes['room_data'] = json_encode($record['room_data'], JSON_THROW_ON_ERROR);
            $attributes['vat'] = '';
            $attributes['tax'] = '';
            $attributes['gst'] = 0;

            return HotelBooking::query()->forceCreate($attributes);
        });
        app(BookingAuditTrail::class)->record(
            'hotels',
            (string) $booking->booking_ref_no,
            'booking.created',
            'Managed hotel room reserved atomically from a verified rack-rate quote.',
            null,
            'pending',
            ['supplier' => 'hotels', 'amount' => $booking->price_markup, 'currency' => $booking->currency_markup, 'managed_inventory' => true],
            'customer',
            (string) $customer->user_id,
        );

        return $booking;
    }

    private function build(array $request, bool $lockBookings, ?object $lockedRoom = null): array
    {
        $hotel = DB::table('hotels')->where('id', $request['hotel_id'])->where('status', '1')->first();
        $room = $lockedRoom ?: DB::table('hotels_rooms')
            ->where('id', $request['room_id'])
            ->where('hotel_id', $request['hotel_id'])
            ->where('status', '1')
            ->first();
        if (! $hotel || ! $room || (string) $room->status !== '1' || $room->room_desc !== self::MARKER) {
            throw new InvalidArgumentException('The selected managed hotel room is unavailable.');
        }

        $roomType = DB::table('hotels_settings')->where('id', $room->room_type_id)
            ->where('setting_type', 'rooms_type')->value('name');
        if (! isset(self::CAPACITY[$roomType])) {
            throw new InvalidArgumentException('This room category is not supported for online reservations.');
        }

        $start = CarbonImmutable::createFromFormat('!Y-m-d', $request['checkin']);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $request['checkout']);
        if (! $start || ! $end || ! $end->isAfter($start) || $end->subDay()->year !== $start->year || $start->toDateString() < now()->toDateString()) {
            throw new InvalidArgumentException('Choose a valid stay within one calendar year, starting today or later.');
        }

        $rooms = $request['rooms'];
        $adults = $request['adults'];
        if ($adults < $rooms || $adults > self::CAPACITY[$roomType] * $rooms
            || ($roomType === 'Single' && $adults !== $rooms)) {
            throw new InvalidArgumentException('The selected room category cannot accommodate this number of adults.');
        }

        $available = $this->availableRooms($request, (int) $room->room_quantity, $lockBookings);
        if ($available < $rooms) {
            throw new InvalidArgumentException('There are not enough rooms for these dates. Please search again.');
        }

        $rates = DB::table('hotel_contract_rates')
            ->join('hotel_rate_contracts', 'hotel_rate_contracts.id', '=', 'hotel_contract_rates.contract_id')
            ->where('hotel_contract_rates.hotel_id', $hotel->id)
            ->where('hotel_rate_contracts.contract_name', $start->year.' Tanzania Wild Camps Rack Rates')
            ->where('hotel_rate_contracts.contract_year', $start->year)
            ->where('hotel_rate_contracts.status', 'active')
            ->get(['hotel_contract_rates.period_label', 'hotel_contract_rates.rate_label', 'hotel_contract_rates.rate_amount']);
        if ($rates->isEmpty()) {
            throw new InvalidArgumentException('No active rack-rate contract covers this stay.');
        }

        $doubleRooms = 0;
        $singleRooms = 0;
        $thirdGuests = 0;
        if ($roomType === 'Double') {
            $doubleRooms = $adults - $rooms;
            $singleRooms = $rooms - $doubleRooms;
        } elseif ($roomType === 'Triple') {
            $thirdGuests = max(0, $adults - 2 * $rooms);
            $doubleRooms = min($rooms, $adults - $rooms);
            $singleRooms = $rooms - $doubleRooms;
        } else {
            $singleRooms = $rooms;
        }

        $totalUsd = 0.0;
        $nights = 0;
        for ($night = $start; $night->lt($end); $night = $night->addDay()) {
            $singleRate = $this->rateForDate($rates, 'Single room', $night);
            $doubleRate = $this->rateForDate($rates, 'Double sharing', $night);
            $thirdRate = $this->rateForDate($rates, 'Third person sharing', $night);
            if ($singleRate === null || $doubleRate === null || $thirdRate === null) {
                throw new InvalidArgumentException('The active rack rates do not cover every night of this stay.');
            }
            $totalUsd += ($singleRooms * $singleRate) + ($doubleRooms * 2 * $doubleRate) + ($thirdGuests * $thirdRate);
            $nights++;
        }

        $currency = DB::table('currencies')->where('name', $request['currency'])->where('status', '1')->first(['name', 'rate']);
        if (! $currency || (float) $currency->rate <= 0) {
            throw new InvalidArgumentException('The selected currency is not available.');
        }
        $actual = round($totalUsd * (float) $currency->rate, 2);
        $moduleId = DB::table('modules')->where('name', 'hotels')->where('type', 'hotels')->where('status', '1')->value('id');
        $markup = $this->markup((string) $moduleId, $hotel->location, $start, $end);
        $total = round($actual * (1 + $markup / 100), 2);
        $location = DB::table('locations')->where('city', $hotel->location)->first(['city', 'id']);

        $record = [
            'price_original' => number_format($actual, 2, '.', ''),
            'price_markup' => number_format($total, 2, '.', ''),
            'supplier' => 'hotels',
            'hotel_id' => (string) $hotel->id,
            'hotel_name' => (string) $hotel->name,
            'hotel_phone' => (string) ($hotel->hotel_phone ?? ''),
            'hotel_email' => (string) ($hotel->hotel_email ?? ''),
            'hotel_website' => (string) ($hotel->hotel_website ?? ''),
            'hotel_address' => (string) ($hotel->address ?? ''),
            'stars' => (string) ($hotel->stars ?? ''),
            'room_data' => [[
                'room_id' => (int) $room->id,
                'room_name' => (string) $roomType,
                'room_price' => number_format($actual, 2, '.', ''),
                'room_qaunitity' => $rooms,
                'room_extrabed_price' => 0,
                'room_extrabed' => 0,
                'room_actual_price' => number_format($actual, 2, '.', ''),
            ]],
            'location' => (string) ($location->city ?? $hotel->location ?? ''),
            'location_cords' => (string) ($hotel->location_cords ?? ''),
            'hotel_img' => (string) ($hotel->img ?? ''),
            'checkin' => $request['checkin'],
            'checkout' => $request['checkout'],
            'booking_nights' => $nights,
            'adults' => $adults,
            'childs' => 0,
            'child_ages' => '',
            'currency_original' => $currency->name,
            'currency_markup' => $currency->name,
            'booking_data' => [
                'source' => 'hotel_twc_managed_inventory',
                'managed_inventory' => true,
                'room_id' => (int) $room->id,
                'room_type' => (string) $roomType,
                'rooms' => $rooms,
                'adults' => $adults,
                'nights' => $nights,
                'rack_total_usd' => round($totalUsd, 2),
                'markup_percentage' => $markup,
            ],
            'nationality' => $request['nationality'] ?? '',
        ];

        return ['record' => $record, 'pricing' => [
            'module' => 'hotels',
            'item_name' => (string) $hotel->name,
            'item_id' => (int) $hotel->id,
            'room_name' => (string) $roomType,
            'rooms' => $rooms,
            'adults' => $adults,
            'nights' => $nights,
            'checkin' => $request['checkin'],
            'checkout' => $request['checkout'],
            'actual_price' => $actual,
            'price_markup' => $total,
            'currency' => $currency->name,
            'markup_percentage' => $markup,
        ]];
    }

    private function availableRooms(array $request, int $capacity, bool $lock): int
    {
        // The hotel's whole-property iCal calendar, when it has a recently read one. Only what is already stored is used
        // here (no web request while rows are locked); the scheduled refresh keeps it current.
        if (AvailabilityFeeds::check((int) $request['hotel_id'], (string) $request['checkin'], (string) $request['checkout']) === AvailabilityFeeds::UNAVAILABLE) {
            return 0;
        }

        $blockedQuery = DB::table('hotel_room_blocked_dates')
            ->where('room_id', $request['room_id'])
            ->where('blocked_date', '>=', $request['checkin'])
            ->where('blocked_date', '<', $request['checkout']);
        if ($lock) $blockedQuery->lockForUpdate();
        if ($blockedQuery->exists()) return 0;

        $query = DB::table('hotels_bookings')
            ->where('hotel_id', $request['hotel_id'])
            ->where('supplier', 'hotels')
            ->where('booking_status', '!=', 'cancelled')
            ->where('checkin', '<', $request['checkout'])
            ->where('checkout', '>', $request['checkin']);
        if ($lock) $query->lockForUpdate();
        $bookings = $query->get(['checkin', 'checkout', 'room_data']);
        $maxBooked = 0;
        $start = CarbonImmutable::parse($request['checkin']);
        $end = CarbonImmutable::parse($request['checkout']);
        for ($night = $start; $night->lt($end); $night = $night->addDay()) {
            $booked = 0;
            foreach ($bookings as $booking) {
                $lines = json_decode((string) $booking->room_data, true);
                if (! is_array($lines)) continue;
                $bookingStart = CarbonImmutable::parse($booking->checkin);
                $bookingEnd = CarbonImmutable::parse($booking->checkout);
                if ($bookingStart->lte($night) && $bookingEnd->gt($night)) {
                    foreach ($lines as $line) {
                        if ((int) ($line['room_id'] ?? 0) === (int) $request['room_id']) {
                            $booked += (int) ($line['room_qaunitity'] ?? $line['quantity'] ?? 0);
                            break;
                        }
                    }
                }
            }
            $maxBooked = max($maxBooked, $booked);
        }
        return max(0, $capacity - $maxBooked);
    }

    private function rateForDate($rates, string $label, CarbonImmutable $date): ?float
    {
        foreach ($rates as $rate) {
            if ($rate->rate_label !== $label) continue;
            preg_match_all('/(\d{1,2})\s+([A-Za-z]{3})\s*-\s*(\d{1,2})\s+([A-Za-z]{3})/', (string) $rate->period_label, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $from = CarbonImmutable::createFromFormat('!j M', $match[1].' '.$match[2]);
                $to = CarbonImmutable::createFromFormat('!j M', $match[3].' '.$match[4]);
                if (! $from || ! $to) continue;
                $md = (int) $date->format('md');
                $fromMd = (int) $from->format('md');
                $toMd = (int) $to->format('md');
                $inside = $fromMd <= $toMd ? ($md >= $fromMd && $md <= $toMd) : ($md >= $fromMd || $md <= $toMd);
                if ($inside) return (float) $rate->rate_amount;
            }
        }
        return null;
    }

    private function markup(string $moduleId, ?string $city, CarbonImmutable $start, CarbonImmutable $end): float
    {
        $cityId = $city ? DB::table('locations')->where('city', $city)->value('id') : null;
        $rows = DB::table('markups')->where('type', 'hotels')->where('module_id', $moduleId)->where('status', '1')->whereNull('user_id')->get();
        if ($rows->isEmpty()) return 0.0;
        $selected = $rows->first(function ($row) use ($cityId, $start, $end) {
            $locationMatch = $cityId !== null && (string) $row->location === (string) $cityId;
            $dateMatch = $row->from_date && $row->to_date
                && CarbonImmutable::parse($row->from_date)->lte($start)
                && CarbonImmutable::parse($row->to_date)->gte($end);
            return $locationMatch || $dateMatch;
        }) ?? $rows->first();
        return max(0, (float) ($selected->b2c_markup !== null && $selected->b2c_markup !== '' ? $selected->b2c_markup : ($selected->user_markup ?? 0)));
    }

    private function validateRequest(array $input): array
    {
        $hotelId = filter_var($input['hotel_id'] ?? null, FILTER_VALIDATE_INT);
        $roomId = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT);
        $rooms = filter_var($input['rooms'] ?? null, FILTER_VALIDATE_INT);
        $adults = filter_var($input['adults'] ?? null, FILTER_VALIDATE_INT);
        $currency = strtoupper((string) ($input['currency'] ?? ''));
        if (! $hotelId || ! $roomId || ! $rooms || $rooms > 20 || ! $adults || $adults > 30
            || ! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException('The hotel room selection is invalid.');
        }
        foreach (['checkin', 'checkout'] as $field) {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($input[$field] ?? ''));
            if (! $date || $date->format('Y-m-d') !== (string) $input[$field] || $date->toDateString() < now()->toDateString()) {
                throw new InvalidArgumentException('Choose valid check-in and check-out dates.');
            }
        }
        if (CarbonImmutable::parse($input['checkout'])->lte(CarbonImmutable::parse($input['checkin']))) {
            throw new InvalidArgumentException('Check-out must be after check-in.');
        }
        return [
            'hotel_id' => $hotelId, 'room_id' => $roomId, 'rooms' => $rooms, 'adults' => $adults,
            'checkin' => (string) $input['checkin'], 'checkout' => (string) $input['checkout'],
            'currency' => $currency, 'nationality' => strtoupper((string) ($input['nationality'] ?? '')),
        ];
    }

    private function assertCustomer(LegacyUser $customer): void
    {
        if ((string) $customer->status !== '1' || $customer->user_type !== 'Customer' || ! $customer->user_id) {
            throw new InvalidArgumentException('An active customer account is required.');
        }
    }

    private function newReference(): string
    {
        do {
            $reference = now()->format('Ymd').Str::upper(Str::random(9));
            $exists = HotelBooking::query()->where('booking_ref_no', $reference)->exists();
        } while ($exists);
        return $reference;
    }
}
