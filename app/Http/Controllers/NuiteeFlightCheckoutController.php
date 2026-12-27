<?php

namespace App\Http\Controllers {

use App\Notifications\FlightBookedNotification;
use App\Services\FlightSuppliers\NuiteeBookingAnswer;
use App\Services\FlightSuppliers\NuiteeClient;
use App\Services\FlightSuppliers\StripePaymentCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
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
        // The Stripe payment Nuitee created for this prebook. Kept on the server; the browser only gets what it needs on the pay page.
        session()->put('nuitee_checkout.'.$checkoutKey, [
            'prebook_id' => $prebookId,
            'quote' => $quote,
            'passenger_count' => count($passengers),
            'services' => $services,
            'allowed_services' => $allowed,
            'price' => (float) data_get($prebook, 'price', $quote['verified_amount']),
            'currency' => strtoupper((string) data_get($prebook, 'currency', $quote['verified_currency'])),
            'expires_at' => $sessionExpiry,
        ] + $this->paymentFrom($prebook));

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
        if (!is_array($state)) abort(422, 'This flight checkout has expired. Please search again.');
        // Once the card has been authorised the total is locked in: changing seats now would leave a payment for the old total.
        if ($this->paymentStarted($state)) return redirect()->route('customer.flights.nuitee.payment-choice', ['checkout' => $key]);
        if ((int) ($state['expires_at'] ?? 0) < now()->timestamp) abort(422, 'This flight checkout has expired. Please search again.');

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

        // Also call the airline when the traveller removes extras picked earlier: Nuitee creates a fresh Stripe payment for every change.
        if ($selected !== [] || !empty($state['selected_services'])) {
            try {
                $response = $client->attachServices($state['prebook_id'], $selected, true);
                $updated = data_get($response, 'data.0', []);
                $state['price'] = (float) data_get($updated, 'price', $state['price']);
                $state['currency'] = strtoupper((string) data_get($updated, 'currency', $state['currency']));
                $state['selected_services'] = $selected;
                // Always the newest payment: the one from before the extras were changed is stale.
                $state = $this->paymentFrom($updated, $state) + $state;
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

    /**
     * Final review, and the payment step.
     *
     * With card payments switched on (and Nuitee's Stripe payment ready) the traveller can pay here by card; the call/email
     * option stays beside it. With them off, this page only reviews the booking, exactly as before.
     */
    public function paymentChoice(string $checkout): View|RedirectResponse
    {
        $state = session('nuitee_checkout.'.$checkout);
        if (!is_array($state)) abort(422, 'This flight checkout has expired. Please search again.');
        if (!empty($state['booking'])) return redirect()->route('customer.flights.nuitee.confirmation', ['checkout' => $checkout]);
        // A traveller whose card is already authorised must still be able to finish, even if the timer has run out.
        if (!$this->paymentStarted($state) && (int) ($state['expires_at'] ?? 0) < now()->timestamp) abort(422, 'This flight checkout has expired. Please search again.');

        $payment = $this->paymentView($state);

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
            'payment' => $payment,
            'prebookId' => (string) ($state['prebook_id'] ?? ''),
        ]);
    }

