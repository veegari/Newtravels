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
            app(\\App\\Services\\FlightSuppliers\\DuffelClient::class)->testConnection();
            DB::table('supplier_integrations')->where('provider', 'duffel')->update([
                'connection_status' => 'connected',
                'last_tested_at' => now(),
                'last_error' => null,
                'updated_at' => now(),
            ]);

            return back()->with('status', 'Duffel Test connection successful. Your test token is valid. Supplier remains disabled pending search, fare and booking certification.');
        } catch (\\Throwable $exception) {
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

    private function authorizeAdmin(): void
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer', 403);
        Gate::authorize('viewAny', FlightBooking::class);
    }
}
