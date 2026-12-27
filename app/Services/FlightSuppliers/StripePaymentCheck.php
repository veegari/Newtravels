<?php

namespace App\Services\FlightSuppliers;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Asks Stripe whether the traveller's card payment really went through, before we ask the airline to issue the ticket.
 *
 * Nuitee's documentation warns that booking before Stripe has confirmed "may create an unpaid reservation", and that
 * its booking call does not check which payment it is given. So the website checks first. This uses only the public
 * (publishable) key and the payment's client secret, the same two things the browser already holds. It is the lookup
 * Stripe documents for browsers ("retrieve a PaymentIntent with its client secret"). No Stripe secret key is involved.
 */
class StripePaymentCheck
{
    /** A card payment is good to book when it is paid, or authorised and waiting for Nuitee to capture it. */
    public const GOOD_STATUSES = ['succeeded', 'requires_capture'];

    /** The id inside a client secret: "pi_123_secret_abc" is payment "pi_123". */
    public static function paymentId(string $clientSecret): string
    {
        $id = strstr($clientSecret, '_secret_', true);

        return $id === false ? '' : $id;
    }

    /**
     * Stripe's status for the payment, for example "succeeded" or "requires_payment_method".
     *
     * @throws RuntimeException when Stripe could not be asked, so the caller can tell "not paid" from "could not check"
     */
    public function status(string $publishableKey, string $clientSecret): string
    {
        $id = self::paymentId($clientSecret);
        if ($id === '' || ! preg_match('/^pi_[A-Za-z0-9]+$/', $id)) {
            throw new RuntimeException('The payment reference is not a Stripe payment.');
        }

        $response = Http::baseUrl('https://api.stripe.com/v1')
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(20)
            ->withBasicAuth($publishableKey, '')
            ->get('/payment_intents/'.$id, ['client_secret' => $clientSecret]);

        if (! $response->successful()) {
            throw new RuntimeException('Stripe could not confirm the payment (HTTP '.$response->status().').', $response->status());
        }

        $status = (string) $response->json('status', '');
        if ($status === '' || (string) $response->json('id', '') !== $id) {
            throw new RuntimeException('Stripe returned an unexpected answer for the payment.');
        }

        return $status;
    }
}
