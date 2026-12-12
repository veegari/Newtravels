<?php

namespace App\Http\Controllers\Webhooks;

use App\Services\StripeRefundService;

use App\Http\Controllers\Controller;
use App\Services\HotelSuppliers\HotelSupplierBookingService;
use App\Services\ModuleSuppliers\ModuleSupplierBookingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class StripeWebhookController extends \Illuminate\Routing\Controller
{
    public function __invoke(
        Request $request,
        HotelSupplierBookingService $hotelBookings,
        ModuleSupplierBookingService $moduleBookings,
        StripeRefundService $refunds,
    ): JsonResponse
    {
        $payload = $request->getContent();
        $signature = (string) $request->header('Stripe-Signature', '');
        $secret = (string) config('services.stripe.webhook_secret', '');

        if ($secret === '' || ! $this->validSignature($payload, $signature, $secret)) {
            return response()->json(['message' => 'Invalid Stripe webhook signature.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return response()->json(['message' => 'Invalid webhook payload.'], Response::HTTP_BAD_REQUEST);
        }

        $eventType = (string) ($event['type'] ?? '');
        if ($eventType === 'refund.updated') {
            $refund = $event['data']['object'] ?? [];
            if (is_array($refund) && $refunds->applyVerifiedRefundEvent($refund)) {
                $status = (string) ($refund['status'] ?? 'processing');
                if (in_array($status, ['succeeded', 'failed', 'canceled'], true)) {
                    $module = strtolower((string) ($refund['metadata']['module'] ?? ''));
                    $reference = (string) ($refund['metadata']['booking_reference'] ?? '');
                    app(\App\Services\BookingLifecycleNotifier::class)->send(
                        $module,
                        $reference,
                        'Booking refund update',
                        'Your Stripe refund status is now '.($status === 'canceled' ? 'cancelled' : $status).'.'
                    );
                }
            }
            return response()->json(['received' => true]);
        }
        if (! in_array($eventType, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            return response()->json(['received' => true, 'ignored' => true]);
        }

        $session = $event['data']['object'] ?? [];
        if (! is_array($session) || ($session['object'] ?? '') !== 'checkout.session') {
            return response()->json(['message' => 'Invalid Checkout Session event.'], Response::HTTP_BAD_REQUEST);
        }
        if (($session['mode'] ?? '') !== 'payment') {
            return response()->json(['received' => true, 'ignored' => true]);
        }

        // A completed Checkout Session can still be unpaid when delayed payment
        // methods are enabled. Only paid sessions may trigger fulfilment.
        if (($session['payment_status'] ?? '') !== 'paid') {
            return response()->json(['received' => true, 'ignored' => true]);
        }

        $reference = (string) (
            $session['metadata']['booking_reference']
            ?? $session['metadata']['booking_ref_no']
            ?? $session['client_reference_id']
            ?? ''
        );
        $amountTotal = $session['amount_total'] ?? null;
        $currency = strtoupper((string) ($session['currency'] ?? ''));
        $transactionId = is_string($session['payment_intent'] ?? null)
            ? (string) $session['payment_intent']
            : '';

        if ($reference === '' || ! is_numeric($amountTotal) || ! str_starts_with($transactionId, 'pi_') || $currency === '') {
            return response()->json(['message' => 'The paid Checkout Session is missing booking or payment details.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $module = strtolower((string) ($session['metadata']['module'] ?? 'hotels'));
        if (! in_array($module, ['hotels', 'flights', 'tours', 'cars'], true)) {
            return response()->json(['message' => 'The Checkout Session module is invalid.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $payment = [
            'verified' => true,
            'gateway' => 'stripe',
            'transaction_id' => $transactionId,
            'amount' => $this->majorAmount((int) $amountTotal, $currency),
            'currency' => $currency,
        ];

        try {
            $result = $module === 'hotels'
                ? $hotelBookings->confirmPayment($reference, $payment)
                : $moduleBookings->confirmPayment($module, $reference, $payment);
        } catch (InvalidArgumentException $exception) {
            // 4xx responses stop Stripe retrying a permanently invalid mapping.
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json(['received' => true, 'booking' => $result]);
    }

    private function validSignature(string $payload, string $header, string $secret): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key !== '' && $value !== '') {
                $parts[$key][] = $value;
            }
        }

        $timestamp = (int) ($parts['t'][0] ?? 0);
        $tolerance = (int) config('services.stripe.webhook_tolerance', 300);
        if ($timestamp <= 0 || abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        foreach ($parts['v1'] ?? [] as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    private function majorAmount(int $minorAmount, string $currency): float
    {
        $zeroDecimal = [
            'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
            'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
        ];
        $multiplier = in_array($currency, $zeroDecimal, true)
            ? 1
            : (in_array($currency, ['BHD', 'JOD', 'KWD', 'OMR', 'TND'], true) ? 1000 : 100);

        return $minorAmount / $multiplier;
    }
}
