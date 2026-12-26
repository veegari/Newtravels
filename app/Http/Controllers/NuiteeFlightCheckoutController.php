<?php

namespace App\Http\Controllers {

use App\Services\FlightSuppliers\NuiteeClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;
use Throwable;

class NuiteeFlightCheckoutController extends \Illuminate\Routing\Controller
{
    /** Verify a public-search offer and show the verified fare, baggage and fare rules. */
    public function select(Request $request, NuiteeClient $client): View
    {
        $data = $request->validate(['checkout_token' => ['required', 'string', 'max:30000']]);
        $quote = $this->decodeToken($data['checkout_token']);

        try {
            $response = $client->verify($quote['offer_id'], $quote['session_id'] ?? null, true);
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['flight' => 'We could not verify this fare with the airline. Please return to search and select a current offer.']);
        }

        $journey = data_get($response, 'data.0.journey', []);
        if (!is_array($journey) || $journey === []) {
            throw ValidationException::withMessages(['flight' => 'The airline did not return a verified itinerary. Please search again.']);
        }

        // Nuitee's current schema returns pricing.display.total as a number, not an amount object.
        $price = data_get($journey, 'pricing.display', []);
        $amount = data_get($price, 'total');
        $currency = strtoupper((string) data_get($price, 'currency', $quote['original_currency']));
        if (!is_numeric($amount) || $currency === '') {
            throw ValidationException::withMessages(['flight' => 'The airline did not return a confirmed fare. Please search again.']);
        }

        // Where "back" goes: the results page this fare was picked from (only ever our own search page).
        $previous = (string) url()->previous();
        $quote['back_url'] = str_starts_with($previous, url('/search/flights')) ? $previous : route('travel.module', 'flights');

        $quote['verified_amount'] = (float) $amount;
        $quote['verified_currency'] = $currency;
        $quote['price_changed'] = $currency !== $quote['original_currency']
            || abs((float) $amount - (float) $quote['original_amount']) > 0.00001;
        $quote['changes'] = data_get($response, 'data.0.changes', []);
        $quote['requires_acceptance'] = $quote['price_changed'] || !empty($quote['changes']);
        $quote['verified_at'] = now()->timestamp;
        $quote['expires_at'] = min((int) $quote['expires_at'], now()->addMinutes(10)->timestamp);
        $quote['fare'] = [
            'family' => data_get($journey, 'fare.family'),
            'mixed_cabin' => (bool) data_get($journey, 'fare.mixedCabin', false),
            'mixed_fare_family' => (bool) data_get($journey, 'fare.mixedFareFamily', false),
            'seats_remaining' => data_get($journey, 'fare.seatsRemaining'),
        ];
        $quote['baggage'] = data_get($journey, 'baggage.included', []);
        $quote['terms'] = data_get($journey, 'terms.summary', []);
        $quote['booking_requirements'] = data_get($journey, 'bookingRequirements', []);
        $quote['segments'] = collect(data_get($journey, 'segments', []))->map(fn ($segment) => [
            'segment_key' => data_get($segment, 'segmentKey'),
            'from' => data_get($segment, 'originCode'),
            'to' => data_get($segment, 'destinationCode'),
            'direction' => data_get($segment, 'direction'),
            'departure' => data_get($segment, 'departureTime'),
            'arrival' => data_get($segment, 'arrivalTime'),
        ])->values()->all();

        return view('travel.flights.passenger-details', [
            'quoteToken' => Crypt::encryptString(json_encode($quote, JSON_THROW_ON_ERROR)),
            'quote' => $quote,
            'expiresAt' => (int) $quote['expires_at'],
        ]);
    }

