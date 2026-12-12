<?php

namespace App\Services;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\LegacyBooking;
use App\Models\LegacyUser;
use App\Models\TourBooking;
use App\Services\HotelSuppliers\HotelSupplierQuoteService;
use App\Services\ManagedHotelReservationService;
use App\Services\BookingQuoteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

class LegacyBookingCreationService
{
    private const MODELS = [
        'flights' => FlightBooking::class,
        'hotels' => HotelBooking::class,
        'tours' => TourBooking::class,
        'cars' => CarBooking::class,
    ];

    private const COLUMNS = [
        'flights' => [
            'module_type', 'flight_type', 'price_original', 'price_markup', 'agent_fee',
            'checkin', 'checkout', 'booking_nights', 'adults', 'childs', 'infants',
            'currency_original', 'currency_markup', 'booking_data', 'supplier', 'guest',
            'routes', 'nationality',
        ],
        'hotels' => [
            'price_original', 'price_markup', 'agent_fee', 'vat', 'tax', 'gst',
            'first_name', 'last_name', 'email', 'address', 'phone_country_code', 'phone',
            'country', 'phone_e164', 'stars', 'hotel_id', 'hotel_name', 'hotel_phone', 'hotel_email',
            'hotel_website', 'hotel_address', 'room_data', 'location', 'location_cords',
            'hotel_img', 'checkin', 'checkout', 'booking_nights', 'adults', 'childs',
            'child_ages', 'currency_original', 'currency_markup', 'booking_data',
            'supplier', 'guest', 'nationality', 'module_type', 'pnr',
        ],
        'tours' => [
            'tours_id', 'price_markup', 'agent_fee', 'actual_price', 'first_name',
            'last_name', 'email', 'address', 'phone_country_code', 'phone', 'phone_e164', 'country',
            'booking_additional_notes', 'infants', 'adults', 'childs', 'currency_original', 'phone_e164',
            'currency_markup', 'guest', 'booking_data', 'supplier', 'redirect', 'tours_name',
            'tour_type', 'tour_img', 'tour_location', 'tour_latitude', 'tour_longitude',
            'tour_stars', 'module_type', 'pnr',
        ],
        'cars' => [
            'car_id', 'price_markup', 'agent_fee', 'actual_price', 'first_name',
            'last_name', 'email', 'address', 'phone_country_code', 'phone', 'phone_e164', 'country',
            'booking_additional_notes', 'infants', 'adults', 'childs', 'currency_original',
            'currency_markup', 'booking_data', 'supplier', 'redirect', 'cars_name',
            'car_img', 'car_location', 'car_stars', 'module_type', 'pnr',
        ],
    ];

    public function __construct(
        private readonly BookingQuoteService $quotes,
        private readonly LegacyManualQuoteService $manualQuotes,
        private readonly HotelSupplierQuoteService $hotelSupplierQuotes,
        private readonly ManagedHotelReservationService $managedHotelReservations,
    )
    {
    }

