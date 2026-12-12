<?php

namespace App\Services\ModuleSuppliers;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\LegacyBooking;
use App\Models\LegacyTransaction;
use App\Models\TourBooking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

/**
 * Coordinates verified payments and external supplier reservations for flights,
 * tours and cars. Manual TRIO inventory is confirmed locally after payment.
 */
class ModuleSupplierBookingService
{
    private const MODELS = [
        'flights' => FlightBooking::class,
        'tours' => TourBooking::class,
        'cars' => CarBooking::class,
    ];

    private const LOCAL_SOURCES = [
        'flights' => 'legacy_manual_flights',
        'tours' => 'legacy_manual_tours',
        'cars' => 'legacy_manual_cars',
    ];

    public function __construct(private readonly ModuleSupplierRegistry $suppliers)
    {
    }

    public function confirmPayment(string $module, string $bookingReference, array $payment): array
    {
        $this->assertModule($module);
        $this->assertVerifiedPayment($payment);

        $decision = DB::transaction(function () use ($module, $bookingReference, $payment): array {
            $model = self::MODELS[$module];
            /** @var LegacyBooking|null $booking */
            $booking = $model::query()->where('booking_ref_no', $bookingReference)->lockForUpdate()->first();
            if (! $booking) {
                throw new InvalidArgumentException('The '.$module.' booking could not be found.');
            }

            $this->assertPaymentMatchesBooking($booking, $payment, $module);
            $data = $this->bookingData($booking);
            $state = (string) ($data['supplier_booking_status'] ?? 'awaiting_payment');

            if ((string) $booking->payment_status === 'paid') {
                if ((string) ($booking->transaction_id ?? '') !== (string) $payment['transaction_id']
                    || (string) ($booking->payment_gateway ?? '') !== (string) $payment['gateway']) {
                    throw new InvalidArgumentException('This booking has already been paid using another transaction.');
                }

                return ['booking' => $booking, 'submit' => false, 'state' => $state];
            }

            if ((string) $booking->booking_status !== 'pending') {
                throw new InvalidArgumentException('Only pending '.$module.' bookings can be paid.');
            }

            $this->recordTransaction($booking, $payment, $module);
            $booking->payment_status = 'paid';
            $booking->payment_gateway = (string) $payment['gateway'];
            $booking->transaction_id = (string) $payment['transaction_id'];
            $this->setIfColumnExists($booking, 'payment_date', now()->toDateString());

            if ($this->isLocalInventory($module, $booking, $data)) {
                $data['supplier_booking_status'] = 'not_required';
                $data['payment_confirmed_at'] = now()->toIso8601String();
                $booking->booking_status = 'confirmed';
                $booking->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
                $booking->save();
                app(\App\Services\BookingAuditTrail::class)->record($module, (string) $booking->booking_ref_no, 'payment.verified', 'Payment verified by gateway.', 'unpaid', 'paid', ['gateway' => $payment['gateway'], 'transaction_id' => $payment['transaction_id'], 'amount' => $payment['amount'], 'currency' => $payment['currency']]);
                app(\App\Services\BookingAuditTrail::class)->record($module, (string) $booking->booking_ref_no, 'booking.confirmed_local', 'TRIO-managed inventory booking confirmed after payment.', 'pending', 'confirmed');

                return ['booking' => $booking, 'submit' => false, 'state' => 'not_required'];
            }

            $data['supplier_booking_status'] = 'processing';
            $data['supplier_booking_attempt_key'] = (string) $booking->booking_ref_no;
            $data['supplier_booking_attempts'] = (int) ($data['supplier_booking_attempts'] ?? 0) + 1;
            $data['payment_confirmed_at'] = now()->toIso8601String();
            $booking->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
            $booking->save();
            app(\App\Services\BookingAuditTrail::class)->record($module, (string) $booking->booking_ref_no, 'payment.verified', 'Payment verified by gateway.', 'unpaid', 'paid', ['gateway' => $payment['gateway'], 'transaction_id' => $payment['transaction_id'], 'amount' => $payment['amount'], 'currency' => $payment['currency']]);

            return ['booking' => $booking, 'submit' => true, 'state' => 'processing'];
        });

        if ($decision['submit']) {
            return $this->submitToSupplier($module, $decision['booking']);
        }

        return $this->result($module, $decision['booking'], $decision['state']);
    }

