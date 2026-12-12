<?php

namespace App\Services;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\TourBooking;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BookingCancellationService
{
    private const MODELS = [
        'flights' => FlightBooking::class,
        'hotels' => HotelBooking::class,
        'tours' => TourBooking::class,
        'cars' => CarBooking::class,
    ];

    public function request(string $module, string $reference, string $userId, string $reason): array
    {
        $model = $this->model($module);

        return DB::transaction(function () use ($model, $module, $reference, $userId, $reason): array {
            $booking = $model::query()->where('booking_ref_no', $reference)
                ->where('user_id', $userId)->lockForUpdate()->first();

            if (! $booking) {
                throw new InvalidArgumentException('The booking could not be found.');
            }

            $data = $this->data($booking);
            if ($module === 'hotels' && ((string) $booking->supplier === 'hotels' || ! empty($data['managed_inventory']) || ($data['source'] ?? null) === 'hotel_twc_managed_inventory')) {
                throw new InvalidArgumentException('Managed hotel inventory cancellation must be handled through its existing reservation process.');
            }
            $current = (string) ($data['cancellation_status'] ?? 'not_requested');
            if (in_array($current, ['requested', 'pending_supplier', 'confirmed', 'unknown'], true)) {
                return $this->result($module, $booking, $data);
            }
            if (in_array((string) $booking->booking_status, ['cancelled', 'failed'], true)) {
                throw new InvalidArgumentException('This booking is already cancelled or failed.');
            }
            if ((string) $booking->payment_status === 'refunded') {
                throw new InvalidArgumentException('This booking has already been refunded.');
            }

            // A booking already submitted to a supplier needs human/provider review.
            // Do not cancel or release inventory based on a customer browser request.
            $data['cancellation_status'] = 'requested';
            $data['cancellation_reason'] = mb_substr(trim($reason), 0, 1000);
            $data['cancellation_requested_at'] = now()->toIso8601String();
            $data['refund_status'] = $data['refund_status'] ?? 'not_requested';
            $booking->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
            $booking->save();

            app(BookingAuditTrail::class)->record(
                $module, $reference, 'cancellation.requested',
                'Customer requested booking cancellation.',
                $current, 'requested', ['reason' => mb_substr(trim($reason), 0, 120)],
                'customer', (string) $userId
            );

            return $this->result($module, $booking, $data);
        });
    }

    /**
     * Staff records a supplier cancellation only after checking the supplier's
     * own portal/support response. This is deliberately not a provider API call.
     */
    public function resolve(
        string $module,
        string $reference,
        string $outcome,
        string $supplierReference,
        string $note
    ): array {
        if (! in_array($outcome, ['confirmed', 'rejected', 'unknown'], true)) {
            throw new InvalidArgumentException('Choose a valid cancellation outcome.');
        }
        if (trim($supplierReference) === '' || trim($note) === '') {
            throw new InvalidArgumentException('A supplier reference and review note are required.');
        }

        $model = $this->model($module);

        return DB::transaction(function () use ($model, $module, $reference, $outcome, $supplierReference, $note): array {
            $booking = $model::query()->where('booking_ref_no', $reference)->lockForUpdate()->first();
            if (! $booking) {
                throw new InvalidArgumentException('The booking could not be found.');
            }

            $data = $this->data($booking);
            if (($data['cancellation_status'] ?? 'not_requested') !== 'requested'
                && ($data['cancellation_status'] ?? '') !== 'pending_supplier'
                && ($data['cancellation_status'] ?? '') !== 'unknown') {
                throw new InvalidArgumentException('There is no open cancellation request to resolve.');
            }

            $from = (string) ($data['cancellation_status'] ?? 'requested');
            $data['cancellation_status'] = $outcome;
            $data['supplier_cancellation_reference'] = mb_substr(trim($supplierReference), 0, 120);
            $data['cancellation_review_note'] = mb_substr(trim($note), 0, 1000);
            $data['cancellation_reviewed_at'] = now()->toIso8601String();

            if ($outcome === 'confirmed') {
                $booking->booking_status = 'cancelled';
                $data['refund_status'] = (string) $booking->payment_status === 'paid'
                    ? 'eligible'
                    : 'not_required';
            }

            $booking->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
            $booking->save();

            app(BookingAuditTrail::class)->record(
                $module, $reference, 'cancellation.'.$outcome,
                'Staff recorded cancellation outcome: '.$outcome.'.',
                $from, $outcome,
                ['reason' => mb_substr(trim($note), 0, 120), 'supplier' => $booking->supplier],
                'staff'
            );

            return $this->result($module, $booking, $data);
        });
    }

    private function model(string $module): string
    {
        if (! isset(self::MODELS[$module])) {
            throw new InvalidArgumentException('Unsupported booking module.');
        }

        return self::MODELS[$module];
    }

    private function data(object $booking): array
    {
        $data = $booking->booking_data ?? [];
        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        return is_array($data) ? $data : [];
    }

    private function result(string $module, object $booking, array $data): array
    {
        return [
            'module' => $module,
            'booking_reference' => (string) $booking->booking_ref_no,
            'booking_status' => (string) $booking->booking_status,
            'payment_status' => (string) $booking->payment_status,
            'cancellation_status' => (string) ($data['cancellation_status'] ?? 'not_requested'),
            'refund_status' => (string) ($data['refund_status'] ?? 'not_requested'),
        ];
    }
}
