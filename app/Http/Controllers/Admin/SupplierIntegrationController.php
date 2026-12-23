<?php

namespace App\Http\Controllers\Admin;

use App\Models\FlightBooking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SupplierIntegrationController extends \Illuminate\Routing\Controller
{
    private const PROVIDERS = [
        'ratehawk' => [
            'name' => 'RateHawk',
            'module' => 'Hotels',
            'environment' => ['sandbox', 'test', 'production'],
            'fields' => ['key_id' => 'API Key ID', 'api_key' => 'API Key'],
            'description' => 'Accommodation search, rates and reservations through Emerging Travel Group.',
        ],
        'duffel' => [
            'name' => 'Duffel',
            'module' => 'Flights',
            'environment' => ['test', 'live'],
            'fields' => ['access_token' => 'Access token'],
            'description' => 'Duffel flight offers, live fare refresh and airline orders. Configure separate test and live access tokens.',
        ],
        'travel_terminus' => [
            'name' => 'Travel Terminus',
            'module' => 'Flights',
            'environment' => ['stage', 'production'],
            'fields' => ['api_key' => 'API key', 'secret_key' => 'Secret key'],
            'description' => 'GDS, airline and NDC flight search and branded fares. Revalidation and booking remain locked until their full API specifications are verified.',
        ],
        'flightota' => [
            'name' => 'FlightOTA',
            'module' => 'Flights',
            'environment' => ['sandbox', 'production'],
            'fields' => ['api_key' => 'API key', 'api_secret' => 'API secret'],
            'description' => 'Flight search, price confirmation, fare rules, booking, ticketing and after-sales through FlightOTA. Sandbox certification is required before production activation.',
        ],
        'welltravel' => [
            'name' => 'Welltravel',
            'module' => 'Flights',
            'environment' => ['production'],
            'fields' => ['client_id' => 'OAuth Client ID', 'client_secret' => 'OAuth Client Secret'],
            'description' => 'Welltravel flight inventory and booking API. Uses Welltravel supplier inventory directly; no GDS account identifier is required. OAuth credentials are encrypted.',
        ],
        'nuitee' => [
            'name' => 'Nuitee Connect',
            'module' => 'Flights',
            'environment' => ['sandbox', 'production'],
            'fields' => ['api_key' => 'Nuitee API Key'],
            'description' => 'Nuitee Connect Flights API: aggregated GDS, NDC and low-cost-carrier inventory with live search, verify, prebook and booking. Sandbox and production keys are stored separately.',
        ],
    ];

    public function index(): View
    {
        $this->authorizeAdmin();
        $saved = DB::table('supplier_integrations')->get()->keyBy('provider');
        $integrations = [];

        foreach (self::PROVIDERS as $key => $definition) {
            $row = $saved->get($key);
            $credentials = $row && $row->credentials ? Crypt::decryptString($row->credentials) : '{}';
            $decoded = json_decode($credentials, true) ?: [];
            $selectedEnvironment = $row->environment ?? $definition['environment'][0];
            $environmentScoped = in_array($key, ['travel_terminus', 'duffel', 'flightota', 'nuitee'], true);
            $selectedCredentials = $environmentScoped ? ($decoded[$selectedEnvironment] ?? []) : $decoded;
            $integrations[$key] = [
                'definition' => $definition,
                'enabled' => (bool) ($row->enabled ?? false),
                'environment' => $row->environment ?? $definition['environment'][0],
                'connection_status' => $row->connection_status ?? 'not_configured',
                'last_tested_at' => $row->last_tested_at ?? null,
                'last_error' => $row->last_error ?? null,
                'has_credentials' => collect($definition['fields'])->keys()->every(fn ($field) => filled($selectedCredentials[$field] ?? null)),
                'can_activate' => $key !== 'nuitee' || (($row->environment ?? 'sandbox') === 'sandbox' || ($row->connection_status ?? '') === 'sandbox_booking_tested'),
            ];
        }

        return view('admin.suppliers.index', compact('integrations'));
    }

    public function update(Request $request, string $provider): RedirectResponse
    {
        $this->authorizeAdmin();
        abort_unless(isset(self::PROVIDERS[$provider]), 404);
        $definition = self::PROVIDERS[$provider];
        $environmentScoped = in_array($provider, ['travel_terminus', 'duffel', 'flightota', 'nuitee'], true);
        $rules = [
            'environment' => ['required', 'in:'.implode(',', $definition['environment'])],
            'enabled' => ['nullable', 'boolean'],
        ];
        $credentialEnvironment = in_array($request->input('environment'), $definition['environment'], true)
            ? $request->input('environment') : $definition['environment'][0];
        foreach ($definition['fields'] as $field => $label) {
            $credentialPath = $environmentScoped ? 'credentials.'.$credentialEnvironment.'.'.$field : 'credentials.'.$field;
            $rules[$credentialPath] = ['nullable', 'string', 'max:5000'];
        }
        $data = $request->validate($rules);

        $existing = DB::table('supplier_integrations')->where('provider', $provider)->first();
        $credentials = $existing?->credentials
            ? (json_decode(Crypt::decryptString($existing->credentials), true) ?: []) : [];
        $credentialSet = $environmentScoped ? ($credentials[$data['environment']] ?? []) : $credentials;

        foreach ($definition['fields'] as $field => $label) {
            $inputPath = $environmentScoped ? 'credentials.'.$data['environment'].'.'.$field : 'credentials.'.$field;
            $value = trim((string) data_get($data, $inputPath, ''));
            if ($value !== '') $credentialSet[$field] = $value;
        }
        if ($environmentScoped) $credentials[$data['environment']] = $credentialSet;
        else $credentials = $credentialSet;

        $complete = collect($definition['fields'])->keys()->every(fn ($field) => filled($credentialSet[$field] ?? null));
        if ($request->boolean('enabled') && ! $complete) {
            return back()->withErrors(['enabled' => 'Save all required credentials before activating this supplier.']);
        }
        if ($provider === 'nuitee' && $request->boolean('enabled')
            && $data['environment'] === 'production'
            && (! $existing || $existing->connection_status !== 'sandbox_booking_tested')) {
            return back()->withErrors(['enabled' => 'Nuitee Production activation requires successful Sandbox search, verify, prebook and booking certification. You can activate Nuitee in Sandbox for frontend testing at any time once the Sandbox API key is saved.']);
        }

        DB::table('supplier_integrations')->updateOrInsert(
            ['provider' => $provider],
            [
                'enabled' => $request->boolean('enabled'),
                'environment' => $data['environment'],
                'credentials' => $credentials ? Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)) : null,
                'connection_status' => ($provider === 'nuitee' && $existing && $existing->connection_status === 'sandbox_booking_tested') ? 'sandbox_booking_tested' : ($complete ? (($existing && in_array($existing->connection_status, ['connected', 'search_tested'], true)) ? $existing->connection_status : 'credentials_saved') : 'not_configured'),
                'last_error' => null,
                'updated_at' => now(),
                'created_at' => $existing->created_at ?? now(),
            ]
        );

        return back()->with('status', $definition['name'].' settings saved securely. '.($request->boolean('enabled') ? 'Supplier activation is ON.' : 'Supplier activation is OFF.'));
    }

    public function testConnection(string $provider): RedirectResponse
    {
        $this->authorizeAdmin();
        abort_unless(in_array($provider, ['duffel', 'flightota', 'welltravel', 'nuitee'], true), 404);

        try {
            if ($provider === 'duffel') {
                app(\App\Services\FlightSuppliers\DuffelClient::class)->testConnection();
            } elseif ($provider === 'nuitee') {
                app(\App\Services\FlightSuppliers\NuiteeClient::class)->testConnection();
                DB::table('supplier_integrations')->where('provider', 'nuitee')->update([
                    'connection_status' => str_starts_with((string) DB::table('supplier_integrations')->where('provider', 'nuitee')->value('connection_status'), 'sandbox_') ? DB::table('supplier_integrations')->where('provider', 'nuitee')->value('connection_status') : 'connected',
                    'last_tested_at' => now(), 'last_error' => null, 'updated_at' => now(),
                ]);
                return back()->with('status', 'Nuitee API key authenticated successfully. Flights remain disabled until sandbox search, verify, prebook and booking tests pass.');
            } elseif ($provider === 'welltravel') {
                app(\App\Services\FlightSuppliers\WelltravelClient::class)->testConnection();
                DB::table('supplier_integrations')->where('provider', 'welltravel')->update([
                    'connection_status' => 'connected', 'last_tested_at' => now(),
                    'last_error' => null, 'updated_at' => now(),
                ]);
                return back()->with('status', 'Welltravel OAuth authentication successful. Supplier remains disabled pending search, select and reservation certification.');
            } else {
                $result = app(\App\Services\FlightSuppliers\FlightOtaClient::class)->testConnection();
                DB::table('supplier_integrations')->where('provider', 'flightota')->update([
                    'connection_status' => 'connected',
                    'last_tested_at' => now(),
                    'last_error' => null,
                    'updated_at' => now(),
                ]);
                return back()->with('status', 'FlightOTA Sandbox connection successful. Partner '.($result['partner'] ?? 'confirmed').' · server IP '.($result['from_ip'] ?? 'not reported').'. Supplier remains disabled.');
            }

            DB::table('supplier_integrations')->where('provider', 'duffel')->update([
                'connection_status' => 'connected', 'last_tested_at' => now(),
                'last_error' => null, 'updated_at' => now(),
            ]);
            return back()->with('status', 'Duffel Test connection successful. Your test token is valid. Supplier remains disabled pending search, fare and booking certification.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('supplier_integrations')->where('provider', $provider)->update([
                'connection_status' => 'connection_failed',
                'last_tested_at' => now(),
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
                'updated_at' => now(),
            ]);
            return back()->withErrors([$provider.'_connection' => ucfirst($provider).' connection failed: '.$exception->getMessage()]);
        }
    }

    public function testFlightOtaSearch(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        $criteria = $request->validate([
            'origin' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'destination' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/', 'different:origin'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'return_date' => ['nullable', 'date_format:Y-m-d', 'after:departure_date'],
            'adults' => ['required', 'integer', 'min:1', 'max:9'],
            'children' => ['nullable', 'integer', 'min:0', 'max:8'],
            'infants' => ['nullable', 'integer', 'min:0', 'max:8'],
            'cabin_class' => ['required', 'in:economy,premium_economy,business,first'],
        ]);

        $slices = [[
            'origin' => strtoupper($criteria['origin']),
            'destination' => strtoupper($criteria['destination']),
            'departure_date' => $criteria['departure_date'],
        ]];
        if (! empty($criteria['return_date'])) {
            $slices[] = [
                'origin' => strtoupper($criteria['destination']),
                'destination' => strtoupper($criteria['origin']),
                'departure_date' => $criteria['return_date'],
            ];
        }

        try {
            $result = app(\App\Services\FlightSuppliers\FlightOtaClient::class)->testSearch([
                'slices' => $slices,
                'passengers' => [
                    'adults' => (int) $criteria['adults'],
                    'children' => (int) ($criteria['children'] ?? 0),
                    'infants' => (int) ($criteria['infants'] ?? 0),
                ],
                'cabin' => $criteria['cabin_class'],
                'fares' => 'standard',
                'filters' => ['max_offers' => 50],
            ]);

            $offers = $result['offers'] ?? [];
            DB::table('supplier_integrations')->where('provider', 'flightota')->update([
                'connection_status' => 'search_tested',
                'last_tested_at' => now(),
                'last_error' => null,
                'updated_at' => now(),
            ]);

            return back()->with('flightota_test_search', [
                'search_id' => $result['search_id'] ?? null,
                'offer_count' => count($offers),
                'offers' => collect($offers)->take(30)->map(function (array $offer): array {
                    $total = data_get($offer, 'sell.total', data_get($offer, 'total'));
                    $amount = data_get($total, 'amount');
                    $displayAmount = is_numeric($amount)
                        ? (is_float($amount) || (is_string($amount) && str_contains($amount, '.')) ? (float) $amount : ((float) $amount / 100))
                        : null;
                    $segments = collect($offer['slices'] ?? [])->flatMap(fn (array $slice) => $slice['segments'] ?? []);
                    $carrier = $offer['carrier'] ?? $segments->first()['marketing_carrier'] ?? 'Airline';

                    return [
                        'id' => $offer['offer_id'] ?? null,
                        'airline' => $carrier,
                        'amount' => $displayAmount,
                        'currency' => data_get($total, 'currency', $offer['currency'] ?? ''),
                        'expires_at' => $offer['expires_at'] ?? null,
                        'slices' => collect($offer['slices'] ?? [])->map(fn (array $slice): array => [
                            'origin' => $slice['origin'] ?? '',
                            'destination' => $slice['destination'] ?? '',
                            'departure' => data_get($slice, 'segments.0.departs_at'),
                            'arrival' => data_get($slice, 'segments.'.(count($slice['segments'] ?? []) - 1).'.arrives_at'),
                        ])->values()->all(),
                    ];
                })->values()->all(),
            ])->with('status', 'FlightOTA Sandbox search completed. '.count($offers).' offer(s) returned. Supplier remains disabled.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('supplier_integrations')->where('provider', 'flightota')->update([
                'connection_status' => 'search_test_failed',
                'last_tested_at' => now(),
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
                'updated_at' => now(),
            ]);
            return back()->withErrors(['flightota_search' => 'FlightOTA Sandbox search failed: '.$exception->getMessage()]);
        }
    }


    public function testWelltravelSearch(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        $criteria = $request->validate([
            'origin' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'destination' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/', 'different:origin'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'return_date' => ['nullable', 'date_format:Y-m-d', 'after:departure_date'],
            'adults' => ['required', 'integer', 'min:1', 'max:9'],
            'children' => ['nullable', 'integer', 'min:0', 'max:8'],
            'infants' => ['nullable', 'integer', 'min:0', 'max:8'],
            'cabin_class' => ['required', 'in:economy,premium_economy,business,first'],
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
        ]);

        try {
            $result = app(\App\Services\FlightSuppliers\WelltravelFlightSupplier::class)->search([
                'origin' => $criteria['origin'],
                'destination' => $criteria['destination'],
                'departure_date' => $criteria['departure_date'],
                'return_date' => $criteria['return_date'] ?? null,
                'adults' => (int) $criteria['adults'],
                'children' => (int) ($criteria['children'] ?? 0),
                'infants' => (int) ($criteria['infants'] ?? 0),
                'cabin_class' => $criteria['cabin_class'],
                'currency' => strtoupper($criteria['currency']),
            ]);

            $offers = collect($result['offers'] ?? [])->take(30)->map(function (array $offer): array {
                $price = data_get($offer, 'pricing.total_price.recommended_selling_price', []);
                $trips = collect($offer['trips'] ?? [])->map(fn (array $trip): array => [
                    'origin' => $trip['origin_code'] ?? '',
                    'destination' => $trip['destination_code'] ?? '',
                    'departure' => $trip['departure_localtime'] ?? null,
                    'arrival' => $trip['arrival_localtime'] ?? null,
                    'stops' => (int) ($trip['stopover_count'] ?? 0),
                ])->values()->all();

                return [
                    'id' => $offer['id'] ?? '',
                    'airline' => data_get($offer, 'trips.0.ticket_selling_carrier_code', 'Airline'),
                    'amount' => $price['amount'] ?? null,
                    'currency' => $price['currency'] ?? '',
                    'trips' => $trips,
                ];
            })->values()->all();

            DB::table('supplier_integrations')->where('provider', 'welltravel')->update([
                'connection_status' => 'search_tested', 'last_tested_at' => now(),
                'last_error' => null, 'updated_at' => now(),
            ]);

            return back()->with('welltravel_test_search', [
                'search_id' => $result['search_id'] ?? null,
                'offer_count' => count($result['offers'] ?? []),
                'offers' => $offers,
            ])->with('status', 'Welltravel search completed. '.count($result['offers'] ?? []).' result(s) returned. No reservation was created.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('supplier_integrations')->where('provider', 'welltravel')->update([
                'connection_status' => 'search_test_failed', 'last_tested_at' => now(),
                'last_error' => mb_substr($exception->getMessage(), 0, 2000), 'updated_at' => now(),
            ]);
            return back()->withErrors(['welltravel_search' => 'Welltravel search failed: '.$exception->getMessage()]);
        }
    }

    public function testWelltravelSelect(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        $data = $request->validate(['result_id' => ['required', 'string', 'max:100']]);

        try {
            $selected = app(\App\Services\FlightSuppliers\WelltravelClient::class)->selectResult($data['result_id']);
            return back()->with('welltravel_select', [
                'result_id' => $data['result_id'],
                'available' => $selected['available'] ?? null,
                'ancillary_count' => count(is_array($selected['services'] ?? data_get($selected, 'ancillaries', [])) ? ($selected['services'] ?? data_get($selected, 'ancillaries', [])) : []),
                'response' => $selected,
            ])->with('status', 'Welltravel result selection/revalidation completed. No reservation was created.');
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['welltravel_select' => 'Welltravel selection failed: '.$exception->getMessage()]);
        }
    }

    public function testDuffelSearch(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        $criteria = $request->validate([
            'origin' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'destination' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/', 'different:origin'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'return_date' => ['nullable', 'date_format:Y-m-d', 'after:departure_date'],
            'adults' => ['required', 'integer', 'min:1', 'max:9'],
            'cabin_class' => ['required', 'in:economy,premium_economy,business,first'],
        ]);

        $slices = [[
            'origin' => strtoupper($criteria['origin']),
            'destination' => strtoupper($criteria['destination']),
            'departure_date' => $criteria['departure_date'],
        ]];
        if (! empty($criteria['return_date'])) {
            $slices[] = [
                'origin' => strtoupper($criteria['destination']),
                'destination' => strtoupper($criteria['origin']),
                'departure_date' => $criteria['return_date'],
            ];
        }

        try {
            $result = app(\App\Services\FlightSuppliers\DuffelClient::class)->testSearch([
                'slices' => $slices,
                'passengers' => array_fill(0, (int) $criteria['adults'], ['type' => 'adult']),
                'cabin_class' => $criteria['cabin_class'],
            ]);
            $offers = collect($result['offers'] ?? [])->map(function (array $offer): array {
                return [
                    'id' => $offer['id'] ?? null,
                    'total_amount' => $offer['total_amount'] ?? null,
                    'total_currency' => $offer['total_currency'] ?? null,
                    'expires_at' => $offer['expires_at'] ?? null,
                    'owner' => data_get($offer, 'owner.name'),
                    'slices' => collect($offer['slices'] ?? [])->map(fn (array $slice): array => [
                        'origin' => data_get($slice, 'origin.iata_code'),
                        'destination' => data_get($slice, 'destination.iata_code'),
                        'departure' => data_get($slice, 'segments.0.departing_at'),
                        'arrival' => data_get($slice, 'segments.'.(count($slice['segments'] ?? []) - 1).'.arriving_at'),
                    ])->values()->all(),
                ];
            })->values()->all();

            DB::table('supplier_integrations')->where('provider', 'duffel')->update([
                'connection_status' => 'search_tested', 'last_tested_at' => now(),
                'last_error' => null, 'updated_at' => now(),
            ]);
            return back()->with('duffel_test_search', [
                'offer_request_id' => $result['id'] ?? null,
                'offer_count' => count($result['offers'] ?? []),
                'offers' => $offers,
            ])->with('status', 'Duffel Test search completed. '.count($result['offers'] ?? []).' offer(s) returned. Supplier remains disabled.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('supplier_integrations')->where('provider', 'duffel')->update([
                'connection_status' => 'search_test_failed', 'last_tested_at' => now(),
                'last_error' => mb_substr($exception->getMessage(), 0, 2000), 'updated_at' => now(),
            ]);
            return back()->withErrors(['duffel_search' => 'Duffel Test search failed: '.$exception->getMessage()]);
        }
    }

    public function testDuffelFare(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        $data = $request->validate([
            'offer_id' => ['required', 'string', 'max:255'],
            'expected_total_amount' => ['required', 'numeric', 'min:0'],
            'expected_total_currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
        ]);

        try {
            $offer = app(\App\Services\FlightSuppliers\DuffelClient::class)->testGetOffer($data['offer_id']);
            $latestAmount = (string) ($offer['total_amount'] ?? '');
            $latestCurrency = strtoupper((string) ($offer['total_currency'] ?? ''));
            $expectedCurrency = strtoupper($data['expected_total_currency']);
            $priceMatches = is_numeric($latestAmount) && $latestCurrency === $expectedCurrency
                && abs((float) $latestAmount - (float) $data['expected_total_amount']) <= 0.01;
            $expiresAt = $offer['expires_at'] ?? null;
            $expired = is_string($expiresAt) && $expiresAt !== '' && \Carbon\CarbonImmutable::parse($expiresAt)->isPast();

            return back()->with('duffel_fare_check', [
                'offer_id' => $data['offer_id'], 'expected_amount' => $data['expected_total_amount'],
                'expected_currency' => $expectedCurrency, 'latest_amount' => $latestAmount,
                'latest_currency' => $latestCurrency, 'price_matches' => $priceMatches,
                'expires_at' => $expiresAt, 'expired' => $expired, 'owner' => data_get($offer, 'owner.name'),
            ])->with('status', 'Duffel offer refreshed successfully. Review the fare comparison before proceeding.');
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['duffel_fare' => 'Duffel fare refresh failed: '.$exception->getMessage()]);
        }
    }


    public function testNuiteeSearch(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        if (DB::table('supplier_integrations')->where('provider', 'nuitee')->value('environment') !== 'sandbox') {
            return back()->withErrors(['nuitee_search' => 'Nuitee certification searches are restricted to the Sandbox environment.']);
        }
        $criteria = $request->validate([
            'origin' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'destination' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/', 'different:origin'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'return_date' => ['nullable', 'date_format:Y-m-d', 'after:departure_date'],
            'adults' => ['required', 'integer', 'in:1'],
            'children' => ['nullable', 'integer', 'in:0'],
            'infants' => ['nullable', 'integer', 'in:0'],
            'cabin_class' => ['required', 'in:economy,premium_economy,business,first'],
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
        ]);

        try {
            $result = app(\App\Services\FlightSuppliers\NuiteeFlightSupplier::class)->search([
                'origin' => $criteria['origin'],
                'destination' => $criteria['destination'],
                'departure_date' => $criteria['departure_date'],
                'return_date' => $criteria['return_date'] ?? null,
                'adults' => (int) $criteria['adults'],
                'children' => (int) ($criteria['children'] ?? 0),
                'infants' => (int) ($criteria['infants'] ?? 0),
                'cabin_class' => $criteria['cabin_class'],
                'currency' => strtoupper($criteria['currency']),
                'country' => 'TZ',
                'test_mode' => true,
            ]);

            $journeys = collect($result['data'] ?? [])->flatMap(fn (array $batch) => $batch['journeys'] ?? []);
            $offers = $journeys->flatMap(function (array $journey): array {
                return collect($journey['offers'] ?? [])->map(function (array $offer) use ($journey): array {
                    $price = data_get($offer, 'pricing.display.total', data_get($offer, 'pricing.total', []));
                    return [
                        'offer_id' => $offer['offerId'] ?? '',
                        'journey_key' => $journey['journeyKey'] ?? '',
                        'amount' => data_get($price, 'amount', is_numeric($price) ? $price : null),
                        'currency' => data_get($price, 'currency', ''),
                        'expires_at' => $offer['expiration'] ?? null,
                        'cheapest' => (bool) ($journey['isCheapest'] ?? false),
                        'airline' => data_get($journey, 'segments.0.marketingCarrier.name', data_get($journey, 'segments.0.airline.name', 'Flight offer')),
                        'segments' => collect($journey['segments'] ?? [])->map(fn (array $segment): array => [
                            'origin' => data_get($segment, 'origin.iataCode', data_get($segment, 'origin.code', '')),
                            'destination' => data_get($segment, 'destination.iataCode', data_get($segment, 'destination.code', '')),
                            'departure' => $segment['departureTime'] ?? null,
                            'arrival' => $segment['arrivalTime'] ?? null,
                        ])->values()->all(),
                    ];
                })->all();
            })->take(30)->values()->all();

            if (count($offers) === 0) {
                throw new \RuntimeException('Nuitee returned no offers. Try a route/date supported by the Sandbox or the Nuitee Air test provider.');
            }
            DB::table('supplier_integrations')->where('provider', 'nuitee')->update([
                'connection_status' => 'sandbox_search_tested', 'last_tested_at' => now(),
                'last_error' => null, 'updated_at' => now(),
            ]);
            session()->put('nuitee_certification.search', [
                'session_id' => $result['session_id'] ?? null,
                'offer_ids' => collect($offers)->pluck('offer_id')->filter()->values()->all(),
            ]);

            return back()->with('nuitee_test_search', [
                'search_id' => $result['search_id'] ?? null,
                'session_id' => $result['session_id'] ?? null,
                'journey_count' => $journeys->count(),
                'offer_count' => count($offers),
                'offers' => $offers,
            ])->with('status', 'Nuitee sandbox flight search completed. '.count($offers).' offer(s) returned. No prebook or reservation was created.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('supplier_integrations')->where('provider', 'nuitee')->update([
                'connection_status' => 'search_test_failed', 'last_tested_at' => now(),
                'last_error' => mb_substr($exception->getMessage(), 0, 2000), 'updated_at' => now(),
            ]);
            return back()->withErrors(['nuitee_search' => 'Nuitee flight search failed: '.$exception->getMessage()]);
        }
    }

    public function testNuiteeVerify(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        if (DB::table('supplier_integrations')->where('provider', 'nuitee')->value('environment') !== 'sandbox') {
            return back()->withErrors(['nuitee_verify' => 'Nuitee offer verification tests are restricted to the Sandbox environment.']);
        }
        $data = $request->validate([
            'offer_id' => ['required', 'string', 'max:5000'],
            'session_id' => ['nullable', 'string', 'max:64'],
        ]);
        $searchedOfferIds = session('nuitee_certification.search.offer_ids', []);
        if (! in_array($data['offer_id'], $searchedOfferIds, true)) {
            return back()->withErrors(['nuitee_verify' => 'Choose an offer returned by the latest Nuitee Sandbox search.']);
        }

        try {
            $response = app(\App\Services\FlightSuppliers\NuiteeClient::class)
                ->verify($data['offer_id'], $data['session_id'] ?? null, false);
            $journey = data_get($response, 'data.0.journey', data_get($response, 'data.0', []));
            $price = data_get($journey, 'pricing.display.total', data_get($journey, 'pricing.total', []));
            if (! is_array($journey) || empty($journey)) {
                throw new \RuntimeException('Nuitee did not return a verified journey for this offer.');
            }
            session()->put('nuitee_certification.verified_offer_id', $data['offer_id']);
            session()->put('nuitee_certification.session_id', $data['session_id'] ?? null);
            DB::table('supplier_integrations')->where('provider', 'nuitee')->update([
                'connection_status' => 'sandbox_verify_tested', 'last_tested_at' => now(),
                'last_error' => null, 'updated_at' => now(),
            ]);
            return back()->with('nuitee_verify', [
                'offer_id' => $data['offer_id'],
                'amount' => data_get($price, 'amount', is_numeric($price) ? $price : null),
                'currency' => data_get($price, 'currency', ''),
                'changes' => data_get($response, 'data.0.changes'),
                'response' => $response,
            ])->with('status', 'Nuitee Sandbox verification passed. You can now run the prebook test.');
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['nuitee_verify' => 'Nuitee offer verification failed: '.$exception->getMessage()]);
        }
    }

    public function testNuiteePrebook(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        if (DB::table('supplier_integrations')->where('provider', 'nuitee')->value('environment') !== 'sandbox') {
            return back()->withErrors(['nuitee_prebook' => 'Nuitee prebook certification is restricted to Sandbox.']);
        }
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:150'],
            'phone_country_code' => ['required', 'string', 'regex:/^\\d{1,4}$/'],
            'phone_number' => ['required', 'string', 'regex:/^\\d{6,15}$/'],
            'birthday' => ['required', 'date_format:Y-m-d', 'before:today'],
            'gender' => ['required', 'in:M,F'],
            'nationality' => ['required', 'string', 'size:2'],
            'document_number' => ['required', 'string', 'max:40'],
            'document_expiry' => ['required', 'date_format:Y-m-d', 'after:today'],
            'document_issue_country' => ['required', 'string', 'size:2'],
        ]);

        $offerId = (string) session('nuitee_certification.verified_offer_id', '');
        if ($offerId === '') {
            return back()->withErrors(['nuitee_prebook' => 'Verify a Sandbox offer successfully before testing prebook.']);
        }

        try {
            $payload = [
                'offerId' => $offerId,
                'usePaymentSdk' => true,
                'contact' => [
                    'firstName' => $data['first_name'],
                    'lastName' => $data['last_name'],
                    'email' => $data['email'],
                    'phoneCountryCode' => $data['phone_country_code'],
                    'phoneNumber' => $data['phone_number'],
                ],
                'passengers' => [[
                    'passengerType' => 0,
                    'firstName' => $data['first_name'],
                    'lastName' => $data['last_name'],
                    'birthday' => $data['birthday'],
                    'gender' => $data['gender'],
                    'nationality' => strtoupper($data['nationality']),
                    'documentType' => 'passport',
                    'documentNumber' => $data['document_number'],
                    'documentExpiry' => $data['document_expiry'],
                    'documentIssueCountry' => strtoupper($data['document_issue_country']),
                ]],
            ];
            $sessionId = session('nuitee_certification.session_id');
            if ($sessionId) $payload['sessionId'] = $sessionId;

            $response = app(\App\Services\FlightSuppliers\NuiteeClient::class)->prebook($payload, false);
            $prebookId = (string) data_get($response, 'data.0.prebookId', data_get($response, 'prebookId', ''));
            if ($prebookId === '') {
                throw new \RuntimeException('Nuitee did not return a prebookId.');
            }

            session()->put('nuitee_certification.prebook_id', $prebookId);
            session()->put('nuitee_certification.booking_reference', 'UMEPATA-NUITEE-SANDBOX-'.now()->format('YmdHis'));
            DB::table('supplier_integrations')->where('provider', 'nuitee')->update([
                'connection_status' => 'sandbox_prebook_tested', 'last_tested_at' => now(),
                'last_error' => null, 'updated_at' => now(),
            ]);

            return back()->with('nuitee_prebook', [
                'prebook_id' => $prebookId,
                'price' => data_get($response, 'data.0.price'),
                'currency' => data_get($response, 'data.0.currency'),
                'payment_intent_created' => filled(data_get($response, 'data.0.transactionId')),
            ])->with('status', 'Nuitee Sandbox prebook passed. No payment has been captured. You can now run the sandbox booking test.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('supplier_integrations')->where('provider', 'nuitee')->update([
                'connection_status' => 'sandbox_prebook_failed', 'last_tested_at' => now(),
                'last_error' => mb_substr($exception->getMessage(), 0, 2000), 'updated_at' => now(),
            ]);
            return back()->withErrors(['nuitee_prebook' => 'Nuitee Sandbox prebook failed: '.$exception->getMessage()]);
        }
    }

    public function testNuiteeBooking(): RedirectResponse
    {
        $this->authorizeAdmin();
        if (DB::table('supplier_integrations')->where('provider', 'nuitee')->value('environment') !== 'sandbox') {
            return back()->withErrors(['nuitee_booking' => 'Nuitee booking certification is restricted to Sandbox.']);
        }
        $prebookId = (string) session('nuitee_certification.prebook_id', '');
        if ($prebookId === '') {
            return back()->withErrors(['nuitee_booking' => 'Complete a successful Sandbox prebook before testing booking.']);
        }

        try {
            $clientReference = (string) session('nuitee_certification.booking_reference');
            $response = app(\App\Services\FlightSuppliers\NuiteeClient::class)->book([
                'prebookId' => $prebookId,
                'payment' => ['method' => 'ACC_CREDIT_CARD'],
                'clientReference' => $clientReference,
            ], false);

            // Flight booking responses wrap the actual booking under data[0].booking.
            // Keep the wrapper as a fallback for idempotent replay and older response variants.
            $data = data_get($response, 'data.0', data_get($response, 'data', $response));
            $bookingResult = data_get($data, 'booking', data_get($response, 'booking', $data));
            $bookingId = (string) data_get($bookingResult, 'bookingId',
                data_get($data, 'bookingId', data_get($bookingResult, 'id', data_get($data, 'id', ''))));

            if ($bookingId === '') {
                $responseKeys = is_array($response) ? implode(', ', array_keys($response)) : gettype($response);
                $dataKeys = is_array($data) ? implode(', ', array_keys($data)) : gettype($data);
                $bookingKeys = is_array($bookingResult) ? implode(', ', array_keys($bookingResult)) : gettype($bookingResult);
                throw new \RuntimeException('Nuitee booking response did not contain a bookingId. Response keys: ['.$responseKeys.']; data keys: ['.$dataKeys.']; booking keys: ['.$bookingKeys.']. Check Nuitee request history before retrying.');
            }

            $booking = app(\App\Services\FlightSuppliers\NuiteeClient::class)->getBooking($bookingId, false);
            $bookingData = data_get($booking, 'data.0.booking', data_get($booking, 'data.0', data_get($booking, 'data.booking', data_get($booking, 'data', $booking))));
            $status = strtoupper((string) data_get($bookingData, 'status', data_get($bookingResult, 'status', data_get($data, 'status', 'UNKNOWN'))));
            DB::table('supplier_integrations')->where('provider', 'nuitee')->update([
                'connection_status' => 'sandbox_booking_tested', 'last_tested_at' => now(),
                'last_error' => null, 'updated_at' => now(),
            ]);
            session()->forget('nuitee_certification');

            return back()->with('nuitee_booking', [
                'booking_id' => $bookingId,
                'booking_ref' => data_get($bookingResult, 'bookingRef', data_get($bookingData, 'bookingRef', data_get($data, 'bookingRef'))),
                'status' => $status,
                'pnr' => data_get($bookingData, 'airlineLocators.0.airlinePnr', data_get($bookingResult, 'airlineLocators.0.airlinePnr', data_get($data, 'airlineLocators.0.airlinePnr'))),
            ])->with('status', 'Nuitee Sandbox booking API test passed. Booking status: '.$status.'.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('supplier_integrations')->where('provider', 'nuitee')->update([
                'connection_status' => 'sandbox_booking_failed', 'last_tested_at' => now(),
                'last_error' => mb_substr($exception->getMessage(), 0, 2000), 'updated_at' => now(),
            ]);
            return back()->withErrors(['nuitee_booking' => 'Nuitee Sandbox booking test failed: '.$exception->getMessage()]);
        }
    }

    private function authorizeAdmin(): void
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer', 403);
        Gate::authorize('viewAny', FlightBooking::class);
    }
}
