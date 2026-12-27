<?php

namespace App\Services;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\TourBooking;
use App\Notifications\BookingLifecycleNotification;
use App\Notifications\AccommodationOrderReceivedNotification;
use App\Notifications\AccommodationAvailabilityConfirmedNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Throwable;

class BookingLifecycleNotifier
{
    private const MODELS = [
        'flights' => FlightBooking::class,
        'hotels' => HotelBooking::class,
        'tours' => TourBooking::class,
        'cars' => CarBooking::class,
    ];



    public function sendOrderReceived(string $module, string $reference): bool
    {
        try {
            if ($module !== 'hotels') {
                return false;
            }

            $booking = HotelBooking::query()->where('booking_ref_no', $reference)->first();
            if (! $booking) {
                return false;
            }

            $userData = $booking->user_data ?? [];
            if (is_string($userData)) {
                $userData = json_decode($userData, true) ?: [];
            }
            $email = trim((string) ($booking->email ?? (is_array($userData) ? ($userData['email'] ?? '') : '')));
            if ($email === '') {
                $email = trim((string) DB::table('users')->where('user_id', $booking->user_id)->value('email'));
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return false;
            }

            $bookingData = $booking->booking_data ?? [];
            if (is_string($bookingData)) {
                $bookingData = json_decode($bookingData, true) ?: [];
            }
            $roomData = $booking->room_data ?? [];
            if (is_string($roomData)) {
                $roomData = json_decode($roomData, true) ?: [];
            }
            $firstRoom = is_array($roomData) ? ($roomData[0] ?? []) : [];
            $details = [
                'customer_name' => trim((string) ($booking->first_name ?? '').' '.(string) ($booking->last_name ?? '')),
                'property_name' => (string) ($booking->hotel_name ?? 'Accommodation'),
                'room_name' => (string) ($firstRoom['room_name'] ?? ($bookingData['room_category'] ?? '')),
                'reference' => $reference,
                'amount' => trim((string) ($booking->currency_markup ?? $booking->currency_original ?? '').' '.(string) ($booking->price_markup ?? '')),
                'checkin' => (string) ($booking->checkin ?? ''),
                'checkout' => (string) ($booking->checkout ?? ''),
                'guest_count' => (int) ($booking->adults ?? 0) + (int) ($booking->childs ?? 0),
                'room_count' => (int) ($bookingData['quantity'] ?? ($firstRoom['room_qaunitity'] ?? 1)),
            ];

            Notification::route('mail', $email)->notify(
                new AccommodationOrderReceivedNotification($details)
            );

            return true;
        } catch (Throwable $exception) {
            report($exception);
            return false;
        }
    }


    public function sendAvailabilityConfirmed(string $module, string $reference): bool
    {
        try {
            if ($module !== 'hotels') {
                return false;
            }
            $booking = HotelBooking::query()->where('booking_ref_no', $reference)->first();
            if (! $booking) {
                return false;
            }
            $userData = $booking->user_data ?? [];
            if (is_string($userData)) {
                $userData = json_decode($userData, true) ?: [];
            }
            $email = trim((string) ($booking->email ?? (is_array($userData) ? ($userData['email'] ?? '') : '')));
            if ($email === '') {
                $email = trim((string) DB::table('users')->where('user_id', $booking->user_id)->value('email'));
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return false;
            }
            $data = $booking->booking_data ?? [];
            if (is_string($data)) {
                $data = json_decode($data, true) ?: [];
            }
            Notification::route('mail', $email)->notify(
                new \App\Notifications\\AccommodationAvailabilityConfirmedNotification([
                    'customer_name' => trim((string) ($booking->first_name ?? '').' '.(string) ($booking->last_name ?? '')),
                    'property_name' => (string) ($booking->hotel_name ?? 'Accommodation'),
                    'reference' => $reference,
                    'amount' => trim((string) ($booking->currency_markup ?? $booking->currency_original ?? '').' '.(string) ($booking->price_markup ?? '')),
                    'checkin' => (string) ($booking->checkin ?? ''),
                    'checkout' => (string) ($booking->checkout ?? ''),
                    'payment_instructions' => (string) ($data['payment_instructions'] ?? ''),
                    'payment_deadline' => (string) ($data['payment_deadline'] ?? ''),
                ])
            );
            return true;
        } catch (Throwable $exception) {
            report($exception);
            return false;
        }
    }

    public function sendInvoice(string $module, string $reference): bool
    {
        return $this->sendAccommodationEmail($module, $reference, false);
    }

    public function sendPaymentReceived(string $module, string $reference): bool
    {
        return $this->sendAccommodationEmail($module, $reference, true);
    }

    private function sendAccommodationEmail(string $module, string $reference, bool $paymentReceived): bool
    {
        try {
            if ($module !== 'hotels') {
                return false;
            }

            $booking = HotelBooking::query()->where('booking_ref_no', $reference)->first();
            if (! $booking) {
                return false;
            }

            $userData = $booking->user_data ?? [];
            if (is_string($userData)) {
                $userData = json_decode($userData, true) ?: [];
            }

            $email = trim((string) ($booking->email ?? (is_array($userData) ? ($userData['email'] ?? '') : '')));
            if ($email === '') {
                $email = trim((string) DB::table('users')->where('user_id', $booking->user_id)->value('email'));
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return false;
            }

            $bookingData = $booking->booking_data ?? [];
            if (is_string($bookingData)) {
                $bookingData = json_decode($bookingData, true) ?: [];
            }

            $details = [
                'customer_name' => trim((string) ($booking->first_name ?? ($userData['first_name'] ?? '')).' '.(string) ($booking->last_name ?? ($userData['last_name'] ?? ''))),
                'property_name' => (string) ($booking->hotel_name ?? 'Accommodation'),
                'reference' => $reference,
                'amount' => trim((string) ($booking->currency_markup ?? $booking->currency_original ?? '').' '.(string) ($booking->price_markup ?? '')),
                'checkin' => (string) ($booking->checkin ?? ''),
                'checkout' => (string) ($booking->checkout ?? ''),
                'payment_status' => (string) ($booking->payment_status ?? 'unpaid'),
                'booking_status' => (string) ($booking->booking_status ?? 'pending'),
            ];

            $invoiceUrl = URL::temporarySignedRoute(
                'customer.bookings.invoice.public',
                now()->addDays(30),
                ['module' => 'hotels', 'reference' => $reference],
            );

            Notification::route('mail', $email)->notify(
                new \App\Notifications\BookingInvoiceNotification(
                    $details,
                    $invoiceUrl,
                    $paymentReceived,
                )
            );

            return true;
        } catch (Throwable $exception) {
            report($exception);
            return false;
        }
    }

    public function send(string $module, string $reference, string $subject, string $message): void
    {
        try {
            $model = self::MODELS[$module] ?? null;
            if (! $model) {
                return;
            }

            $booking = $model::query()->where('booking_ref_no', $reference)->first();
            $userData = $booking?->user_data ?? [];
            if (is_string($userData)) {
                $userData = json_decode($userData, true) ?: [];
            }
            $email = trim((string) ($booking?->email ?? (is_array($userData) ? ($userData['email'] ?? '') : '')));
            if ($email === '' && $booking) {
                $ownerColumn = in_array($module, ['tours', 'cars'], true) ? 'id' : 'user_id';
                $email = trim((string) DB::table('users')->where($ownerColumn, $booking->user_id)->value('email'));
            }
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            Notification::route('mail', $email)->notify(
                new BookingLifecycleNotification($module, $reference, $subject, $message)
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
