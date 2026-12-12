<?php

namespace App\Services;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\TourBooking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;
use Throwable;

class StripeRefundService
{
    private const MODELS = [
        'flights' => FlightBooking::class,
        'hotels' => HotelBooking::class,
        'tours' => TourBooking::class,
        'cars' => CarBooking::class,
    ];

    public function requestFullRefund(string $module, string $reference): array
    {
        $secret = (string) config('services.stripe.secret', '');
        if ($secret === '') {
            throw new InvalidArgumentException('Stripe is not configured; no refund request was submitted.');
        }

        $model = $this->model($module);
        $decision = DB::transaction(function () use ($model, $module, $reference): array {
            $booking = $model::query()->where('booking_ref_no', $reference)->lockForUpdate()->first();
            if (! $booking) {
                throw new InvalidArgumentException('The booking could not be found.');
            }
            $data = $this->data($booking);
            if ($module === 'hotels' && ((string) $booking->supplier === 'hotels' || ! empty($data['managed_inventory']) || ($data['source'] ?? null) === 'hotel_twc_managed_inventory')) {
                throw new InvalidArgumentException('Managed hotel inventory refunds must follow the existing payment process.');
            }
            if (($data['cancellation_status'] ?? '') !== 'confirmed') {
                throw new InvalidArgumentException('A confirmed cancellation is required before refund.');
            }

            $state = (string) ($data['refund_status'] ?? 'not_requested');
            if (in_array($state, ['processing', 'succeeded', 'unknown'], true)) {
                return ['submit' => false, 'booking' => $booking, 'state' => $state];
            }
            if ((string) $booking->payment_status !== 'paid'
                || strtolower((string) $booking->payment_gateway) !== 'stripe'
                || ! str_starts_with((string) $booking->transaction_id, 'pi_')) {
                throw new InvalidArgumentException('A paid Stripe booking is required before refund.');
            }
            if (! in_array($state, ['eligible', 'not_requested'], true)) {
                throw new InvalidArgumentException('The refund is not eligible for processing.');
            }

            $amount = (float) str_replace(',', '', (string) $booking->price_markup);
            $currency = strtolower((string) $booking->currency_markup);
            if ($amount <= 0 || ! preg_match('/^[a-z]{3}$/', $currency)) {
                throw new InvalidArgumentException('The saved booking amount or currency is invalid.');
            }
            $upperCurrency = strtoupper($currency);
            $multiplier = in_array($upperCurrency, ['BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','VND','VUV','XAF','XOF','XPF'], true) ? 1 : (in_array($upperCurrency, ['BHD','JOD','KWD','OMR','TND'], true) ? 1000 : 100);
            $minor = (int) round($amount * $multiplier);
            if (abs(($minor / $multiplier) - $amount) > 0.00001) {
                throw new InvalidArgumentException('The booking amount cannot be represented in Stripe currency minor units.');
            }

            $data['refund_status'] = 'processing';
            $data['refund_requested_at'] = now()->toIso8601String();
            $data['stripe_refund_idempotency_key'] = hash('sha256', 'booking-refund:'.$module.':'.$reference);
            $booking->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
            $booking->save();

            app(BookingAuditTrail::class)->record($module, $reference, 'refund.requested', 'Full Stripe refund request submitted.', 'eligible', 'processing', ['gateway' => 'stripe', 'amount' => $amount, 'currency' => strtoupper($currency)], 'staff');

            return [
                'submit' => true, 'booking' => $booking, 'state' => 'processing',
                'amount' => $minor, 'currency' => $currency,
                'key' => $data['stripe_refund_idempotency_key'],
            ];
        });

        if (! $decision['submit']) {
            return $this->result($module, $decision['booking'], $decision['state']);
        }

        try {
            $response = Http::asForm()->withBasicAuth($secret, '')
                ->withHeaders(['Idempotency-Key' => $decision['key']])
                ->post('https://api.stripe.com/v1/refunds', [
                    'payment_intent' => $decision['booking']->transaction_id,
                    'amount' => $decision['amount'],
                    'metadata[booking_reference]' => $reference,
                    'metadata[module]' => $module,
                ]);
        } catch (ConnectionException $exception) {
            report($exception);
            return $this->storeOutcome($module, $reference, 'unknown', null, 'Stripe refund outcome is unknown. Reconcile in Stripe before any further request.');
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return $this->storeOutcome($module, $reference, 'failed', null, 'Stripe rejected the refund request.');
        }

        $refund = $response->json();
        if ((string) ($refund['payment_intent'] ?? '') !== (string) $decision['booking']->transaction_id
            || ! is_numeric($refund['amount'] ?? null)
            || (int) $refund['amount'] !== (int) $decision['amount']
            || strtolower((string) ($refund['currency'] ?? '')) !== strtolower((string) $decision['currency'])
            || trim((string) ($refund['id'] ?? '')) === '') {
            return $this->storeOutcome($module, $reference, 'unknown', null, 'Stripe returned refund details that do not match the requested booking refund. Reconcile in Stripe before further action.');
        }

        $state = match ($refund['status'] ?? '') {
            'succeeded' => 'succeeded',
            'pending' => 'processing',
            'failed', 'canceled' => 'failed',
            default => 'unknown',
        };

        return $this->storeOutcome($module, $reference, $state, $refund['id'] ?? null, $state === 'unknown' ? 'Stripe returned an unrecognized refund state.' : null);
    }

