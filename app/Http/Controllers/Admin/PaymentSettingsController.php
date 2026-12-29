<?php

namespace App\\Http\\Controllers\\Admin;

use App\\Models\\FlightBooking;
use App\\Services\\Payments\\SnippeClient;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Support\\Facades\\Auth;
use Illuminate\\Support\\Facades\\Gate;
use Illuminate\\View\\View;
use Throwable;

class PaymentSettingsController extends \\Illuminate\\Routing\\Controller
{
    public function index(): View
    {
        $this->authorizeAdmin();

        return view('admin.payments.index', [
            'enabled' => (bool) config('services.snippe.enabled', false),
            'environment' => (string) config('services.snippe.environment', 'sandbox'),
            'apiKeyConfigured' => filled(config('services.snippe.api_key')),
            'webhookSecretConfigured' => filled(config('services.snippe.webhook_secret')),
            'webhookUrl' => url('/api/webhooks/snippe'),
            'webhookReady' => filled(config('services.snippe.webhook_secret')),
        ]);
    }

    public function testConnection(SnippeClient $snippe): RedirectResponse
    {
        $this->authorizeAdmin();

        if (! filled(config('services.snippe.api_key'))) {
            return back()->withErrors(['snippe' => 'Add SNIPPE_API_KEY to Laravel Cloud environment variables first.']);
        }

        try {
            $balance = $snippe->balance();
            $available = data_get($balance, 'available.value');
            $currency = (string) data_get($balance, 'available.currency', 'TZS');

            return back()->with('status', is_numeric($available)
                ? 'Snippe API connection successful. Available balance: '.$currency.' '.number_format((float) $available).'.'
                : 'Snippe API connection successful. The account balance was not included in the response.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['snippe' => 'Snippe connection test failed: '.$exception->getMessage()]);
        }
    }

    private function authorizeAdmin(): void
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer', 403);
        Gate::authorize('viewAny', FlightBooking::class);
    }
}
