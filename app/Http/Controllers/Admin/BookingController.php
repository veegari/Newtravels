<?php

namespace App\Http\Controllers\Admin;

use App\Models\FlightBooking;
use App\Services\BookingCancellationService;
use App\Services\StripeRefundService;
use App\Repositories\LegacyBookingRepository;
use App\Services\HotelSuppliers\HotelSupplierBookingService;
use App\Services\ModuleSuppliers\ModuleSupplierBookingService;
use App\Services\SupplierBookingReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

class BookingController extends \Illuminate\Routing\Controller
{
    public function index(Request $request, LegacyBookingRepository $bookings): View
    {
        $this->authorizeStaff('viewAny', FlightBooking::class);

        $filters = $request->validate([
            'reference' => ['nullable', 'string', 'max:100'],
            'module' => ['nullable', 'in:flights,hotels,tours,cars'],
            'booking_status' => ['nullable', 'in:pending,confirmed,cancelled,failed'],
            'payment_status' => ['nullable', 'in:paid,unpaid,refunded,failed,disputed'],
            'supplier_booking_status' => ['nullable', 'in:not_recorded,not_required,awaiting_payment,processing,confirmed,pending,cancelled,failed,unknown'],
            'cancellation_status' => ['nullable', 'in:not_requested,requested,pending_supplier,confirmed,rejected,unknown'],
            'refund_status' => ['nullable', 'in:not_requested,eligible,processing,succeeded,failed,unknown,not_required'],
            'supplier' => ['nullable', 'string', 'max:100'],
            'booking_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $all = $bookings->forAdmin($filters);
        $perPage = 25;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $items = $all->forPage($page, $perPage)->values();
        $paginator = new LengthAwarePaginator(
            $items,
            $all->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.bookings.index', [
            'bookings' => $paginator,
            'filters' => $filters,
            'summary' => [
                'total' => $all->count(),
                'paid' => $all->where('payment_status', 'paid')->count(),
                'awaitingSupplier' => $all->filter(fn ($booking) => in_array(
                    $this->bookingData($booking)['supplier_booking_status'] ?? '',
                    ['processing', 'pending', 'unknown'],
                    true
                ))->count(),
                'supplierFailed' => $all->filter(fn ($booking) => ($this->bookingData($booking)['supplier_booking_status'] ?? '') === 'failed')->count(),
                'cancellationOpen' => $all->filter(fn ($booking) => in_array($this->bookingData($booking)['cancellation_status'] ?? '', ['requested', 'pending_supplier', 'unknown'], true))->count(),
                'refundOpen' => $all->filter(fn ($booking) => in_array($this->bookingData($booking)['refund_status'] ?? '', ['eligible', 'processing', 'unknown'], true))->count(),
            ],
        ]);
    }

    public function show(string $module, string $reference, LegacyBookingRepository $bookings, SupplierBookingReconciliationService $reconciliation): View
    {
        $this->authorizeStaff('viewAny', FlightBooking::class);
        abort_unless(in_array($module, ['flights', 'hotels', 'tours', 'cars'], true), 404);

        $booking = $bookings->findForAdmin($module, $reference);
        Gate::authorize('view', $booking);

        return view('admin.bookings.show', [
            'booking' => $booking,
            'module' => $module,
            'bookingData' => $this->bookingData($booking),
            'userData' => $this->decodeArray($booking->user_data ?? null),
            'guestData' => $this->decodeArray($booking->guest ?? null),
            'canRetry' => Gate::allows('update', $booking),
            'canManage' => Gate::allows('update', $booking),
            'canReconcile' => Gate::allows('update', $booking) && $reconciliation->canReconcile($module, $reference),
            'auditEvents' => Schema::hasTable('booking_audit_events')
                ? DB::table('booking_audit_events')->where('module', $module)->where('booking_reference', $reference)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()
                : collect(),
        ]);
    }



    public function confirmAccommodationAvailability(
        string $module,
        string $reference,
        Request $request,
        LegacyBookingRepository $bookings,
        \App\Services\BookingLifecycleNotifier $notifier,
        \App\Services\BookingAuditTrail $audit,
    ): RedirectResponse {
        $this->authorizeStaff('viewAny', FlightBooking::class);
        abort_unless($module === 'hotels', 404);

        $booking = $bookings->findForAdmin($module, $reference);
        Gate::authorize('update', $booking);
        abort_if((string) $booking->payment_status === 'paid', 422, 'This booking is already paid.');

        $validated = $request->validate([
            'payment_instructions' => ['required', 'string', 'min:5', 'max:5000'],
            'payment_deadline' => ['nullable', 'date', 'after:now'],
        ]);

        // Save on a fresh copy of the row: the copy found above carries the page-only "booking_module" label,
        // which is not a database column and would make the save fail.
        $wasConfirmed = false;
        DB::transaction(function () use ($booking, $reference, $validated, &$wasConfirmed): void {
            $locked = $booking::query()
                ->where('booking_ref_no', $reference)
                ->lockForUpdate()
                ->firstOrFail();
            abort_if((string) $locked->payment_status === 'paid', 422, 'This booking is already paid.');

            $data = $this->bookingData($locked);
            $wasConfirmed = ! empty($data['availability_confirmed_at']);
            $data['availability_confirmed_at'] = $data['availability_confirmed_at'] ?? now()->toIso8601String();
            $data['availability_confirmed_by'] = (string) Auth::user()->getAuthIdentifier();
            $data['payment_instructions'] = $validated['payment_instructions'];
            $data['payment_deadline'] = $validated['payment_deadline'] ?? null;
            $locked->forceFill([
                'booking_data' => json_encode($data, JSON_THROW_ON_ERROR),
            ])->save();
        });

        $audit->record(
            $module,
            $reference,
            $wasConfirmed ? 'availability.confirmation_resent' : 'availability.confirmed',
            $wasConfirmed ? 'Staff resent availability confirmation and payment instructions.' : 'Staff manually confirmed accommodation availability and sent payment instructions.',
            $wasConfirmed ? 'availability_confirmed' : 'pending_availability',
            'availability_confirmed',
            ['payment_deadline' => $validated['payment_deadline'] ?? null],
            'staff',
            (string) Auth::user()->getAuthIdentifier(),
        );

        $emailSent = $notifier->sendAvailabilityConfirmed($module, $reference);
        return redirect()->route('admin.bookings.show', [$module, $reference])
            ->with($emailSent ? 'status' : 'warning', $emailSent
                ? 'Availability confirmed. Payment instructions have been emailed to the customer. The booking remains unpaid.'
                : 'Availability was recorded, but the email could not be sent. Check the customer email and Resend configuration, then submit again to resend.');
    }

    public function markHotelBookingPaid(
        string $module,
        string $reference,
        LegacyBookingRepository $bookings,
        \App\Services\BookingLifecycleNotifier $notifier,
        \App\Services\BookingAuditTrail $audit,
    ): RedirectResponse {
        $this->authorizeStaff('viewAny', FlightBooking::class);
        abort_unless($module === 'hotels', 404);

        $booking = $bookings->findForAdmin($module, $reference);
        Gate::authorize('update', $booking);

        request()->validate(['payment_status' => ['required', 'in:paid']]);

        $result = DB::transaction(function () use ($booking, $reference): array {
            $locked = $booking::query()
                ->where('booking_ref_no', $reference)
                ->lockForUpdate()
                ->firstOrFail();

            if ((string) $locked->payment_status === 'paid') {
                return ['changed' => false, 'booking' => $locked];
            }

            abort_unless((string) $locked->payment_status === 'unpaid', 422, 'Only unpaid accommodation bookings can be manually marked as paid.');

            $data = $this->bookingData($locked);
            $data['payment_confirmation_method'] = 'manual_admin';
            $data['payment_confirmed_at'] = now()->toIso8601String();
            $data['manual_payment_marked_at'] = now()->toIso8601String();
            $data['manual_payment_marked_by'] = (string) Auth::user()->getAuthIdentifier();

            $locked->forceFill([
                'payment_status' => 'paid',
                'booking_status' => 'confirmed',
                'payment_gateway' => 'manual',
                'booking_data' => json_encode($data, JSON_THROW_ON_ERROR),
            ])->save();

            return ['changed' => true, 'booking' => $locked];
        });

        if ($result['changed']) {
            $audit->record(
                $module,
                $reference,
                'payment.manually_confirmed',
                'Staff manually recorded accommodation payment and confirmed the booking.',
                'unpaid',
                'paid',
                ['gateway' => 'manual', 'amount' => $result['booking']->price_markup, 'currency' => $result['booking']->currency_markup],
                'staff',
                (string) Auth::user()->getAuthIdentifier(),
            );

            $emailSent = $notifier->sendPaymentReceived($module, $reference);
            return redirect()->route('admin.bookings.show', [$module, $reference])
                ->with($emailSent ? 'status' : 'warning', $emailSent
                    ? 'Payment recorded, booking confirmed, and the customer payment confirmation email sent.'
                    : 'Payment was recorded and the booking confirmed, but the email could not be sent. Use Send / resend invoice by email after checking the customer email and Resend configuration.');
        }

        return redirect()->route('admin.bookings.show', [$module, $reference])
            ->with('status', 'This booking is already marked as paid. No duplicate payment email was sent.');
    }

    public function sendAccommodationInvoice(
        string $module,
        string $reference,
        LegacyBookingRepository $bookings,
        \App\Services\BookingLifecycleNotifier $notifier,
    ): RedirectResponse {
        $this->authorizeStaff('viewAny', FlightBooking::class);
        abort_unless($module === 'hotels', 404);

        $booking = $bookings->findForAdmin($module, $reference);
        Gate::authorize('update', $booking);

        if (! $notifier->sendInvoice($module, $reference)) {
            return back()->withErrors(['invoice' => 'The invoice email could not be sent. Check that the booking has a valid customer email address and Resend is configured.']);
        }

        return redirect()->route('admin.bookings.show', [$module, $reference])
            ->with('status', 'Booking invoice emailed to the customer.');
    }

    public function publicAccommodationInvoice(
        string $module,
        string $reference,
        LegacyBookingRepository $bookings,
    ): View {
        abort_unless($module === 'hotels', 404);
        $booking = $bookings->findForAdmin($module, $reference);

        return view('emails.booking-invoice-page', [
            'booking' => $booking,
            'module' => $module,
            'bookingData' => $this->bookingData($booking),
        ]);
    }

    public function retrySupplier(
        string $module,
        string $reference,
        LegacyBookingRepository $bookings,
        HotelSupplierBookingService $hotelBookings,
        ModuleSupplierBookingService $moduleBookings,
    ): RedirectResponse {
        $this->authorizeStaff('viewAny', FlightBooking::class);
        abort_unless(in_array($module, ['flights', 'hotels', 'tours', 'cars'], true), 404);

        $booking = $bookings->findForAdmin($module, $reference);
        Gate::authorize('update', $booking);

        try {
            $result = $module === 'hotels'
                ? $hotelBookings->retryFailedBooking($reference)
                : $moduleBookings->retryFailedBooking($module, $reference);
        } catch (InvalidArgumentException|LogicException $exception) {
            return back()->withErrors(['supplier' => $exception->getMessage()]);
        }

        $status = $result['supplier_booking_status'] ?? 'unknown';
        $message = match ($status) {
            'confirmed' => 'Supplier booking confirmed successfully.',
            'pending', 'processing' => 'Supplier booking is still awaiting confirmation. Check again later.',
            'unknown' => 'The supplier outcome is unknown. Reconcile with the supplier before attempting another submission.',
            default => 'The supplier booking remains unsuccessful. Review the supplier response before retrying.',
        };

        return redirect()->route('admin.bookings.show', [$module, $reference])->with('status', $message);
    }

    public function resolveCancellation(string $module, string $reference, Request $request, LegacyBookingRepository $bookings, BookingCancellationService $cancellations, \App\Services\BookingLifecycleNotifier $notifier): RedirectResponse
    {
        $this->authorizeStaff('viewAny', FlightBooking::class);
        $booking = $bookings->findForAdmin($module, $reference);
        Gate::authorize('update', $booking);
        $validated = $request->validate([
            'outcome' => ['required', 'in:confirmed,rejected,unknown'],
            'supplier_reference' => ['required', 'string', 'max:120'],
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $result = $cancellations->resolve($module, $reference, $validated['outcome'], $validated['supplier_reference'], $validated['note']);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['cancellation' => $exception->getMessage()]);
        }

        $notifier->send($module, $reference, 'Booking cancellation update', 'Your cancellation request status is now '.$result['cancellation_status'].'.');
        return redirect()->route('admin.bookings.show', [$module, $reference])
            ->with('status', 'Cancellation status recorded: '.$result['cancellation_status'].'.');
    }

    public function refundCancellation(string $module, string $reference, LegacyBookingRepository $bookings, StripeRefundService $refunds, \App\Services\BookingLifecycleNotifier $notifier): RedirectResponse
    {
        $this->authorizeStaff('viewAny', FlightBooking::class);
        $booking = $bookings->findForAdmin($module, $reference);
        Gate::authorize('update', $booking);

        try {
            $result = $refunds->requestFullRefund($module, $reference);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['refund' => $exception->getMessage()]);
        }

        $message = match ($result['refund_status']) {
            'succeeded' => 'Stripe confirmed the refund successfully.',
            'processing' => 'The refund is processing. Payment status will change to refunded only after Stripe confirms success.',
            'unknown' => 'The refund outcome is unknown. Reconcile it in Stripe before taking further action.',
            default => 'Stripe did not complete the refund. Review the gateway response before further action.',
        };

        $notifier->send($module, $reference, 'Booking refund update', 'Your refund status is now '.$result['refund_status'].'.');
        return redirect()->route('admin.bookings.show', [$module, $reference])->with('status', $message);
    }

    private function authorizeStaff(string $ability, mixed $arguments): void
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer', 403);
        Gate::authorize($ability, $arguments);
    }

    private function bookingData(object $booking): array
    {
        return $this->decodeArray($booking->booking_data ?? null);
    }

    private function decodeArray(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }
}
