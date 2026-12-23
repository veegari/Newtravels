<?php

namespace App\Http\Controllers;

use App\Services\FlightSuppliers\NuiteeClient;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Validator;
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
        $quote['requires_acceptance'] = $quote['price_changed'] || ! empty($quote['changes']);
        $quote['verified_at'] = now()->timestamp;
        $quote['expires_at'] = min((int) $quote['expires_at'], now()->addMinutes(10)->timestamp);

        return view('travel.flights.passenger-details', [
            'quoteToken' => Crypt::encryptString(json_encode($quote, JSON_THROW_ON_ERROR)),
            'quote' => $quote,
        ]);
    }

    /** Validate passenger data and show the payment-choice boundary. No passenger data is persisted. */
    public function passengers(Request $request): View
    {
        $token = (string) $request->input('verified_token', '');
        try {
            $quote = $this->decodeToken($token);
        } catch (ValidationException) {
            abort(422, 'This flight selection has expired or is invalid. Please search again.');
        }

        $validator = Validator::make($request->all(), [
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

        if ($validator->fails()) {
            // Render in place. Never redirect with passenger fields, which could flash passport data to session.
            return view('travel.flights.passenger-details', [
                'quoteToken' => $token,
                'quote' => $quote,
                'errors' => $validator->errors(),
            ]);
        }

        $data = $validator->validated();
        if (count($data['passengers']) !== (int) $quote['travellers']) {
            return view('travel.flights.passenger-details', [
                'quoteToken' => $token,
                'quote' => $quote,
                'errors' => new \Illuminate\Support\MessageBag([
                    'passengers' => ['Enter details for each traveller in this booking.'],
                ]),
            ]);
        }

        if (($quote['requires_acceptance'] ?? false) && ! $request->boolean('accept_price_change')) {
            return view('travel.flights.passenger-details', [
                'quoteToken' => $token,
                'quote' => $quote,
                'errors' => new \Illuminate\Support\MessageBag([
                    'accept_price_change' => ['Please review and accept the airline changes before continuing.'],
                ]),
            ]);
        }

        return view('travel.flights.payment-choice', [
            'quote' => $quote,
            'contact' => $data['contact'],
            'passengerCount' => count($data['passengers']),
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