    /**
     * Called by the browser after Stripe has accepted the card. The website then checks the payment with Stripe, and only
     * if it is good asks the airline (through Nuitee) to issue the ticket. Safe to call again: Nuitee returns the existing
     * booking for the same prebook instead of making a second one.
     */
    public function pay(Request $request, NuiteeClient $client, StripePaymentCheck $stripe, string $checkout): JsonResponse
    {
        $state = session('nuitee_checkout.'.$checkout);
        if (!is_array($state)) return $this->payReply('expired', 'This flight checkout has expired. Please search again.', 422);
        if (!empty($state['booking'])) return $this->payReply('booked', 'Your flight is booked.', 200, ['redirect' => route('customer.flights.nuitee.confirmation', ['checkout' => $checkout])]);
        if (!$this->cardPaymentsReady($state)) return $this->payReply('unavailable', 'Card payment is not available for this booking. Please call or email our team.', 404);

        $progress = (string) ($state['payment_status'] ?? '');
        if ($progress === 'failed') return $this->payReply('failed', $this->failedMessage(), 409);
        // The timer covers choosing a fare. A card payment that began just before it ran out (a bank check can take a minute) may still finish.
        if ($progress !== 'authorised' && (int) ($state['expires_at'] ?? 0) + 900 < now()->timestamp) {
            return $this->payReply('expired', 'This flight checkout has expired. Please search again.', 422);
        }

        // The payment reference must be the one Nuitee created for this prebook (and for its latest set of extras).
        $expected = StripePaymentCheck::paymentId((string) $state['secret_key']);
        $given = trim((string) $request->input('payment_intent', ''));
        if (($given === '' && $progress !== 'authorised') || ($given !== '' && $given !== $expected)) {
            return $this->payReply('unpaid', 'That card payment does not match this booking. Please try the payment again.', 422);
        }

        // Never book on the browser's word alone: ask Stripe whether the payment is really good.
        try {
            $status = $stripe->status((string) $state['publishable_key'], (string) $state['secret_key']);
        } catch (Throwable $exception) {
            report($exception);
            return $this->payReply('retry', 'We could not confirm your card payment just now. Please do not pay again. Try once more in a moment.', 202);
        }
        if (!in_array($status, StripePaymentCheck::GOOD_STATUSES, true)) {
            return $this->payReply('unpaid', 'Your card payment was not completed, so nothing has been booked. Please check your card details and try again.', 422);
        }

        // From here on the card is good: whatever happens next, the traveller must never be asked to pay a second time.
        $state['payment_status'] = 'authorised';
        session()->put('nuitee_checkout.'.$checkout, $state);

        $lock = null;
        try {
            $lock = Cache::lock('nuitee-flight-book:'.sha1((string) $state['prebook_id']), 190);
            if (!$lock->get()) {
                return $this->payReply('retry', 'Your booking is already being finished. Please wait a moment and try again. Do not pay again.', 202);
            }
        } catch (Throwable) {
            $lock = null; // A cache without locks must not stop the booking; Nuitee itself also refuses a second booking for one prebook.
        }

        try {
            $response = $client->book([
                'prebookId' => $state['prebook_id'],
                'payment' => ['method' => 'TRANSACTION_ID', 'transactionId' => $state['transaction_id']],
            ], true);
        } catch (Throwable $exception) {
            report($exception);
            $http = (int) $exception->getCode();
            // Nuitee: 400, 401, 403, 404 will never succeed on a retry. 409 (still being processed), 5xx and timeouts can; booking is repeat-safe.
            $final = in_array($http, [400, 401, 403, 404], true);
            Log::warning('nuitee.flight_booking_after_payment_failed', ['prebook_id' => $state['prebook_id'], 'http' => $http, 'final' => $final]);
            if ($final) {
                $state['payment_status'] = 'failed';
                session()->put('nuitee_checkout.'.$checkout, $state);
                return $this->payReply('failed', $this->failedMessage(), 409);
            }
            return $this->payReply('retry', 'Your card payment is accepted, but the airline has not confirmed the ticket yet. Please do not pay again. Press the button to try again.', 202);
        } finally {
            $lock?->release();
        }

        // A 2xx answer means Nuitee holds a booking, whatever shape it came in. Read it tolerantly; never show a paid traveller a failure for it.
        $answer = NuiteeBookingAnswer::from($response);
        if ($answer['state'] === 'failed') {
            Log::warning('nuitee.flight_booking_answer_failed', ['prebook_id' => $state['prebook_id'], 'status' => $answer['status']]);
            $state['payment_status'] = 'failed';
            session()->put('nuitee_checkout.'.$checkout, $state);
            return $this->payReply('failed', $this->failedMessage(), 409);
        }
        if ($answer['id'] === '' && $answer['ref'] === '') {
            // Not understood: write down only the layout of the answer (no values) so it can be matched exactly next time.
            Log::warning('nuitee.flight_booking_answer_not_understood', ['prebook_id' => $state['prebook_id'], 'shape' => NuiteeBookingAnswer::shape($response)]);
        }

        $state['payment_status'] = 'booked';
        $state['booking'] = $answer + ['booked_at' => now()->timestamp];
        session()->put('nuitee_checkout.'.$checkout, $state);
        Log::info('nuitee.flight_booked', ['prebook_id' => $state['prebook_id'], 'booking_id' => $answer['id'], 'booking_ref' => $answer['ref'], 'status' => $answer['status']]);
        $this->tellTheTeam($state);

        return $this->payReply('booked', 'Your flight is booked.', 200, ['redirect' => route('customer.flights.nuitee.confirmation', ['checkout' => $checkout])]);
    }

