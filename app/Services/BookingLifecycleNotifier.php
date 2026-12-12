<?php

namespace App\Services;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\TourBooking;
use App\Notifications\BookingLifecycleNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;

class BookingLifecycleNotifier
{
    private const MODELS = [
        'flights' => FlightBooking::class,
        'hotels' => HotelBooking::class,
        'tours' => TourBooking::class,
        'cars' => CarBooking::class,
    ];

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