    /** Validate passenger data, create a Nuitee prebook, then offer available seats and baggage. */
    public function passengers(Request $request, NuiteeClient $client): View|\Illuminate\Http\RedirectResponse
    {
        $token = (string) $request->input('verified_token', '');
        try {
            $quote = $this->decodeToken($token);
        } catch (ValidationException) {
            abort(422, 'This flight selection has expired or is invalid. Please search again.');
        }

        // People type phone numbers with spaces, dashes and a leading 0 ("0712 345 678"). The airline wants digits
        // only, without the trunk 0 (Italy is the exception: its numbers keep the 0 after +39).
        $contact = (array) $request->input('contact', []);
        if (isset($contact['phone_number'])) {
            $digits = preg_replace('/\D+/', '', (string) $contact['phone_number']);
            $contact['phone_number'] = (string) ($digits !== '' && $digits[0] === '0' && ($contact['phone_country_code'] ?? '') !== '39' ? substr($digits, 1) : $digits);
            $request->merge(['contact' => $contact]);
        }

        $documentRequired = data_get($quote, 'booking_requirements.document') === 'required';
        $rules = [
            'verified_token' => ['required', 'string', 'max:30000'],
            'contact.first_name' => ['required', 'string', 'max:80'],
            'contact.last_name' => ['required', 'string', 'max:80'],
            'contact.email' => ['required', 'email', 'max:150'],
            'contact.phone_country_code' => ['required', 'string', 'regex:/^\d{1,4}$/'],
            'contact.phone_number' => ['required', 'string', 'regex:/^\d{6,15}$/'],
            'passengers' => ['required', 'array', 'min:1', 'max:9'],
            'passengers.*.first_name' => ['required', 'string', 'max:80'],
            'passengers.*.last_name' => ['required', 'string', 'max:80'],
            'passengers.*.birthday' => ['required', 'date_format:Y-m-d', 'before:'.now()->subYears(12)->toDateString()],
            'passengers.*.gender' => ['required', 'in:M,F'],
            'passengers.*.nationality' => ['required', 'string', 'size:2', 'alpha'],
            'passengers.*.document_number' => [$documentRequired ? 'required' : 'nullable', 'string', 'max:40'],
            'passengers.*.document_expiry' => [$documentRequired ? 'required' : 'nullable', 'date_format:Y-m-d', 'after:today'],
            'passengers.*.document_issue_country' => [$documentRequired ? 'required' : 'nullable', 'string', 'size:2', 'alpha'],
            'accept_price_change' => ['sometimes', 'accepted'],
        ];
        $validator = Validator::make($request->all(), $rules, [
            'contact.phone_number.regex' => 'Enter the phone number with digits only, 6 to 15 of them.',
            'passengers.*.birthday.before' => 'Online booking is for travellers aged 12 and over. Call us to book younger travellers.',
            'passengers.*.document_expiry.after' => 'The passport must not have expired. Check the expiry date on the passport.',
        ], $this->fieldNames((int) $quote['travellers']));
        $again = fn ($errors) => view('travel.flights.passenger-details', [
            'quoteToken' => $token, 'quote' => $quote, 'errors' => $errors, 'expiresAt' => (int) $quote['expires_at'],
        ]);

        if ($validator->fails()) {
            return $again($validator->errors());
        }
        $data = $validator->validated();

        if (count($data['passengers']) !== (int) $quote['travellers']) {
            return $again(new \Illuminate\Support\MessageBag(['passengers' => ['Enter details for each traveller in this booking.']]));
        }
        if (($quote['requires_acceptance'] ?? false) && !$request->boolean('accept_price_change')) {
            return $again(new \Illuminate\Support\MessageBag(['accept_price_change' => ['Please review and accept the airline changes before continuing.']]));
        }

        $passengers = [];
        foreach (array_values($data['passengers']) as $passenger) {
            $item = [
                'passengerType' => 0,
                'firstName' => $passenger['first_name'],
                'lastName' => $passenger['last_name'],
                'birthday' => $passenger['birthday'],
                'gender' => $passenger['gender'],
            ];
            if (!empty($passenger['nationality'])) $item['nationality'] = strtoupper($passenger['nationality']);
            if ($documentRequired) {
                $item += [
                    'documentType' => 'passport',
                    'documentNumber' => $passenger['document_number'],
                    'documentExpiry' => $passenger['document_expiry'],
                    'documentIssueCountry' => strtoupper($passenger['document_issue_country']),
                ];
            }
            $passengers[] = $item;
        }

        $payload = [
            'offerId' => $quote['offer_id'],
            'usePaymentSdk' => true,
            'contact' => [
                'firstName' => $data['contact']['first_name'],
                'lastName' => $data['contact']['last_name'],
                'email' => $data['contact']['email'],
                'phoneCountryCode' => $data['contact']['phone_country_code'],
                'phoneNumber' => $data['contact']['phone_number'],
            ],
            'passengers' => $passengers,
        ];
        if (!empty($quote['session_id'])) $payload['sessionId'] = $quote['session_id'];

        try {
            $response = $client->prebook($payload, true);
            $prebook = data_get($response, 'data.0', []);
            $prebookId = (string) data_get($prebook, 'prebookId', '');
            if ($prebookId === '') throw new \RuntimeException('Nuitee did not return a prebookId.');
        } catch (Throwable $exception) {
            report($exception);
            return $again(new \Illuminate\Support\MessageBag(['flight' => ['The airline could not reserve this fare. Please return to search and try another offer.']]));
        }

        // Store only the short-lived prebook reference and service catalogue; passenger PII is not stored in Laravel session.
        $checkoutKey = (string) Str::uuid();
        $sessionExpiry = now()->addMinutes(20)->timestamp;
        $services = \App\Support\FlightServiceGroups::normalise((array) data_get($prebook, 'servicesAttachable.groups', []));
        $allowed = [];
        foreach ($services as $groupIndex => $group) {
            foreach (data_get($group, 'services', []) as $service) {
                $id = (string) data_get($service, 'serviceId', '');
                if ($id !== '') $allowed[$id] = ['group' => $groupIndex, 'category' => data_get($service, 'category', data_get($group, 'type'))];
            }
        }
        session()->put('nuitee_checkout.'.$checkoutKey, [
            'prebook_id' => $prebookId,
            'quote' => $quote,
            'passenger_count' => count($passengers),
            'services' => $services,
            'allowed_services' => $allowed,
            'price' => (float) data_get($prebook, 'price', $quote['verified_amount']),
            'currency' => strtoupper((string) data_get($prebook, 'currency', $quote['verified_currency'])),
            'expires_at' => $sessionExpiry,
        ]);

        if (empty($services)) {
            return redirect()->route('customer.flights.nuitee.payment-choice', ['checkout' => $checkoutKey]);
        }

        return view('travel.flights.seat-selection', [
            'checkoutKey' => $checkoutKey,
            'quote' => $quote,
            'serviceGroups' => $services,
            'passengerCount' => count($passengers),
            'travellerNames' => array_map(fn (array $passenger): string => trim($passenger['firstName'].' '.$passenger['lastName']), $passengers),
            'baseAmount' => (float) data_get($prebook, 'price', $quote['verified_amount']),
            'currency' => strtoupper((string) data_get($prebook, 'currency', $quote['verified_currency'])),
            'expiresAt' => $sessionExpiry,
        ]);
    }

