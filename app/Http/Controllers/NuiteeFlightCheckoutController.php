<?php

namespace App\Http\Controllers;

use App\Services\FlightSuppliers\NuiteeClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;
use Throwable;

class NuiteeFlightCheckoutController extends \Illuminate\Routing\Controller
{
    /** Verify a public-search offer and show passenger details. This is read-only. */
    public function select(Request $request, NuiteeClient $client): View
    {
        $data = $request->validate(['checkout_token' => ['required', 'string', 'max:30000']]);
        $quote = $this->decodeToken($data['checkout_token']);

        try {
            $response = $client->verify($quote['offer_id'], $quote['session_id'] ?? null, true);
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'flight' => 'We could not verify this fare with the airline. Please return to search and select a current offer.',
            ]);
        }

        $journey = data_get($response, 'data.0.journey', data_get($response, 'data.0', []));
        if (! is_array($journey) || $journey === []) {
            throw ValidationException::withMessages(['flight' => 'The airline did not return a verified itinerary. Please search again.']);
        }

        $price = data_get($journey, 'pricing.display.total', data_get($journey, 'pricing.total', []));
        $amount = data_get($price, 'amount', is_numeric($price) ? $price : null);
        $currency = strtoupper((string) data_get($price, 'currency', $quote['original_currency']));
        if (! is_numeric($amount) || $currency === '') {
            throw ValidationException::withMessages(['flight' => 'The airline did not return a confirmed fare. Please search again.']);
        }

        $quote['verified_amount'] = (float) $amount;
        $quote['verified_currency'] = $currency;
        $quote['price_changed'] = $currency !== $quote['original_currency']
            || abs((float) $amount - (float) $quote['original_amount']) > 0.00001;
        $quote['changes'] = data_get($response, 'data.0.changes', []);
        $quote['verified_at'] = now()->timestamp;
        $quote['expires_at'] = min((int) $quote['expires_at'], now()->addMinutes(10)->timestamp);

        return view('travel.flights.passenger-details', [
            'quoteToken' => Crypt::encryptString(json_encode($quote, JSON_THROW_ON_ERROR)),
            'quote' => $quote,
        ]);
    }

    /** Validate passenger data and show the payment-choice boundary. No data is persisted. */
    public function passengers(Request $request): View
    {
        $data = $request->validate([
            'verified_token' => ['required', 'string', 'max:30000'],
            'contact.first_name' => ['required', 'string', 'max:80'],
            'contact.last_name' => ['required', 'string', 'max:80'],
            'contact.email' => ['required', 'email', 'max:150'],
            'contact.phone_country_code' => ['required', 'string', 'regex:/^\d{1,4}$/'],
            'contact.phone_number' => ['required', 'string', 'regex:/^\d{6,15}$/'],
            'passengers' => ['required', 'array', 'min:1', 'max:9'],
            'passengers.*.first_name' => ['required', 'string', 'max:80'],
            'passengers.*.last_name' => ['required', 'string', 'max:80'],
            'passengers.*.birthday' => ['required', 'date_format:Y-m-d', 'before:today'],
            'passengers.*.gender' => ['required', 'in:M,F'],
            'passengers.*.nationality' => ['required', 'string', 'size:2', 'alpha'],
            'passengers.*.document_number' => ['required', 'string', 'max:40'],
            'passengers.*.document_expiry' => ['required', 'date_format:Y-m-d', 'after:today'],
            'passengers.*.document_issue_country' => ['required', 'string', 'size:2', 'alpha'],
            'accept_price_change' => ['sometimes', 'accepted'],
        ]);

        $quote = $this->decodeToken($data['verified_token']);
        if (count($data['passengers']) !== (int) $quote['travellers']) {
            throw ValidationException::withMessages(['passengers' => 'Enter details for each traveller in this booking.']);
        }
        if (($quote['price_changed'] ?? false) && ! $request->boolean('accept_price_change')) {
            throw ValidationException::withMessages(['accept_price_change' => 'Please accept the updated airline fare before continuing.']);
        }

        $passengers = array_map(fn (array $passenger): array => [
            'first_name' => trim($passenger['first_name']),
            'last_name' => trim($passenger['last_name']),
            'birthday' => $passenger['birthday'],
            'gender' => $passenger['gender'],
            'nationality' => strtoupper($passenger['nationality']),
            'document_type' => 'passport',
            'document_number' => trim($passenger['document_number']),
            'document_expiry' => $passenger['document_expiry'],
            'document_issue_country' => strtoupper($passenger['document_issue_country']),
        ], $data['passengers']);

        return view('travel.flights.payment-choice', [
            'quote' => $quote,
            'contact' => $data['contact'],
            'passengers' => $passengers,
            'reference' => 'UMEPATA-'.strtoupper(bin2hex(random_bytes(4))),
        ]);
    }

    private function decodeToken(string $token): array
    {
        try {
            $decoded = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw ValidationException::withMessages(['flight' => 'This flight selection has expired or is invalid. Please search again.']);
        }

        if (! is_array($decoded) || empty($decoded['offer_id']) || empty($decoded['expires_at'])
            || (int) $decoded['expires_at'] < now()->timestamp || empty($decoded['travellers'])
            || ! is_array($decoded['flight'] ?? null)) {
            throw ValidationException::withMessages(['flight' => 'This flight selection has expired or is invalid. Please search again.']);
        }

        return $decoded;
    }
}
