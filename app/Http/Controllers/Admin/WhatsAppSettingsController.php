<?php
namespace App\Http\Controllers\Admin;
use App\Models\FlightBooking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class WhatsAppSettingsController extends \Illuminate\Routing\Controller
{
    private const FIELDS = ['access_token', 'phone_number_id', 'business_account_id', 'app_id', 'app_secret', 'verify_token'];

    public function index(): View
    {
        $this->authorizeAdmin();
        $settings = DB::table('whatsapp_settings')->first();
        $credentials = $this->credentials($settings);
        $configured = collect(self::FIELDS)->mapWithKeys(fn ($key) => [$key => filled($credentials[$key] ?? null)]);
        return view('admin.whatsapp.index', [
            'settings' => $settings,
            'configured' => $configured,
            'callbackUrl' => url('/api/webhooks/whatsapp'),
            'webhookReady' => filled($credentials['verify_token'] ?? null) && filled($credentials['app_secret'] ?? null),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'credentials' => ['nullable', 'array'],
            'credentials.access_token' => ['nullable', 'string', 'max:10000'],
            'credentials.phone_number_id' => ['nullable', 'string', 'max:255'],
            'credentials.business_account_id' => ['nullable', 'string', 'max:255'],
            'credentials.app_id' => ['nullable', 'string', 'max:255'],
            'credentials.app_secret' => ['nullable', 'string', 'max:5000'],
            'credentials.verify_token' => ['nullable', 'string', 'min:16', 'max:255'],
        ]);
        $row = DB::table('whatsapp_settings')->first();
        $credentials = $this->credentials($row);
        foreach (self::FIELDS as $field) {
            $value = trim((string) data_get($data, 'credentials.'.$field, ''));
            if ($value !== '') $credentials[$field] = $value;
        }
        $enabled = $request->boolean('enabled');
        if ($enabled && (! filled($credentials['access_token'] ?? null) || ! filled($credentials['phone_number_id'] ?? null))) {
            return back()->withErrors(['enabled' => 'Add the Access Token and Phone Number ID before enabling WhatsApp.']);
        }
        DB::table('whatsapp_settings')->updateOrInsert(['id' => 1], [
            'enabled' => $enabled,
            'credentials' => $credentials ? Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)) : null,
            'connection_status' => $enabled ? 'configured' : 'disabled',
            'last_error' => null,
            'updated_at' => now(),
            'created_at' => $row->created_at ?? now(),
        ]);
        return back()->with('status', 'WhatsApp settings saved. Secret values are encrypted and will not be shown again.');
    }

    public function testConnection(): RedirectResponse
    {
        $this->authorizeAdmin();
        $credentials = $this->credentials(DB::table('whatsapp_settings')->first());
        $token = (string) ($credentials['access_token'] ?? '');
        $phoneId = (string) ($credentials['phone_number_id'] ?? '');
        if ($token === '' || $phoneId === '') return back()->withErrors(['whatsapp_connection' => 'Save the Access Token and Phone Number ID first.']);
        try {
            $version = (string) config('services.whatsapp.graph_api_version', 'v23.0');
            $response = Http::acceptJson()->withToken($token)->timeout(15)->get("https://graph.facebook.com/{$version}/".rawurlencode($phoneId), ['fields' => 'id,display_phone_number,verified_name']);
            if (! $response->successful()) throw new \RuntimeException('Meta API returned HTTP '.$response->status().': '.mb_substr((string) data_get($response->json(), 'error.message', 'Connection rejected'), 0, 500));
            DB::table('whatsapp_settings')->where('id', 1)->update(['connection_status' => 'connected', 'last_tested_at' => now(), 'last_error' => null, 'updated_at' => now()]);
            return back()->with('status', 'Meta WhatsApp API connection successful for '.data_get($response->json(), 'display_phone_number', 'your configured number').'.');
        } catch (\Throwable $exception) {
            report($exception);
            DB::table('whatsapp_settings')->where('id', 1)->update(['connection_status' => 'connection_failed', 'last_tested_at' => now(), 'last_error' => mb_substr($exception->getMessage(), 0, 2000), 'updated_at' => now()]);
            return back()->withErrors(['whatsapp_connection' => 'WhatsApp connection failed: '.$exception->getMessage()]);
        }
    }

    private function credentials(?object $row): array
    {
        if (! $row?->credentials) return [];
        try { return json_decode(Crypt::decryptString($row->credentials), true, 512, JSON_THROW_ON_ERROR) ?: []; }
        catch (\Throwable) { return []; }
    }
    private function authorizeAdmin(): void
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer', 403);
        Gate::authorize('viewAny', FlightBooking::class);
    }
}