    /** Retry only a definitive provider rejection; never retry an unknown outcome. */
    public function retryFailedBooking(string $module, string $bookingReference): array
    {
        $this->assertModule($module);

        $decision = DB::transaction(function () use ($module, $bookingReference): array {
            $model = self::MODELS[$module];
            $booking = $model::query()->where('booking_ref_no', $bookingReference)->lockForUpdate()->first();
            if (! $booking || (string) $booking->payment_status !== 'paid') {
                throw new InvalidArgumentException('A paid '.$module.' booking is required.');
            }

            $data = $this->bookingData($booking);
            if ($this->isLocalInventory($module, $booking, $data)) {
                throw new InvalidArgumentException('Local inventory bookings do not require supplier retries.');
            }

            $state = (string) ($data['supplier_booking_status'] ?? '');
            if ($state !== 'failed') {
                return ['booking' => $booking, 'submit' => false, 'state' => $state ?: 'unknown'];
            }

            $data['supplier_booking_status'] = 'processing';
            $data['supplier_booking_attempts'] = (int) ($data['supplier_booking_attempts'] ?? 0) + 1;
            $data['supplier_booking_retry_at'] = now()->toIso8601String();
            $data['supplier_booking_attempt_key'] = (string) $booking->booking_ref_no;
            $booking->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
            $booking->save();
            app(\App\Services\BookingAuditTrail::class)->record($module, (string) $booking->booking_ref_no, 'supplier.retry_requested', 'Staff initiated a retry after a definitive supplier failure.', 'failed', 'processing', ['supplier' => $booking->supplier, 'attempt' => $data['supplier_booking_attempts'] ?? null]);

            return ['booking' => $booking, 'submit' => true, 'state' => 'processing'];
        });

        return $decision['submit']
            ? $this->submitToSupplier($module, $decision['booking'])
            : $this->result($module, $decision['booking'], $decision['state']);
    }