    public function create(
        string $module,
        string $quoteToken,
        LegacyUser $customer,
        array $contact,
        array $guests,
        array $bookingDetails = [],
    ): LegacyBooking {
        if (! isset(self::MODELS[$module]) || (string) $customer->status !== '1' || $customer->user_type !== 'Customer') {
            throw new InvalidArgumentException('Only active customer accounts can create bookings.');
        }

        $quote = $this->quotes->claim($quoteToken, $module, (string) $customer->user_id);
        $record = $quote['record'];

        $expectedGuests = (int) ($record['adults'] ?? 0)
            + (int) ($record['childs'] ?? 0)
            + (int) ($record['infants'] ?? 0);
        if ($expectedGuests > 0 && count($guests) !== $expectedGuests) {
            throw new InvalidArgumentException('Enter the full name of every traveller included in the quote.');
        }
        foreach ($guests as $guest) {
            if (! is_array($guest)
                || trim((string) ($guest['first_name'] ?? '')) === ''
                || trim((string) ($guest['last_name'] ?? '')) === '') {
                throw new InvalidArgumentException('Every traveller must have a first and last name.');
            }
        }

        $manualSupplier = match ($module) {
            'flights' => 'flights',
            'tours' => 'tours',
            'cars' => 'cars',
            default => null,
        };
        if ($manualSupplier !== null && ($record['supplier'] ?? null) === $manualSupplier) {
            $quote = $this->manualQuotes->revalidate($module, $quote);
            $record = $quote['record'];
        }

        // Managed hotel inventory has a separate lock/rack-rate reservation workflow.
        // Never let the generic supplier-quote path bypass that inventory transaction.
        if ($module === 'hotels' && ! empty($quote['managed_inventory'])) {
            return $this->managedHotelReservations->reserve($quote, $customer, $contact, $guests);
        }

        if ($module === 'hotels' && ($record['supplier'] ?? 'hotels') !== 'hotels') {
            if (empty($quote['external_hotel_supplier'])) {
                throw new InvalidArgumentException('External hotel bookings require a verified supplier quote. Please request a fresh quote.');
            }

            $quote = $this->hotelSupplierQuotes->revalidate($quote);
            $record = $quote['record'];
        }

        if ($module === 'cars') {
            $bookingData = $record['booking_data'] ?? [];
            $bookingData['rental_preferences'] = [
                'pickup_location' => trim((string) ($bookingDetails['pickup_location'] ?? '')),
                'pickup_time' => (string) ($bookingDetails['pickup_time'] ?? ''),
                'return_location' => trim((string) ($bookingDetails['return_location'] ?? '')),
                'return_time' => (string) ($bookingDetails['return_time'] ?? ''),
            ];
            if (! empty($bookingDetails['notes'])) {
                $bookingData['customer_notes'] = trim((string) $bookingDetails['notes']);
            }
            $record['booking_data'] = $bookingData;
        } elseif (in_array($module, ['tours', 'hotels'], true) && ! empty($bookingDetails['notes'])) {
            $record['booking_data']['customer_notes'] = trim((string) $bookingDetails['notes']);
        }

        $attributes = array_intersect_key($record, array_flip(self::COLUMNS[$module]));
        $attributes['module_type'] = $module;
        if ($module === 'hotels') {
            $attributes['vat'] ??= '';
            $attributes['tax'] ??= '';
            $attributes['gst'] ??= 0;
        }
        if (in_array($module, ['tours', 'cars'], true)) {
            $attributes['redirect'] ??= '';
            $attributes['booking_additional_notes'] ??= '';
        }
        $attributes['booking_ref_no'] = $this->newReference();
        $attributes['booking_date'] = now()->toDateString();
        $attributes['booking_status'] = 'pending';
        $attributes['payment_status'] = 'unpaid';
        $bookingOwnerId = in_array($module, ['tours', 'cars'], true)
            ? ($customer->getKey() ?? $customer->user_id)
            : $customer->user_id;
        $attributes['user_id'] = (string) $bookingOwnerId;
        $attributes['user_data'] = json_encode([
            'user_id' => (string) $customer->user_id,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'email' => $customer->email,
            'phone' => $customer->phone,
        ], JSON_THROW_ON_ERROR);
        $attributes['guest'] = json_encode($guests, JSON_THROW_ON_ERROR);

        foreach (['booking_data', 'routes', 'room_data'] as $jsonField) {
            if (isset($attributes[$jsonField]) && (is_array($attributes[$jsonField]) || is_object($attributes[$jsonField]))) {
                $attributes[$jsonField] = json_encode($attributes[$jsonField], JSON_THROW_ON_ERROR);
            }
        }

        if (in_array($module, ['hotels', 'tours', 'cars'], true)) {
            $attributes = array_merge($attributes, $contact);
            $country = DB::table('countries')
                ->where('id', $contact['phone_country_code'] ?? null)
                ->first(['phonecode']);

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
            $attributes['phone'] = $nationalNumber;
            $attributes['phone_e164'] = '+'.$dialCode.$nationalNumber;
        }

        $this->assertQuoteRecord($module, $attributes);

        $booking = DB::transaction(function () use ($module, $attributes): LegacyBooking {
            $model = self::MODELS[$module];

            return $model::query()->forceCreate($attributes);
        });

        $this->auditTrail()->record(
            $module,
            (string) $booking->booking_ref_no,
            'booking.created',
            'Customer booking created from a validated quote.',
            null,
            'pending',
            ['supplier' => $booking->supplier, 'amount' => $booking->price_markup, 'currency' => $booking->currency_markup],
            'customer',
            (string) $customer->user_id,
        );

        return $booking;
    }

    private function auditTrail(): BookingAuditTrail
    {
        return app(BookingAuditTrail::class);
    }

    private function assertQuoteRecord(string $module, array $attributes): void
    {
        $required = match ($module) {
            'flights' => ['price_original', 'price_markup', 'currency_original', 'supplier', 'booking_data', 'routes'],
            'hotels' => ['price_original', 'price_markup', 'currency_original', 'supplier', 'hotel_id', 'hotel_name', 'hotel_phone', 'hotel_email', 'hotel_website', 'hotel_address', 'stars', 'room_data', 'location', 'location_cords', 'hotel_img', 'checkin', 'checkout'],
            'tours' => ['tours_id', 'price_markup', 'actual_price', 'currency_original', 'supplier', 'tours_name', 'tour_type', 'tour_img', 'tour_location', 'tour_latitude', 'tour_longitude', 'tour_stars'],
            'cars' => ['car_id', 'price_markup', 'actual_price', 'currency_original', 'currency_markup', 'supplier', 'cars_name', 'car_img', 'car_location', 'car_stars'],
        };

        foreach ($required as $field) {
            if (! array_key_exists($field, $attributes) || $attributes[$field] === null || $attributes[$field] === '') {
                throw new InvalidArgumentException("The verified {$module} quote is missing {$field}.");
            }
        }
    }

    private function newReference(): string
    {
        do {
            $reference = now()->format('Ymd').Str::upper(Str::random(9));
            $exists = collect(self::MODELS)->contains(
                fn (string $model): bool => $model::query()->where('booking_ref_no', $reference)->exists()
            );
        } while ($exists);

        return $reference;
    }
}