    /** Apply the complete chosen ancillary set (or skip) and show the final total/payment boundary. */
    public function services(Request $request, NuiteeClient $client): View|\Illuminate\Http\RedirectResponse
    {
        $key = (string) $request->input('checkout_key', '');
        $state = session('nuitee_checkout.'.$key);
        if (!is_array($state) || (int) ($state['expires_at'] ?? 0) < now()->timestamp) abort(422, 'This flight checkout has expired. Please search again.');

        $selected = [];
        // "Skip extras" sends the same form but means no extras, whatever was picked on the page.
        foreach ($request->boolean('skip') ? [] : (array) $request->input('services', []) as $groupIndex => $byPassenger) {
            foreach ((array) $byPassenger as $passengerIndex => $serviceId) {
                if ($serviceId === '' || $serviceId === null) continue;
                $serviceId = (string) $serviceId;
                $allowed = $state['allowed_services'][$serviceId] ?? null;
                if (!$allowed || (int) $allowed['group'] !== (int) $groupIndex || !is_numeric($passengerIndex)
                    || (int) $passengerIndex < 0 || (int) $passengerIndex >= (int) $state['passenger_count']) {
                    abort(422, 'An unavailable flight extra was selected. Please refresh your selection.');
                }
                $selected[] = ['serviceId' => $serviceId, 'passengerIndex' => (int) $passengerIndex, 'quantity' => 1];
            }
        }

        if ($selected !== []) {
            try {
                $response = $client->attachServices($state['prebook_id'], $selected, true);
                $updated = data_get($response, 'data.0', []);
                $state['price'] = (float) data_get($updated, 'price', $state['price']);
                $state['currency'] = strtoupper((string) data_get($updated, 'currency', $state['currency']));
                $state['selected_services'] = $selected;
                session()->put('nuitee_checkout.'.$key, $state);
            } catch (Throwable $exception) {
                report($exception);
                return view('travel.flights.seat-selection', [
                    'checkoutKey' => $key, 'quote' => $state['quote'], 'serviceGroups' => $state['services'],
                    'passengerCount' => $state['passenger_count'], 'baseAmount' => $state['price'],
                    'currency' => $state['currency'], 'expiresAt' => (int) $state['expires_at'],
                    'errors' => new \Illuminate\Support\MessageBag(['services' => ['The airline could not confirm those extras. Please try again or skip extras.']]),
                ]);
            }
        }

        return redirect()->route('customer.flights.nuitee.payment-choice', ['checkout' => $key]);
    }