    /** Call only from the already signature-verified Stripe webhook controller. */
    public function applyVerifiedRefundEvent(array $refund): bool
    {
        $refundId = (string) ($refund['id'] ?? '');
        $reference = (string) ($refund['metadata']['booking_reference'] ?? '');
        $module = strtolower((string) ($refund['metadata']['module'] ?? ''));
        if ($refundId === '' || $reference === '' || ! isset(self::MODELS[$module])) {
            return false;
        }

        $model = self::MODELS[$module];
        $booking = $model::query()->where('booking_ref_no', $reference)->first();
        if (! $booking || strtolower((string) $booking->payment_gateway) !== 'stripe'
            || (string) ($refund['payment_intent'] ?? '') !== (string) $booking->transaction_id) {
            return false;
        }

        $data = $this->data($booking);
        if (($data['cancellation_status'] ?? '') !== 'confirmed'
            || ! in_array(($data['refund_status'] ?? ''), ['processing', 'unknown'], true)) {
            return false;
        }

        $expectedCurrency = strtolower((string) $booking->currency_markup);
        $eventCurrency = strtolower((string) ($refund['currency'] ?? ''));
        $expectedAmount = (float) str_replace(',', '', (string) $booking->price_markup);
        $eventAmount = $refund['amount'] ?? null;
        if ($eventCurrency !== $expectedCurrency || ! is_numeric($eventAmount)
            || (int) $eventAmount !== $this->toStripeMinorAmount($expectedAmount, strtoupper($expectedCurrency))) {
            return false;
        }

        $existingRefundId = (string) ($data['stripe_refund_id'] ?? '');
        if ($existingRefundId !== '' && $existingRefundId !== $refundId) {
            return false;
        }

        $status = match ($refund['status'] ?? '') {
            'succeeded' => 'succeeded',
            'failed', 'canceled' => 'failed',
            default => 'processing',
        };
        $this->storeOutcome($module, $reference, $status, $refundId, null);

        return true;
    }

    private function storeOutcome(string $module, string $reference, string $state, ?string $refundId, ?string $error): array
    {
        $model = $this->model($module);
        $booking = DB::transaction(function () use ($model, $module, $reference, $state, $refundId, $error) {
            $booking = $model::query()->where('booking_ref_no', $reference)->lockForUpdate()->firstOrFail();
            $data = $this->data($booking);
            $current = (string) ($data['refund_status'] ?? 'not_requested');
            if (in_array($current, ['succeeded', 'failed'], true)) {
                return $booking;
            }
            $data['refund_status'] = $state;
            $data['refund_updated_at'] = now()->toIso8601String();
            if ($refundId) {
                $data['stripe_refund_id'] = $refundId;
            }
            if ($error) {
                $data['refund_error'] = $error;
            } else {
                unset($data['refund_error']);
            }
            if ($state === 'succeeded') {
                $booking->payment_status = 'refunded';
                $data['refunded_at'] = now()->toIso8601String();
            }
            $booking->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
            $booking->save();
            app(BookingAuditTrail::class)->record($module, $reference, 'refund.'.$state, 'Stripe refund status: '.$state.'.', null, $state, ['gateway' => 'stripe', 'reason' => $error ?? ''], 'system');
            return $booking;
        });

        $finalState = (string) ($this->data($booking)['refund_status'] ?? $state);
        return $this->result($module, $booking, $finalState);
    }

    private function toStripeMinorAmount(float $amount, string $currency): int
    {
        $zeroDecimal = [
            'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
            'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
        ];
        $threeDecimal = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];
        $multiplier = in_array($currency, $zeroDecimal, true)
            ? 1
            : (in_array($currency, $threeDecimal, true) ? 1000 : 100);

        return (int) round($amount * $multiplier);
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

    private function result(string $module, object $booking, string $state): array
    {
        $data = $this->data($booking);
        return [
            'module' => $module,
            'booking_reference' => (string) $booking->booking_ref_no,
            'payment_status' => (string) $booking->payment_status,
            'refund_status' => $state,
            'refund_reference' => $data['stripe_refund_id'] ?? null,
        ];
    }
}