    /** The "you are booked" page. */
    public function confirmation(string $checkout): View
    {
        $state = session('nuitee_checkout.'.$checkout);
        abort_unless(is_array($state) && !empty($state['booking']), 404);

        return view('travel.flights.booking-confirmed', [
            'quote' => $state['quote'],
            'passengerCount' => $state['passenger_count'],
            'total' => $state['price'],
            'currency' => $state['currency'],
            'extras' => $this->chosenExtras($state),
            'booking' => $state['booking'],
            'prebookId' => (string) ($state['prebook_id'] ?? ''),
        ]);
    }

    /** Whether the traveller has paid, or tried to pay, so the total and extras are locked. */
    private function paymentStarted(array $state): bool
    {
        return !empty($state['booking']) || in_array($state['payment_status'] ?? null, ['authorised', 'booked', 'failed'], true);
    }

    /**
     * The Stripe payment Nuitee created. Nuitee replaces it every time extras change, so this overwrites, never merges:
     * a stale secret would make the traveller pay for the old total. Missing values come back as null, which switches card payment off.
     */
    private function paymentFrom(array $data, array $previous = []): array
    {
        $transaction = trim((string) data_get($data, 'transactionId', ''));
        $secret = trim((string) data_get($data, 'secretKey', ''));
        $publishable = trim((string) data_get($data, 'publishableKey', ''));
        if ($publishable === '') $publishable = trim((string) ($previous['publishable_key'] ?? ''));
        if ($publishable === '') $publishable = trim((string) config('flight_suppliers.stripe_publishable_key', ''));

        return [
            'transaction_id' => $transaction !== '' ? $transaction : null,
            'secret_key' => $secret !== '' ? $secret : null,
            'publishable_key' => $publishable !== '' ? $publishable : null,
        ];
    }

    /** Card payment needs the switch on, and all three of Nuitee's payment values. */
    private function cardPaymentsReady(array $state): bool
    {
        return (bool) config('flight_suppliers.card_payments', false)
            && filled($state['transaction_id'] ?? null) && filled($state['secret_key'] ?? null) && filled($state['publishable_key'] ?? null)
            && str_starts_with((string) $state['publishable_key'], 'pk_')
            && StripePaymentCheck::paymentId((string) $state['secret_key']) !== '';
    }

    /** What the payment box on the review page should show. */
    private function paymentView(array $state): array
    {
        $progress = (string) ($state['payment_status'] ?? '');
        if ($progress === 'failed') return ['mode' => 'failed', 'message' => $this->failedMessage()];
        if (!$this->cardPaymentsReady($state)) return ['mode' => 'off'];
        if ($progress === 'authorised') return ['mode' => 'retry'];

        return [
            'mode' => 'card',
            // Only what Stripe's card form needs. These two values are meant for the traveller's browser.
            'publishable_key' => (string) $state['publishable_key'],
            'client_secret' => (string) $state['secret_key'],
        ];
    }

    private function failedMessage(): string
    {
        return 'We could not complete this booking with the airline. No ticket has been issued. Please do not try to pay again. Call or email our team with the reference below and we will sort it out.';
    }

    private function payReply(string $status, string $message, int $http, array $extra = []): JsonResponse
    {
        return response()->json(['status' => $status, 'message' => $message] + $extra, $http);
    }

    /** A short email to the Umepata team, so a paid booking is never only in Nuitee's dashboard. Never allowed to break the booking. */
    private function tellTheTeam(array $state): void
    {
        $email = (string) config('umepata.contact.email', '');
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return;

        $quote = $state['quote'];
        $slices = $quote['flight']['slices'] ?? [];
        $route = trim(($slices[0]['from'] ?? '').' to '.(end($slices)['to'] ?? ''));
        $details = [
            'Airline' => (string) ($quote['flight']['airline'] ?? ''),
            'Route' => $route,
            'Travellers' => (string) $state['passenger_count'],
            'Paid by card' => $state['currency'].' '.number_format((float) $state['price'], 2),
            'Nuitee status' => (string) ($state['booking']['status'] ?? ''),
            'Nuitee booking id' => (string) $state['booking']['id'],
            'Nuitee booking reference' => (string) $state['booking']['ref'],
            'Airline booking reference (PNR)' => implode(', ', $state['booking']['pnrs']),
            'Nuitee prebook id' => (string) $state['prebook_id'],
        ];

        dispatch(function () use ($email, $details): void {
            try {
                Notification::route('mail', $email)->notify(new FlightBookedNotification($details));
            } catch (Throwable $exception) {
                report($exception);
            }
        })->afterResponse();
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
