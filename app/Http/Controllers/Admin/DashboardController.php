<?php

namespace App\Http\Controllers\Admin;

use App\Models\FlightBooking;
use App\Repositories\LegacyBookingRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends \Illuminate\Routing\Controller
{
    public function __invoke(LegacyBookingRepository $bookings): View
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer', 403);
        Gate::authorize('viewAny', FlightBooking::class);

        $all = $bookings->forAdmin();
        $decode = static function (mixed $value): array {
            if (is_string($value)) {
                $value = json_decode($value, true);
            }

            return is_array($value) ? $value : [];
        };
        $dataFor = static fn ($booking): array => $decode($booking->booking_data ?? null);

        return view('admin.dashboard', [
            'summary' => [
                'total' => $all->count(),
                'paid' => $all->where('payment_status', 'paid')->count(),
                'awaitingPayment' => $all->filter(fn ($booking) => in_array($booking->payment_status ?? '', ['unpaid', 'pending'], true))->count(),
                'awaitingSupplier' => $all->filter(fn ($booking) => in_array($dataFor($booking)['supplier_booking_status'] ?? '', ['processing', 'pending', 'unknown'], true))->count(),
                'supplierFailed' => $all->filter(fn ($booking) => ($dataFor($booking)['supplier_booking_status'] ?? '') === 'failed')->count(),
                'cancellations' => $all->filter(fn ($booking) => in_array($dataFor($booking)['cancellation_status'] ?? '', ['requested', 'pending_supplier', 'unknown'], true))->count(),
                'refunds' => $all->filter(fn ($booking) => in_array($dataFor($booking)['refund_status'] ?? '', ['eligible', 'processing', 'unknown'], true))->count(),
            ],
            'moduleCounts' => $all->countBy('booking_module'),
            'recentBookings' => $all->take(8)->values(),
            'bookingDataFor' => $dataFor,
        ]);
    }
}
