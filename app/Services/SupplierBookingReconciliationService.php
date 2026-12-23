<?php

namespace App\Services;

use App\Contracts\SupplierBookingStatusChecker;
use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\LegacyBooking;
use App\Models\TourBooking;
use App\Services\HotelSuppliers\HotelSupplierRegistry;
use App\Services\ModuleSuppliers\ModuleSupplierRegistry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * Checks the status of an already-submitted supplier reservation.
 *
 * This service never calls book(), never changes payment state and never
 * resubmits a booking. Only adapters with a documented lookup capability can
 * be reconciled automatically.
 */
class SupplierBookingReconciliationService
{
    private const MODELS = [
        'flights' => FlightBooking::class,
        'hotels' => HotelBooking::class,
        'tours' => TourBooking::class,
        'cars' => CarBooking::class,
    ];

    public function __construct(
        private readonly HotelSupplierRegistry $hotelSuppliers,
        private readonly ModuleSupplierRegistry $moduleSuppliers,
    ) {
    }

    public function canReconcile(string $module, string $reference): bool
    {
        try {
            [$booking, $adapter] = $this->loadBookingAndAdapter($module, $reference);
            $data = $this->bookingData($booking);

            return (string) $booking->payment_status === 'paid'
                && in_array($data['supplier_booking_status'] ?? '', ['processing', 'pending', 'unknown'], true)
                && $adapter instanceof SupplierBookingStatusChecker;
        } catch (Throwable) {
            return false;
        }
    }

    public function reconcile(string $module, string $reference): array
    {
        [$booking, $adapter] = $this->loadBookingAndAdapter($module, $reference);

        if ((string) $booking->payment_status !== 'paid') {
            throw new InvalidArgumentException('Only paid bookings can be reconciled with a supplier.');
        }

        $data = $this->bookingData($booking);
        $state = (string) ($data['supplier_booking_status'] ?? '');
        if (! in_array($state, ['processing', 'pending', 'unknown'], true)) {
            throw new InvalidArgumentException('Only pending or uncertain supplier bookings can be reconciled.');
        }

        if (! $adapter instanceof SupplierBookingStatusChecker) {
            throw new LogicException('This supplier adapter does not provide a documented booking-status lookup. Contact the supplier using the platform booking reference.');
        }

        $payload = $data['supplier_booking_data'] ?? [];
        if (! is_array($payload)) {
            throw new InvalidArgumentException('The saved supplier booking data is unavailable for reconciliation.');
        }

        $payload['_platform_supplier_response'] = $data['supplier_booking_response'] ?? [];

        app(\App\Services\BookingAuditTrail::class)->record($module, $reference, 'supplier.reconciliation_started', 'Supplier status lookup started; no new booking was submitted.', $state, $state, ['supplier' => $booking->supplier]);

        try {
            $response = $adapter->checkBookingStatus($payload, $reference);
            $status = strtolower((string) ($response['status'] ?? 'unknown'));
            if (! in_array($status, ['confirmed', 'pending', 'failed', 'cancelled', 'unknown'], true)) {
                $status = 'unknown';
            }
            $error = isset($response['error']) ? (string) $response['error'] : null;
            $raw = $response['raw_response'] ?? $response;
            $pnr = isset($response['pnr']) ? (string) $response['pnr'] : null;
            $ticketData = $response['ticket_data'] ?? null;
            $bookingId = $response['booking_id'] ?? null;
            $bookingRef = $response['booking_ref'] ?? null;
            $ticketIssued = (bool) ($response['ticket_issued'] ?? false);
        } catch (Throwable $exception) {
            report($exception);
            $status = 'unknown';
            $error = 'Supplier status could not be retrieved. No new booking was submitted.';
            $raw = null;
            $pnr = null;
            $ticketData = null;
            $bookingId = null;
            $bookingRef = null;
            $ticketIssued = false;
        }

        return $this->storeResult($module, $booking, [
            'status' => $status,
            'error' => $error,
            'raw_response' => $raw,
            'pnr' => $pnr,
            'ticket_data' => $ticketData,
            'booking_id' => $bookingId,
            'booking_ref' => $bookingRef,
            'ticket_issued' => $ticketIssued,
        ]);
    }

