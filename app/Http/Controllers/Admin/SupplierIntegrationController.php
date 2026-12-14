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
            'description' => 'Duffel flight offers, live fare refresh and airline orders. Configure separate test and live access tokens.'
        ],
        'travel_terminus' => [
            'name' => 'Travel Terminus',
            'module' => 'Flights',
            'environment' => ['stage', 'production'],
            'fields' => ['api_key' => 'API key', 'secret_key' => 'Secret key'],
            'description' => 'GDS, airline and NDC flight search and branded fares. Revalidation and booking remain locked until their full API specifications are verified.',
        ],
    ];

    public function index(): View
    {
        $this->authorizeAdmin();
        $saved = DB::table('supplier_integrations')->get()->keyBy('provider');
        $integrations = [];

        foreach (self::PROVIDERS as $key => $definition) {
            $row = $saved->get($key);
            $credentials = $row && $row->credentials
                ? Crypt::decryptString($row->credentials)
                : '{}';
            $decoded = json_decode($credentials, true) ?: [];
            $selectedEnvironment = $row->environment ?? $definition['environment'][0];
            $selectedCredentials = in_array($key, ['travel_terminus', 'duffel'], true)
                ? ($decoded[$selectedEnvironment] ?? [])
                : $decoded;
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
        $rules = [
            'environment' => ['required', 'in:'.implode(',', $definition['environment'])],
            'enabled' => ['nullable', 'boolean'],
        ];
        $credentialEnvironment = in_array($request->input('environment'), $definition['environment'], true)
            ? $request->input('environment')
            : $definition['environment'][0];
        foreach ($definition['fields'] as $field => $label) {
            $credentialPath = in_array($provider, ['travel_terminus', 'duffel'], true)
                ? 'credentials.'.$credentialEnvironment.'.'.$field
                : 'credentials.'.$field;
            $rules[$credentialPath] = ['nullable', 'string', 'max:5000'];
        }
        $data = $request->validate($rules);

        $existing = DB::table('supplier_integrations')->where('provider', $provider)->first();
        $credentials = [];
        if ($existing?->credentials) {
            $credentials = json_decode(Crypt::decryptString($existing->credentials), true) ?: [];
        }
        $credentialSet = in_array($provider, ['travel_terminus', 'duffel'], true)
            ? ($credentials[$data['environment']] ?? [])
            : $credentials;
        foreach ($definition['fields'] as $field => $label) {
            $inputPath = in_array($provider, ['travel_terminus', 'duffel'], true)
                ? 'credentials.'.$data['environment'].'.'.$field
                : 'credentials.'.$field;
            $value = trim((string) data_get($data, $inputPath, ''));
            if ($value !== '') {
                $credentialSet[$field] = $value;
            }
        }
        if (in_array($provider, ['travel_terminus', 'duffel'], true)) {
            $credentials[$data['environment']] = $credentialSet;
        } else {
            $credentials = $credentialSet;
        }

        $complete = collect($definition['fields'])->keys()->every(fn ($field) => filled($credentialSet[$field] ?? null));
        $enabled = $request->boolean('enabled');
        // Providers cannot be switched on until their API adapter has been implemented and tested.
        if ($enabled) {
            return back()->withErrors(['enabled' => 'This supplier adapter is not yet certified for live search and booking. Save its credentials first; activation will become available after integration tests pass.']);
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
        abort_unless($provider === 'duffel', 404);

        try {
            app(\App\Services\FlightSuppliers\DuffelClient::class)->testConnection();
            DB::table('supplier_integrations')->where('provider', 'duffel')->update([
                'connection_status' => 'connected',
                'last_tested_at' => now(),
                'last_error' => null,
                'updated_at' => now(),
            ]);

            return back()->with('status', 'Duffel Test connection successful. Your test token is valid. Supplier remains disabled pending search, fare and booking certification.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('supplier_integrations')->where('provider', 'duffel')->update([
                'connection_status' => 'connection_failed',
                'last_tested_at' => now(),
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
                'updated_at' => now(),
            ]);

            return back()->withErrors(['duffel_connection' => 'Duffel Test connection failed: '.$exception->getMessage()]);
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

            // Keep every returned offer available for certification. The previous
            // take(10) limit hid offers from later airlines in large search results.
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
                'connection_status' => 'search_tested',
                'last_tested_at' => now(),
                'last_error' => null,
                'updated_at' => now(),
            ]);

            return back()->with('duffel_test_search', [
                'offer_request_id' => $result['id'] ?? null,
                'offer_count' => count($result['offers'] ?? []),
                'offers' => $offers,
            ])->with('status', 'Duffel Test search completed. '.count($result['offers'] ?? []).' offer(s) returned. Supplier remains disabled.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('supplier_integrations')->where('provider', 'duffel')->update([
                'connection_status' => 'search_test_failed',
                'last_tested_at' => now(),
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
                'updated_at' => now(),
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
            $priceMatches = is_numeric($latestAmount)
                && $latestCurrency === $expectedCurrency
                && abs((float) $latestAmount - (float) $data['expected_total_amount']) <= 0.01;
            $expiresAt = $offer['expires_at'] ?? null;
            $expired = is_string($expiresAt) && $expiresAt !== '' && \Carbon\CarbonImmutable::parse($expiresAt)->isPast();

            return back()->with('duffel_fare_check', [
                'offer_id' => $data['offer_id'],
                'expected_amount' => $data['expected_total_amount'],
                'expected_currency' => $expectedCurrency,
                'latest_amount' => $latestAmount,
                'latest_currency' => $latestCurrency,
                'price_matches' => $priceMatches,
                'expires_at' => $expiresAt,
                'expired' => $expired,
                'owner' => data_get($offer, 'owner.name'),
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
