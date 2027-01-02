<?php

namespace App\Services;

use App\Models\HotelBooking;
use App\Models\LegacyUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

class HotelRoomCategoryBookingService
{
    public function create(array $input, LegacyUser $customer, array $contact, array $guests): HotelBooking
    {
        if ((string) $customer->status !== '1' || $customer->user_type !== 'Customer' || ! $customer->user_id) {
            throw new InvalidArgumentException('An active customer identity is required to request a booking.');
        }

        $hotelId = (int) ($input['hotel_id'] ?? 0);
        $categoryId = (int) ($input['category_id'] ?? 0);
        $quantity = (int) ($input['quantity'] ?? 0);
        $board = trim((string) ($input['board'] ?? ''));
        $occupancy = trim((string) ($input['occupancy'] ?? ''));
        $checkin = (string) ($input['checkin'] ?? '');
        $checkout = (string) ($input['checkout'] ?? '');
        if (!$hotelId || !$categoryId || $quantity < 1 || $quantity > 20 || $board === '' || $occupancy === '') {
            throw new InvalidArgumentException('Please select a valid room, meal plan and quantity.');
        }

        $start = CarbonImmutable::createFromFormat('!Y-m-d', $checkin);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $checkout);
        if (!$start || !$end || $start->format('Y-m-d') !== $checkin || $end->format('Y-m-d') !== $checkout
            || $start->toDateString() < now('Africa/Dar_es_Salaam')->toDateString() || !$end->gt($start) || $end->diffInDays($start) > 60) {
            throw new InvalidArgumentException('Choose valid check-in and check-out dates (maximum 60 nights).');
        }

        [$adultsPerRoom, $childrenPerRoom, $childAges] = $this->occupancy($occupancy);
        $adults = $adultsPerRoom * $quantity;
        $children = $childrenPerRoom * $quantity;
        if (count($guests) !== $adults + $children) {
            throw new InvalidArgumentException('Please enter the full names of all adults and children.');
        }
        foreach ($guests as $guest) {
            if (trim((string) ($guest['first_name'] ?? '')) === '' || trim((string) ($guest['last_name'] ?? '')) === '') {
                throw new InvalidArgumentException('Every traveller needs a first and last name.');
            }
        }

        $hotel = DB::table('hotels')->where('id', $hotelId)->where('status', '1')->first();
        $category = DB::table('hotel_room_categories')->where('id', $categoryId)->where('hotel_id', $hotelId)->first();
        if (!$hotel || !$category) throw new InvalidArgumentException('This hotel room category is no longer available.');
        if ($category->units !== null && $quantity > (int) $category->units) {
            throw new InvalidArgumentException('The requested room quantity exceeds the listed number of rooms.');
        }

        // The hotel's own iCal calendar (if it gave us one and it was read recently) is checked before the request is taken.
        // With no usable calendar the request goes through as before and the team confirms the dates by hand.
        if (AvailabilityFeeds::check($hotelId, $checkin, $checkout, $categoryId, $quantity, true) === AvailabilityFeeds::UNAVAILABLE) {
            throw new InvalidArgumentException('Sorry, '.trim((string) $category->name).' is not available for those dates. Please choose different dates or contact us.');
        }

        $rackLines = DB::table('hotel_room_rates')->where('category_id', $categoryId)
            ->where('board', $board)->where('occupancy', $occupancy)->get();
        $hasStoForCategory = Schema::hasTable('hotel_room_sto_rates')
            && DB::table('hotel_room_sto_rates')->where('category_id', $categoryId)->exists();
        $stoLines = $hasStoForCategory
            ? DB::table('hotel_room_sto_rates')->where('category_id', $categoryId)
                ->where('board', $board)->where('occupancy', $occupancy)->get()
            : collect();
        $useSto = $hasStoForCategory;
        $lines = $useSto ? $stoLines : $rackLines;
        if ($lines->isEmpty()) throw new InvalidArgumentException('The selected meal plan and occupancy are not available.');

        $markupAmount = $useSto && Schema::hasTable('hotel_room_category_profit_markups')
            ? (float) (DB::table('hotel_room_category_profit_markups')->where('category_id', $categoryId)->value('markup_amount') ?? 0)
            : 0.0;
        $pricingBasis = (string) ($category->pricing_basis ?? 'per_room');
        $guestCountPerRoom = $adultsPerRoom + $childrenPerRoom;
        $rateMultiplier = $pricingBasis === 'per_person' ? $guestCountPerRoom : 1;
        $costTotal = 0.0;
        $total = 0.0;
        $currency = (string) $lines->first()->currency;
        for ($night = $start; $night->lt($end); $night = $night->addDay()) {
            $line = $lines->first(function ($rate) use ($night) {
                $ranges = array_filter(explode(',', (string) ($rate->season_ranges ?? '')));
                if ($ranges === []) return true;
                $key = (int) $night->format('md');
                foreach ($ranges as $range) {
                    if (preg_match('#^(\d{2})-(\d{2})/(\d{2})-(\d{2})$#', trim($range), $m)) {
                        $from = (int) $m[1] * 100 + (int) $m[2];
                        $to = (int) $m[3] * 100 + (int) $m[4];
                        if ($from <= $to ? ($key >= $from && $key <= $to) : ($key >= $from || $key <= $to)) return true;
                    }
                }
                return false;
            });
            if (!$line) throw new InvalidArgumentException('The selected rate does not cover every night. Please choose different dates or contact us.');
            if ((string) $line->currency !== $currency) throw new InvalidArgumentException('The rate sheet has inconsistent currencies. Please contact Umepata.');
            $baseAmount = (float) $line->amount;
            $costTotal += $baseAmount * $rateMultiplier * $quantity;
            $total += ($baseAmount + $markupAmount) * $rateMultiplier * $quantity;
        }