    /** @return array{0: LegacyBooking, 1: object} */
    private function loadBookingAndAdapter(string $module, string $reference): array
    {
        if (! isset(self::MODELS[$module])) {
            throw new InvalidArgumentException('Unsupported booking module.');
        }

        $model = self::MODELS[$module];
        $booking = $model::query()->where('booking_ref_no', $reference)->first();
        if (! $booking) {
            throw new InvalidArgumentException('The booking could not be found.');
        }

        $data = $this->bookingData($booking);
        if ($module === 'hotels') {
            if ((string) $booking->supplier === 'hotels'
                || ! empty($data['managed_inventory'])
                || ($data['source'] ?? null) === 'hotel_twc_managed_inventory') {
                throw new InvalidArgumentException('Managed hotel inventory does not use external supplier reconciliation.');
            }
            $adapter = $this->hotelSuppliers->get((string) $booking->supplier);
        } else {
            $adapter = $this->moduleSuppliers->get($module, (string) $booking->supplier);
        }

        return [$booking, $adapter];
    }

    private function storeResult(string $module, LegacyBooking $booking, array $outcome): array
    {
        return DB::transaction(function () use ($module, $booking, $outcome): array {
            $model = self::MODELS[$module];
            $locked = $model::query()
                ->where('booking_id', $booking->booking_id)
                ->lockForUpdate()
                ->firstOrFail();
            $data = $this->bookingData($locked);

            if (in_array(($data['supplier_booking_status'] ?? ''), ['confirmed', 'cancelled'], true)) {
                return $this->result($module, $locked, (string) $data['supplier_booking_status']);
            }

            $status = $outcome['status'];
            $data['supplier_booking_status'] = $status;
            $data['supplier_booking_reconciled_at'] = now()->toIso8601String();
            $data['supplier_booking_reconciliation_count'] = (int) ($data['supplier_booking_reconciliation_count'] ?? 0) + 1;
            $data['supplier_booking_updated_at'] = now()->toIso8601String();
            $data['supplier_booking_response'] = $outcome['raw_response'];
            $data['supplier_booking_error'] = $outcome['error'];
            if (! empty($outcome['booking_id'])) $data['supplier_booking_id'] = $outcome['booking_id'];
            if (! empty($outcome['booking_ref'])) $data['supplier_booking_ref'] = $outcome['booking_ref'];
            if (array_key_exists('ticket_data', $outcome) && $outcome['ticket_data'] !== null) $data['supplier_ticket_data'] = $outcome['ticket_data'];
            if (! empty($outcome['ticket_issued'])) $data['supplier_ticket_issued_at'] = $data['supplier_ticket_issued_at'] ?? now()->toIso8601String();
            $locked->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
            $locked->booking_status = match ($status) {
                'confirmed' => 'confirmed',
                'cancelled' => 'cancelled',
                'failed' => 'pending',
                default => 'pending',
            };

            if ($outcome['pnr'] !== null) {
                $locked->pnr = $outcome['pnr'];
            }
            $table = $locked->getTable();
            if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'booking_response')) {
                $locked->booking_response = json_encode($outcome['raw_response'], JSON_THROW_ON_ERROR);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'error_response')) {
                $locked->error_response = $outcome['error'];
            }
            $locked->save();
            app(\App\Services\BookingAuditTrail::class)->record($module, (string) $locked->booking_ref_no, 'supplier.reconciliation_result', 'Supplier status lookup returned: '.$status.'.', null, $status, ['supplier' => $locked->supplier, 'pnr' => $outcome['pnr'] ?? null, 'reconciliation_count' => $data['supplier_booking_reconciliation_count']]);

            return $this->result($module, $locked, $status);
        });
    }

    private function bookingData(LegacyBooking $booking): array
    {
        $value = $booking->booking_data;
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    private function result(string $module, LegacyBooking $booking, string $status): array
    {
        return [
            'module' => $module,
            'booking_reference' => (string) $booking->booking_ref_no,
            'payment_status' => (string) $booking->payment_status,
            'booking_status' => (string) $booking->booking_status,
            'supplier_booking_status' => $status,
            'supplier_reference' => $booking->pnr,
            'supplier_booking_id' => $data['supplier_booking_id'] ?? null,
            'supplier_booking_ref' => $data['supplier_booking_ref'] ?? null,
            'ticket_issued' => ! empty($data['supplier_ticket_issued_at']),
            'supplier_booking_id' => $data['supplier_booking_id'] ?? null,
            'ticket_issued' => ! empty($data['supplier_ticket_issued_at']),
        ];
    }
}
