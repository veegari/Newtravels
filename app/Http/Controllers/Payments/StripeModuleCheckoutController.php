<?php

namespace App\Http\Controllers\Payments;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\TourBooking;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Services\GuestBookingIdentity;
use Illuminate\Support\Facades\Http;

class StripeModuleCheckoutController extends \Illuminate\Routing\Controller
{
    private const MODELS = [
        'flights' => FlightBooking::class,
        'tours' => TourBooking::class,
        'cars' => CarBooking::class,
    ];

    public function __invoke(Request $request, string $module, string $reference): RedirectResponse
    {
        abort_unless(isset(self::MODELS[$module]), 404);
        $customer = $request->user() ?? app(GuestBookingIdentity::class)->resolve($request);

        $model = self::MODELS[$module];
        $ownerId = in_array($module, ['tours', 'cars'], true) && $customer instanceof \\App\\Models\\LegacyUser ? $customer->id : $customer->user_id;
        $booking = $model::query()
            ->where('booking_ref_no', $reference)
            ->where('user_id', (string) $ownerId)
            ->firstOrFail();

        $data = $this->bookingData($booking);
        if ((string) $booking->payment_status === 'paid') {
            return redirect()->route('customer.bookings.show', ['module' => $module, 'reference' => $reference]);
        }
        if ((string) $booking->booking_status !== 'pending') {
            abort(422, 'Only pending bookings can be paid.');
        }

        $secret = (string) config('services.stripe.secret', '');
        if ($secret === '') {
            abort(503, 'Stripe payments are not configured.');
        }

        $existingId = (string) ($data['stripe_checkout_session_id'] ?? '');
        if ($existingId !== '') {
            try {
                $existing = Http::withBasicAuth($secret, '')
                    ->get('https://api.stripe.com/v1/checkout/sessions/'.urlencode($existingId));
            } catch (ConnectionException) {
                abort(503, 'The existing Stripe checkout session could not be checked. Please retry shortly.');
            }

            if ($existing->successful()) {
                $session = $existing->json();
                if (($session['status'] ?? '') === 'open' && ! empty($session['url'])) {
                    return redirect()->away($session['url']);
                }
                if (($session['status'] ?? '') === 'complete') {
                    return redirect()->route('customer.bookings.show', ['module' => $module, 'reference' => $reference]);
                }
            } elseif ($existing->status() !== 404) {
                abort(503, 'Stripe could not verify the previous checkout session.');
            }
        }

        $currency = strtoupper((string) $booking->currency_markup);
        $amount = (float) str_replace(',', '', (string) $booking->price_markup);
        if (! preg_match('/^[A-Z]{3}$/', $currency) || $amount <= 0) {
            abort(422, 'The saved booking total or currency is invalid.');
        }

        $zeroDecimal = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
        $threeDecimal = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];
        $wholeUnitTwoDecimal = ['ISK', 'UGX'];
        $precision = in_array($currency, $zeroDecimal, true) || in_array($currency, $wholeUnitTwoDecimal, true)
            ? 0
            : (in_array($currency, $threeDecimal, true) ? 3 : 2);
        if (abs($amount - round($amount, $precision)) > 0.00001) {
            abort(422, 'The saved booking total uses an unsupported fractional amount for this Stripe currency.');
        }
        $multiplier = in_array($currency, $zeroDecimal, true) ? 1 : (in_array($currency, $threeDecimal, true) ? 1000 : 100);
        $minorAmount = (int) round($amount * $multiplier);

        $attempt = (int) ($data['stripe_checkout_attempts'] ?? 0) + 1;
        $bookingUrl = route('customer.bookings.show', ['module' => $module, 'reference' => $reference], true);
        $userData = $this->decodeArray($booking->user_data ?? null);
        $email = (string) ($booking->email ?? $userData['email'] ?? $customer->email ?? '');
        $itemName = match ($module) {
            'flights' => 'Flight booking',
            'tours' => (string) ($booking->tours_name ?: 'Tour booking'),
            'cars' => (string) ($booking->cars_name ?: 'Car rental booking'),
        };

        try {
            $response = Http::asForm()
                ->withBasicAuth($secret, '')
                ->withHeaders(['Idempotency-Key' => hash('sha256', $module.'-checkout:'.$reference.':'.$attempt)])
                ->post('https://api.stripe.com/v1/checkout/sessions', [
                    'mode' => 'payment',
                    'client_reference_id' => $reference,
                    'customer_email' => $email,
                    'success_url' => $bookingUrl.'?payment=processing',
                    'cancel_url' => $bookingUrl.'?payment=cancelled',
                    'metadata[booking_reference]' => $reference,
                    'metadata[module]' => $module,
                    'line_items[0][price_data][currency]' => strtolower($currency),
                    'line_items[0][price_data][unit_amount]' => $minorAmount,
                    'line_items[0][price_data][product_data][name]' => $itemName,
                    'line_items[0][quantity]' => 1,
                ]);
        } catch (ConnectionException) {
            abort(503, 'Stripe checkout could not be reached. Please retry shortly.');
        }

        if (! $response->successful() || empty($response->json('id')) || empty($response->json('url'))) {
            report(new \RuntimeException('Stripe Checkout Session creation failed: HTTP '.$response->status()));
            abort(502, 'Stripe could not start the payment session.');
        }

        $data['stripe_checkout_session_id'] = (string) $response->json('id');
        $data['stripe_checkout_attempts'] = $attempt;
        $data['stripe_checkout_expires_at'] = $response->json('expires_at');
        $booking->booking_data = json_encode($data, JSON_THROW_ON_ERROR);
        $booking->save();

        return redirect()->away((string) $response->json('url'));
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