        $country = DB::table('countries')->where('id', $contact['phone_country_code'] ?? null)->first(['phonecode']);
        if (!$country) throw new InvalidArgumentException('Select a valid phone country code.');
        $dial = preg_replace('/\D+/', '', (string) $country->phonecode);
        $phone = ltrim(preg_replace('/\D+/', '', (string) ($contact['phone'] ?? '')), '0');
        if ($dial === '' || $phone === '') throw new InvalidArgumentException('Enter a valid contact phone number.');

        $nights = $start->diffInDays($end);
        $reference = now()->format('Ymd').Str::upper(Str::random(9));
        $bookingData = [
            'source' => 'hotel_room_category_rate_sheet',
            'room_category_id' => $categoryId,
            'room_category' => (string) $category->name,
            'occupancy' => $occupancy,
            'pricing_basis' => $pricingBasis,
            'board' => $board,
            'quantity' => $quantity,
            'child_ages' => $childAges,
            'confirmation_required' => true,
            'rate_source' => $useSto ? 'STO plus category markup' : 'Rack rate (STO not uploaded)',
            'markup_per_rate_unit' => $markupAmount,
            'customer_notes' => trim((string) ($input['notes'] ?? '')),
        ];

        $booking = DB::transaction(function () use ($hotel, $category, $quantity, $occupancy, $board, $checkin, $checkout, $adults, $children, $guests, $contact, $dial, $phone, $currency, $total, $costTotal, $nights, $reference, $bookingData, $childAges, $customer): HotelBooking {
            $attributes = [
                'booking_ref_no' => $reference, 'module_type' => 'hotels', 'booking_date' => now()->toDateString(),
                'booking_status' => 'pending', 'payment_status' => 'unpaid', 'user_id' => (string) $customer->user_id,
                'price_original' => number_format($costTotal, 2, '.', ''), 'price_markup' => number_format($total, 2, '.', ''),
                'currency_original' => $currency, 'currency_markup' => $currency, 'supplier' => 'hotels',
                'hotel_id' => (string) $hotel->id, 'hotel_name' => (string) $hotel->name,
                'hotel_phone' => (string) ($hotel->hotel_phone ?? ''), 'hotel_email' => (string) ($hotel->hotel_email ?? ''),
                'hotel_website' => (string) ($hotel->hotel_website ?? ''), 'hotel_address' => (string) ($hotel->address ?? ''),
                'stars' => (string) ($hotel->stars ?? ''), 'location' => (string) ($hotel->location ?? ''),
                'location_cords' => (string) ($hotel->location_cords ?? ''), 'hotel_img' => (string) ($hotel->img ?? ''),
                'room_data' => json_encode([['room_id' => $category->id, 'room_name' => $category->name, 'room_qaunitity' => $quantity, 'occupancy' => $occupancy, 'board' => $board, 'room_price' => number_format($total, 2, '.', '')]], JSON_THROW_ON_ERROR),
                'checkin' => $checkin, 'checkout' => $checkout, 'booking_nights' => $nights,
                'adults' => $adults, 'childs' => $children, 'child_ages' => implode(',', $childAges),
                'first_name' => $contact['first_name'], 'last_name' => $contact['last_name'], 'email' => $contact['email'],
                'address' => $contact['address'], 'country' => $contact['country'],
                'phone_country_code' => $contact['phone_country_code'], 'phone' => $phone, 'phone_e164' => '+'.$dial.$phone,
                'nationality' => '', 'vat' => '', 'tax' => '', 'gst' => 0,
                'user_data' => json_encode(['user_id' => (string) $customer->user_id], JSON_THROW_ON_ERROR),
                'guest' => json_encode($guests, JSON_THROW_ON_ERROR),
                'booking_data' => json_encode($bookingData, JSON_THROW_ON_ERROR),
            ];
            return HotelBooking::query()->forceCreate($attributes);
        });

        app(BookingAuditTrail::class)->record('hotels', (string) $booking->booking_ref_no, 'booking.created',
            'Guest submitted a room-category booking request; hotel confirmation and payment are pending.',
            null, 'pending', ['amount' => $total, 'cost_amount' => $costTotal, 'markup_amount' => $total - $costTotal, 'currency' => $currency, 'room_category_id' => $category->id], 'customer', (string) $customer->user_id);

        return $booking;
    }

    private function occupancy(string $label): array
    {
        preg_match_all('/(\d+)\s*adult/i', $label, $adultMatches);
        preg_match_all('/(\d+)\s*child(?:ren)?(?:\s*(\d{1,2})\s*[-–]\s*(\d{1,2})\s*(?:yrs?|years?)?)?/i', $label, $childMatches, PREG_SET_ORDER);
        $adults = array_sum(array_map('intval', $adultMatches[1] ?? []));
        $children = 0; $ages = [];
        foreach ($childMatches as $match) {
            $count = (int) $match[1]; $children += $count;
            for ($i = 0; $i < $count; $i++) $ages[] = isset($match[2], $match[3]) && $match[2] !== '' ? $match[2].'-'.$match[3] : 'Age to be confirmed';
        }
        if ($adults === 0 && $children === 0) {
            $adults = \App\Support\RoomOccupancy::parse($label)['adults'];
        }
        if ($adults < 1 || $adults > 10 || $children > 10) throw new InvalidArgumentException('The occupancy label could not be understood. Please contact us.');
        return [$adults, $children, $ages];
    }
}
