<?php

namespace App\Services\HotelSuppliers;

use App\Models\LegacyUser;
use App\Services\BookingQuoteService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class HotelSupplierQuoteService
{
    public function __construct(
        private readonly HotelSupplierRegistry $suppliers,
        private readonly BookingQuoteService $quotes,
    ) {
    }

    public function quote(LegacyUser $customer, array $input): array
    {
        $this->assertCustomer($customer);
        $built = $this->build($input);
        $token = $this->quotes->issue('hotels', (string) $customer->user_id, [
            'record' => $built['record'],
            'request' => $input,
            'pricing' => $built['pricing'],
            'external_hotel_supplier' => true,
        ]);

        return [
            'quote_token' => $token,
            'quote' => $built['pricing'] + [
                'module' => 'hotels',
                'hotel_name' => $built['record']['hotel_name'],
                'hotel_id' => $built['record']['hotel_id'],
                'room_id' => $input['room_id'],
                'option_id' => $input['option_id'],
                'checkin' => $input['checkin'],
                'checkout' => $input['checkout'],
                'supplier' => $built['record']['supplier'],
            ],
        ];
    }

    /**
     * Re-fetch the provider's current hotel details and selected room offer.
     * The provider adapter must return the normalized response documented in
     * HotelSuppliers/README.md, including the native booking payload.
     */
    public function revalidate(array $quote): array
    {
        if (empty($quote['external_hotel_supplier']) || ! is_array($quote['request'] ?? null)) {
            throw new InvalidArgumentException('This external hotel quote cannot be revalidated. Please request a fresh quote.');
        }

        $fresh = $this->build($quote['request']);
        $oldRecord = $quote['record'] ?? [];

        foreach (['price_original', 'price_markup', 'currency_original', 'currency_markup', 'supplier', 'hotel_id'] as $field) {
            if ((string) ($oldRecord[$field] ?? '') !== (string) ($fresh['record'][$field] ?? '')) {
                throw new InvalidArgumentException('The hotel rate or availability has changed. Please request a fresh quote.');
            }
        }

        foreach (['room_data', 'booking_data'] as $field) {
            if (json_encode($oldRecord[$field] ?? null, JSON_UNESCAPED_SLASHES) !== json_encode($fresh['record'][$field] ?? null, JSON_UNESCAPED_SLASHES)) {
                throw new InvalidArgumentException('The selected hotel room or supplier offer has changed. Please request a fresh quote.');
            }
        }

        return [
            'record' => $fresh['record'],
            'request' => $quote['request'],
            'pricing' => $fresh['pricing'],
            'external_hotel_supplier' => true,
        ];
    }

    private function build(array $input): array
    {
        $supplier = strtolower(trim((string) ($input['supplier'] ?? '')));
        if ($supplier === '' || $supplier === 'hotels') {
            throw new InvalidArgumentException('Select a configured external hotel supplier.');
        }

        $checkin = $this->date($input['checkin'] ?? null);
        $checkout = $this->date($input['checkout'] ?? null);
        if (! $checkout->isAfter($checkin)) {
            throw new InvalidArgumentException('The hotel check-out date must be after check-in.');
        }

        $adults = $this->count($input, 'adults', 1, 30);
        $children = $this->count($input, 'childs', 0, 30);
        $rooms = $this->count($input, 'rooms', 1, 20);
        $currencyCode = strtoupper((string) ($input['currency'] ?? ''));
        $currency = $this->currency($currencyCode);

        $module = DB::table('modules')->where('name', $supplier)
            ->where('type', 'hotels')->where('status', '1')->first(['id']);
        if (! $module) {
            throw new InvalidArgumentException('The selected hotel supplier is not an active hotel module.');
        }

        $criteria = [
            'hotel_id' => (string) ($input['hotel_id'] ?? ''),
            'checkin' => $checkin->toDateString(),
            'checkout' => $checkout->toDateString(),
            'adults' => $adults,
            'childs' => $children,
            'child_age' => $input['child_age'] ?? [],
            'rooms' => $rooms,
            'language' => strtolower((string) ($input['language'] ?? 'en')),
            'currency' => $currencyCode,
            'nationality' => strtoupper((string) ($input['nationality'] ?? '')),
        ];
        if ($criteria['hotel_id'] === '' || $criteria['nationality'] === '') {
            throw new InvalidArgumentException('The hotel and guest nationality are required.');
        }

        $response = $this->suppliers->get($supplier)->details($criteria);
        $hotel = $response['hotel'] ?? null;
        $room = $this->findById($response['rooms'] ?? [], (string) ($input['room_id'] ?? ''));
        if (! is_array($hotel) || ! is_array($room)
            || (string) ($hotel['id'] ?? '') !== $criteria['hotel_id']
            || trim((string) ($hotel['name'] ?? '')) === '') {
            throw new InvalidArgumentException('The selected hotel or room is no longer available from the supplier.');
        }
        $option = $this->findById($room['options'] ?? [], (string) ($input['option_id'] ?? ''));
        if (! is_array($option)) {
            throw new InvalidArgumentException('The selected room rate is no longer available from the supplier.');
        }

        $sourcePrice = $option['price'] ?? null;
        $sourceCurrency = strtoupper((string) ($option['currency'] ?? $room['currency'] ?? $currencyCode));
        if (! is_numeric($sourcePrice) || (float) $sourcePrice <= 0) {
            throw new InvalidArgumentException('The supplier did not return a valid total price for the selected room rate.');
        }

        $sourceRate = $this->currency($sourceCurrency);
        $actual = round(((float) $sourcePrice / (float) $sourceRate->rate) * (float) $currency->rate, 2);
        $markup = $this->markup((string) $module->id, $checkin, (string) ($hotel['city'] ?? ''));
        $total = round($actual * (1 + ($markup / 100)), 2);
        $nights = $checkin->diffInDays($checkout);

        $supplierBookingData = $option['booking_data'] ?? [];
        if (! is_array($supplierBookingData)) {
            throw new InvalidArgumentException('The supplier booking payload must be a structured object.');
        }

        $hotelId = (string) ($hotel['id'] ?? $criteria['hotel_id']);
        $roomId = (string) ($room['id'] ?? $input['room_id']);
        $optionId = (string) ($option['id'] ?? $input['option_id']);
        $bookingData = [
            'source' => 'external_hotel_supplier',
            'supplier' => $supplier,
            'hotel_id' => $hotelId,
            'room_id' => $roomId,
            'option_id' => $optionId,
            'criteria' => $criteria,
            'supplier_price' => (float) $sourcePrice,
            'supplier_currency' => $sourceCurrency,
            'supplier_booking_data' => $supplierBookingData,
            'supplier_booking_url' => (string) ($option['bookingurl'] ?? ''),
            'markup_percentage' => $markup,
        ];
        $roomData = [[
            'room_id' => $roomId,
            'room_name' => (string) ($room['name'] ?? ''),
            'room_price' => number_format($actual, 2, '.', ''),
            'room_qaunitity' => $rooms,
            'room_actual_price' => number_format($actual, 2, '.', ''),
            'room_extrabed_price' => 0,
            'room_extrabed' => 0,
            'option_id' => $optionId,
            'supplier_booking_data' => $supplierBookingData,
        ]];

        $record = [
            'price_original' => number_format($actual, 2, '.', ''),
            'price_markup' => number_format($total, 2, '.', ''),
            'actual_price' => number_format($actual, 2, '.', ''),
            'currency_original' => $currencyCode,
            'currency_markup' => $currencyCode,
            'supplier' => $supplier,
            'hotel_id' => $hotelId,
            'hotel_name' => (string) ($hotel['name'] ?? ''),
            'hotel_phone' => (string) ($hotel['phone'] ?? 'N/A'),
            'hotel_email' => (string) ($hotel['email'] ?? 'N/A'),
            'hotel_website' => (string) ($hotel['website'] ?? 'N/A'),
            'hotel_address' => (string) ($hotel['address'] ?? 'N/A'),
            'room_data' => $roomData,
            'location' => (string) ($hotel['city'] ?? ''),
            'location_cords' => (string) ($hotel['location_cords'] ?? '0,0'),
            'hotel_img' => (string) ($hotel['image'] ?? 'hotel.jpg'),
            'stars' => (string) ($hotel['stars'] ?? '0'),
            'checkin' => $checkin->toDateString(),
            'checkout' => $checkout->toDateString(),
            'booking_nights' => $nights,
            'adults' => $adults,
            'childs' => $children,
            'child_ages' => json_encode($criteria['child_age'], JSON_THROW_ON_ERROR),
            'nationality' => $criteria['nationality'],
            'booking_data' => $bookingData,
            'module_type' => 'hotels',
            'vat' => '',
            'tax' => '',
            'gst' => 0,
        ];

        return ['record' => $record, 'pricing' => [
            'actual_price' => $actual,
            'price_markup' => $total,
            'currency' => $currencyCode,
            'markup_percentage' => $markup,
            'nights' => $nights,
            'rooms' => $rooms,
            'adults' => $adults,
            'children' => $children,
        ]];
    }

    private function findById(mixed $items, string $id): ?array
    {
        if (! is_array($items) || $id === '') {
            return null;
        }
        foreach ($items as $item) {
            if (is_array($item) && (string) ($item['id'] ?? '') === $id) {
                return $item;
            }
        }
        return null;
    }

    private function markup(string $moduleId, CarbonImmutable $date, string $location): float
    {
        $rows = DB::table('markups')->where('type', 'hotels')->where('module_id', $moduleId)
            ->where('status', '1')->whereNull('user_id')->orderBy('id')->get();
        $selected = null;
        foreach ($rows as $row) {
            $locationMatches = $location !== '' && (string) $row->location === $location;
            $dateMatches = $row->from_date && $row->to_date
                && $date->betweenIncluded(CarbonImmutable::parse($row->from_date), CarbonImmutable::parse($row->to_date));
            if ($locationMatches || $dateMatches) {
                $selected = $row;
                break;
            }
        }
        $selected ??= $rows->first();

        return max(0, (float) ($selected->b2c_markup ?? $selected->user_markup ?? 0));
    }

    private function currency(string $code): object
    {
        if (! preg_match('/^[A-Z]{3}$/', $code)) {
            throw new InvalidArgumentException('Select a valid three-letter currency code.');
        }
        $currency = DB::table('currencies')->where('name', $code)->where('status', '1')->first(['name', 'rate']);
        if (! $currency || ! is_numeric($currency->rate) || (float) $currency->rate <= 0) {
            throw new InvalidArgumentException('The selected currency is unavailable.');
        }

        return $currency;
    }

    private function date(mixed $value): CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $value);
        } catch (\Throwable) {
            $date = null;
        }
        if (! $date || $date->toDateString() !== (string) $value || $date->isBefore(CarbonImmutable::today())) {
            throw new InvalidArgumentException('Select valid hotel dates that are today or later.');
        }

        return $date;
    }

    private function count(array $input, string $field, int $min, int $max): int
    {
        $value = filter_var($input[$field] ?? ($field === 'childs' ? 0 : null), FILTER_VALIDATE_INT);
        if ($value === false || $value < $min || $value > $max) {
            throw new InvalidArgumentException('The selected hotel guest or room counts are invalid.');
        }

        return $value;
    }

    private function assertCustomer(LegacyUser $customer): void
    {
        if ((string) $customer->status !== '1' || $customer->user_type !== 'Customer' || ! $customer->user_id) {
            throw new InvalidArgumentException('An active customer account is required to request a hotel quote.');
        }
    }
}