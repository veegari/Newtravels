<?php

namespace App\Http\Controllers\Admin;

use App\Repositories\LegacyBookingRepository;
use App\Services\SupplierBookingReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use LogicException;

class SupplierReconciliationController extends \Illuminate\Routing\Controller
{
    public function __invoke(
        string $module,
        string $reference,
        LegacyBookingRepository $bookings,
        SupplierBookingReconciliationService $reconciliation,
    ): RedirectResponse {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer', 403);
        abort_unless(in_array($module, ['flights', 'hotels', 'tours', 'cars'], true), 404);

        $booking = $bookings->findForAdmin($module, $reference);
        Gate::authorize('update', $booking);

        try {
            $result = $reconciliation->reconcile($module, $reference);
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['supplier' => $exception->getMessage()]);
        }

        $message = match ($result['supplier_booking_status'] ?? 'unknown') {
            'confirmed' => 'Supplier confirmed the existing booking.',
            'failed' => 'Supplier confirmed that the booking failed. A retry may now be reviewed.',
            'pending' => 'Supplier still reports the booking as pending. No new booking was submitted.',
            default => 'Supplier status remains unknown. No new booking was submitted.',
        };

        return redirect()->route('admin.bookings.show', [$module, $reference])->with('status', $message);
    }
}
