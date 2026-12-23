<?php

namespace App\Services\FlightSuppliers;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NuiteeClient
{
    private const PROVIDER = 'nuitee';

    private function apiKey(bool $requireEnabled = false): string
    {
        $row = DB::table('supplier_integrations')->where('provider', self::PROVIDER)->first();
        if (! $row || ! $row->credentials) {
            throw new RuntimeException('Nuitee API key has not been configured.');
        }
        if ($requireEnabled && ! (bool) $row->enabled) {
            throw new RuntimeException('Nuitee is disabled until its flight integration is certified.');
        }

        $credentials = json_decode(Crypt::decryptString($row->credentials), true) ?: [];
        $environment = (string) ($row->environment ?? 'sandbox');
        $key = trim((string) ($credentials[$environment]['api_key'] ?? ''));

        if ($key === '') {
            throw new RuntimeException('Nuitee API key is missing for the selected environment.');
        }

        return $key;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.nuitee.base_url', 'https://api.liteapi.travel/v3.0'), '/');
    }

    public function request(string $method, string $path, array $payload = [], bool $requireEnabled = false, int $timeoutSeconds = 120): array
    {
        $response = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->asJson()
            ->connectTimeout(15)
            ->timeout($timeoutSeconds)
            ->withHeaders(['X-API-Key' => $this->apiKey($requireEnabled)])
            ->{$method}($path, $payload);

        if (! $response->successful()) {
            $body = $response->json();
            $error = data_get($body, 'error', []);
            $message = (string) data_get($error, 'message',
                data_get($body, 'message', is_string($error) ? $error : 'Nuitee API request failed.'));
            $details = collect([
                'code' => data_get($error, 'code'),
                'key' => data_get($error, 'key'),
                'description' => data_get($error, 'description'),
                'details' => data_get($error, 'details'),
                'errors' => data_get($error, 'errors'),
            ])->filter(fn ($value) => $value !== null && $value !== '' && $value !== [])->all();
            $detailText = $details
                ? ' Details: '.json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                : '';
            throw new RuntimeException('Nuitee API returned HTTP '.$response->status().': '.$message.$detailText, $response->status());
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Nuitee returned an unexpected response format.');
        }

        return $data;
    }


    public function sandboxConfigured(): bool
    {
        $row = DB::table('supplier_integrations')->where('provider', self::PROVIDER)->first();
        if (! $row || ! (bool) $row->enabled || (string) ($row->environment ?? '') !== 'sandbox' || ! $row->credentials) {
            return false;
        }
        $credentials = json_decode(Crypt::decryptString($row->credentials), true) ?: [];
        return filled($credentials['sandbox']['api_key'] ?? null);
    }

    public function productionConfigured(): bool
    {
        $row = DB::table('supplier_integrations')->where('provider', self::PROVIDER)->first();
        if (! $row || ! (bool) $row->enabled || (string) ($row->environment ?? '') !== 'production' || ! $row->credentials) {
            return false;
        }
        $credentials = json_decode(Crypt::decryptString($row->credentials), true) ?: [];
        return filled($credentials['production']['api_key'] ?? null);
    }

    public function testConnection(): array
    {
        // A low-cost read-only lookup confirms both the API key and API access.
        return $this->request('GET', '/data/currencies');
    }

    public function search(array $payload, bool $requireEnabled = false): array
    {
        return $this->request('POST', '/flights/rates', $payload, $requireEnabled, 150);
    }

    public function verify(string $offerId, ?string $sessionId = null, bool $requireEnabled = false): array
    {
        $payload = ['offerId' => $offerId];
        if ($sessionId) $payload['sessionId'] = $sessionId;

        return $this->request('POST', '/flights/verify', $payload, $requireEnabled, 120);
    }

    public function prebook(array $payload, bool $requireEnabled = true): array
    {
        return $this->request('POST', '/flights/prebooks', $payload, $requireEnabled, 180);
    }

    public function attachServices(string $prebookId, array $selectedServices, bool $requireEnabled = true): array
    {
        return $this->request('POST', '/flights/prebooks/'.rawurlencode($prebookId).'/services', [
            'selectedServices' => $selectedServices,
        ], $requireEnabled, 120);
    }

    public function book(array $payload, bool $requireEnabled = true): array
    {
        return $this->request('POST', '/flights/bookings', $payload, $requireEnabled, 180);
    }

    public function getBooking(string $bookingId, bool $requireEnabled = true): array
    {
        return $this->request('GET', '/flights/bookings/'.rawurlencode($bookingId), [], $requireEnabled, 60);
    }
}
