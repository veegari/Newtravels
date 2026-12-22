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
            $environmentScoped = in_array($key, ['travel_terminus', 'duffel', 'flightota'], true);
            $selectedCredentials = $environmentScoped ? ($decoded[$selectedEnvironment] ?? []) : $decoded;
            $integrations[$key] = [
                'definition' => $definition,
                'enabled' => (bool) ($row->enabled ?? false),
                'environment' => $row->environment ?? $definition['environment'][0],
                'connection_status' => $row->connection_status ?? 'not_configured',
                'last_tested_at' => $row->last_tested_at ?? null,
                'has_credentials' => collect($definition['fields'])->keys()->every(fn ($field) => filled($selectedCredentials[$field] ?? null)),
            ];
        }

        return view('admin.suppliers.index', compact('integrations'));
    }

    public function update(Request $request, string $provider): RedirectResponse
    {
        $this->authorizeAdmin();
        abort_unless(isset(self::PROVIDERS[$provider]), 404);
        $definition = self::PROVIDERS[$provider];
        $environmentScoped = in_array($provider, ['travel_terminus', 'duffel', 'flightota'], true);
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
        if ($request->boolean('enabled')) {
            return back()->withErrors(['enabled' => 'This supplier is not yet certified for live search and booking. Save credentials first; activation remains locked until integration tests pass.']);
        }

        DB::table('supplier_integrations')->updateOrInsert(
            ['provider' => $provider],
            [
                'enabled' => false,
                'environment' => $data['environment'],
                'credentials' => $credentials ? Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)) : null,
                'connection_status' => $complete ? 'credentials_saved' : 'not_configured',
                'last_error' => null,
                'updated_at' => now(),
                'created_at' => $existing->created_at ?? now(),
            ]
        );

        return back()->with('status', $definition['name'].' credentials saved securely. Supplier remains disabled until its adapter passes integration tests.');
    }

    public function testConnection(string $provider): RedirectResponse
    {
        $this->authorizeAdmin();
        abort_unless(in_array($provider, ['duffel', 'flightota', 'welltravel'], true), 404);

        try {
            if ($provider === 'duffel') {
                app(\App\Services\FlightSuppliers\DuffelClient::class)->testConnection();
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

    private function authorizeAdmin(): void
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer', 403);
        Gate::authorize('viewAny', FlightBooking::class);
    }
}