    private function submitToSupplier(string $module, LegacyBooking $booking): array
    {
        $data = $this->bookingData($booking);
        app(\App\Services\BookingAuditTrail::class)->record($module, (string) $booking->booking_ref_no, 'supplier.submission_started', 'Supplier booking submission started.', null, 'processing', ['supplier' => $booking->supplier, 'attempt' => $data['supplier_booking_attempts'] ?? null]);
        $supplier = strtolower((string) $booking->supplier);
        $nativePayload = $data['supplier_booking_data'] ?? null;

        if (! is_array($nativePayload)) {
            return $this->storeOutcome($module, $booking, [
                'status' => 'failed',
                'error' => 'The saved supplier booking payload is missing or invalid.',
                'raw_response' => null,
                'pnr' => null,
            ]);
        }

        try {
            $adapter = $this->suppliers->get($module, $supplier);
        } catch (Throwable $exception) {
            report($exception);

            return $this->storeOutcome($module, $booking, [
                'status' => 'failed',
                'error' => 'The configured '.$module.' supplier adapter is unavailable; no supplier request was submitted.',
                'raw_response' => null,
                'pnr' => null,
            ]);
        }

        $nativePayload['_platform'] = [
            'booking_reference' => (string) $booking->booking_ref_no,
            'user_data' => $this->decodeArray($booking->user_data ?? null),
            'guests' => $this->decodeArray($booking->guest ?? null),
            'contact' => [
                'first_name' => (string) ($booking->first_name ?? ''),
                'last_name' => (string) ($booking->last_name ?? ''),
                'email' => (string) ($booking->email ?? ''),
                'phone' => (string) ($booking->phone_e164 ?? $booking->phone ?? ''),
            ],
        ];

        try {
            $response = $adapter->book($nativePayload, (string) $booking->booking_ref_no);
            $status = strtolower((string) ($response['status'] ?? 'unknown'));
            if (! in_array($status, ['confirmed', 'pending', 'failed'], true)) {
                $status = 'unknown';
            }

            return $this->storeOutcome($module, $booking, [
                'status' => $status,
                'pnr' => isset($response['pnr']) ? (string) $response['pnr'] : null,
                'raw_response' => $response['raw_response'] ?? $response,
                'error' => isset($response['error']) ? (string) $response['error'] : null,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->storeOutcome($module, $booking, [
                'status' => 'unknown',
                'pnr' => null,
                'raw_response' => null,
                'error' => 'The supplier outcome is unknown. Reconcile this booking before retrying.',
            ]);
        }
    }

    private function storeOutcome(string $module, LegacyBooking $booking, array $outcome): array
    {
        return DB::transaction(function () use ($module, $booking, $outcome): array {
            $model = self::MODELS[$module];
            $locked = $model::query()->where('booking_id', $booking->booking_id)->lockForUpdate()->firstOrFail();
            $data = $this->bookingData($locked);
            $current = (string) ($data['supplier_booking_status'] ?? 'processing');
            if ($current === 'confirmed') {
                return $this->result($module, $locked, 'confirmed');
            }

            $status = $outcome['status'];
            $data['supplier_booking_status'] = $status;
            $data['supplier_booking_response'] = $outcome['raw_response'];
            $data['supplier_booking_error'] = $outcome['error'];
            $data['supplier_booking_updated_at'] = now()->toIso8601String();
            $locked->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
            // The legacy MySQL enum allows pending/confirmed/cancelled only.
            // Keep supplier rejection in booking_data.supplier_booking_status.
            $locked->booking_status = $status === 'confirmed' ? 'confirmed' : 'pending';
            if ($outcome['pnr'] !== null) {
                $this->setIfColumnExists($locked, 'pnr', $outcome['pnr']);
            }
            $table = $locked->getTable();
            if (Schema::hasColumn($table, 'booking_response')) {
                $locked->booking_response = json_encode($outcome['raw_response'], JSON_THROW_ON_ERROR);
            }
            if (Schema::hasColumn($table, 'error_response')) {
                $locked->error_response = $outcome['error'];
            }
            $locked->save();
            app(\App\Services\BookingAuditTrail::class)->record($module, (string) $locked->booking_ref_no, 'supplier.'.($status === 'confirmed' ? 'confirmed' : ($status === 'failed' ? 'failed' : ($status === 'pending' ? 'pending' : 'unknown'))), 'Supplier returned booking status: '.$status.'.', $current, $status, ['supplier' => $locked->supplier, 'pnr' => $outcome['pnr'] ?? null]);

            return $this->result($module, $locked, $status);
        });
    }

    private function assertModule(string $module): void
    {
        if (! isset(self::MODELS[$module])) {
            throw new InvalidArgumentException('Only flights, tours and cars are supported by this payment workflow.');
        }
    }

    private function isLocalInventory(string $module, LegacyBooking $booking, array $data): bool
    {
        return (string) $booking->supplier === $module
            || ($data['source'] ?? null) === self::LOCAL_SOURCES[$module];
    }

    private function assertVerifiedPayment(array $payment): void
    {
        if (($payment['verified'] ?? false) !== true) {
            throw new InvalidArgumentException('A verified payment confirmation is required.');
        }
        foreach (['transaction_id', 'gateway', 'amount', 'currency'] as $field) {
            if (! isset($payment[$field]) || $payment[$field] === '') {
                throw new InvalidArgumentException("The verified payment is missing {$field}.");
            }
        }
        if (! is_numeric($payment['amount']) || (float) $payment['amount'] <= 0
            || ! preg_match('/^[A-Z]{3}$/', strtoupper((string) $payment['currency']))) {
            throw new InvalidArgumentException('The verified payment amount or currency is invalid.');
        }
    }

    private function assertPaymentMatchesBooking(LegacyBooking $booking, array $payment, string $module): void
    {
        $expectedAmount = (float) str_replace(',', '', (string) $booking->price_markup);
        $expectedCurrency = strtoupper((string) $booking->currency_markup);
        if (abs($expectedAmount - (float) $payment['amount']) > 0.01
            || $expectedCurrency !== strtoupper((string) $payment['currency'])) {
            throw new InvalidArgumentException('The verified payment does not match the '.$module.' booking total.');
        }
    }

    private function recordTransaction(LegacyBooking $booking, array $payment, string $module): void
    {
        if (! Schema::hasTable('transactions')) {
            return;
        }

        $transactionId = (string) $payment['transaction_id'];
        if (Schema::hasColumn('transactions', 'trx_id')) {
            $existing = LegacyTransaction::query()->where('trx_id', $transactionId);
            if (Schema::hasColumn('transactions', 'payment_gateway')) {
                $existing->where('payment_gateway', (string) $payment['gateway']);
            }
            if ($existing->exists()) {
                throw new InvalidArgumentException('This payment transaction has already been recorded.');
            }
        }

        $attributes = [
            'description' => 'Payment for Invoice '.$booking->booking_ref_no,
            'user_id' => (string) $booking->user_id,
            'trx_id' => $transactionId,
            'type' => 'purchase',
            'date' => now()->toDateString(),
            'amount' => (string) $payment['amount'],
            'payment_gateway' => (string) $payment['gateway'],
            'currency' => strtoupper((string) $payment['currency']),
        ];
        $columns = array_filter($attributes, fn ($value, $column) => Schema::hasColumn('transactions', $column), ARRAY_FILTER_USE_BOTH);
        if (isset($columns['trx_id'])) {
            LegacyTransaction::query()->forceCreate($columns);
        }
    }

    private function bookingData(LegacyBooking $booking): array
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

    private function setIfColumnExists(LegacyBooking $booking, string $column, mixed $value): void
    {
        if (Schema::hasColumn($booking->getTable(), $column)) {
            $booking->{$column} = $value;
        }
    }

    private function result(string $module, LegacyBooking $booking, string $status): array
    {
        $data = $this->bookingData($booking);
        return [
            'module' => $module,
            'booking_reference' => (string) $booking->booking_ref_no,
            'payment_status' => (string) $booking->payment_status,
            'booking_status' => (string) $booking->booking_status,
            'supplier_booking_status' => $status,
            'supplier_reference' => $booking->pnr,
            'idempotency_key' => (string) ($data['supplier_booking_attempt_key'] ?? $booking->booking_ref_no),
        ];
    }
}