    /** Final review only. This page intentionally has no payment or booking action. */
    public function paymentChoice(string $checkout): View
    {
        $state = session('nuitee_checkout.'.$checkout);
        if (!is_array($state) || (int) ($state['expires_at'] ?? 0) < now()->timestamp) abort(422, 'This flight checkout has expired. Please search again.');

        return view('travel.flights.payment-choice', [
            'quote' => $state['quote'],
            'passengerCount' => $state['passenger_count'],
            'total' => $state['price'],
            'currency' => $state['currency'],
            'selectedServices' => $state['selected_services'] ?? [],
            'extras' => $this->chosenExtras($state),
            'checkoutKey' => $checkout,
            'hasExtrasStep' => !empty($state['services']),
            'expiresAt' => (int) $state['expires_at'],
        ]);
    }

    /** The extras the traveller picked, with the airline's names and prices, for the final review. */
    private function chosenExtras(array $state): array
    {
        $catalogue = [];
        foreach ((array) ($state['services'] ?? []) as $group) {
            foreach (data_get($group, 'services', []) as $service) {
                $catalogue[(string) data_get($service, 'serviceId')] = [
                    'service' => $service,
                    'type' => strtoupper((string) data_get($group, 'type', 'EXTRA')),
                    'segmentKey' => data_get($group, 'segmentKey'),
                ];
            }
        }

        $extras = [];
        foreach ((array) ($state['selected_services'] ?? []) as $selected) {
            $entry = $catalogue[(string) $selected['serviceId']] ?? null;
            if ($entry === null) {
                continue;
            }
            $segment = collect($state['quote']['segments'] ?? [])->firstWhere('segment_key', $entry['segmentKey']);
            $price = data_get($entry['service'], 'pricing.display.amount');
            $extras[] = [
                'traveller' => (int) $selected['passengerIndex'] + 1,
                'type' => $entry['type'],
                'name' => (string) data_get($entry['service'], 'metadata.seat.seatNumber', data_get($entry['service'], 'name', 'Extra')),
                'route' => $segment ? $segment['from'].' → '.$segment['to'] : null,
                'price' => is_numeric($price) ? (float) $price : null,
                'currency' => (string) data_get($entry['service'], 'pricing.display.currency', $state['currency']),
            ];
        }

        return $extras;
    }

    /** Readable names for the form fields, so a mistake reads "Traveller 2 date of birth", not "passengers.1.birthday". */
    private function fieldNames(int $travellers): array
    {
        $names = [
            'contact.first_name' => 'contact first name', 'contact.last_name' => 'contact last name',
            'contact.email' => 'contact email', 'contact.phone_country_code' => 'phone country code',
            'contact.phone_number' => 'phone number',
        ];
        for ($i = 0; $i < max($travellers, 1); $i++) {
            $who = 'traveller '.($i + 1);
            $names += [
                "passengers.$i.first_name" => "$who first name", "passengers.$i.last_name" => "$who last name",
                "passengers.$i.birthday" => "$who date of birth", "passengers.$i.gender" => "$who gender",
                "passengers.$i.nationality" => "$who nationality", "passengers.$i.document_number" => "$who passport number",
                "passengers.$i.document_expiry" => "$who passport expiry date", "passengers.$i.document_issue_country" => "$who passport issuing country",
            ];
        }

        return $names;
    }

    private function decodeToken(string $token): array
    {
        try {
            $decoded = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw ValidationException::withMessages(['flight' => 'This flight selection has expired or is invalid. Please search again.']);
        }

        if (!is_array($decoded) || empty($decoded['offer_id']) || empty($decoded['expires_at'])
            || (int) $decoded['expires_at'] < now()->timestamp || empty($decoded['travellers'])
            || !is_array($decoded['flight'] ?? null)) {
            throw ValidationException::withMessages(['flight' => 'This flight selection has expired or is invalid. Please search again.']);
        }
        return $decoded;
    }
}
}
