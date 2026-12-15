<?php

namespace App\Services\FlightSuppliers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class FlightOtaClient
{
    private function integration(bool $testOnly = false): array
    {
        $row = DB::table('supplier_integrations')->where('provider', 'flightota')->first();
        if (! $row || ! $row->credentials) {
            throw new RuntimeException('FlightOTA API credentials have not been configured.');
        }

        $environment = (string) $row->environment;
        if (! in_array($environment, ['sandbox', 'production'], true)) {
            throw new RuntimeException('FlightOTA environment is invalid.');
        }
        if ($testOnly && $environment !== 'sandbox') {
            throw new RuntimeException('FlightOTA certification requires the Sandbox environment.');
        }

        $credentials = json_decode(Crypt::decryptString($row->credentials), true) ?: [];
        $set = $credentials[$environment] ?? [];
        $key = trim((string) ($set['api_key'] ?? ''));
        $secret = trim((string) ($set['api_secret'] ?? ''));

        if ($key === '' || $secret === '') {
            throw new RuntimeException('FlightOTA API key and API secret are both required.');
        }
        if ($testOnly && ! str_starts_with($key, 'ak_test_')) {
            throw new RuntimeException('FlightOTA Sandbox key must begin with ak_test_.');
        }
        if (! $testOnly && $environment === 'production' && ! str_starts_with($key, 'ak_live_')) {
            throw new RuntimeException('FlightOTA Production key must begin with ak_live_.');
        }

        return [
            'base_url' => $environment === 'sandbox'
                ? 'https://sandbox.flightota.com/api/v1'
                : 'https://api.flightota.com/api/v1',
            'key' => $key,
            'secret' => $secret,
            'environment' => $environment,
        ];
    }

    private function http(bool $testOnly = false, int $timeoutSeconds = 45): PendingRequest
    {
        $credentials = $this->integration($testOnly);

        return Http::baseUrl($credentials['base_url'])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout($timeoutSeconds)
            ->withHeaders([
                'X-Api-Key' => $credentials['key'],
                'X-Api-Secret' => $credentials['secret'],
            ]);
    }

    public function request(string $method, string $path, array $payload = [], bool $testOnly = false): array
    {
        $request = $this->http($testOnly);
        $response = strtoupper($method) === 'GET'
            ? $request->get($path)
            : $request->post($path, $payload);

        $data = $response->json();
        if (! $response->successful()) {
            $code = (string) data_get($data, 'error.code', 'request_failed');
            $message = (string) data_get($data, 'error.message', 'FlightOTA API request failed.');
            throw new RuntimeException('FlightOTA '.$code.' (HTTP '.$response->status().'): '.$message, $response->status());
        }
        if (! is_array($data)) {
            throw new RuntimeException('FlightOTA returned an unexpected response format.');
        }

        return is_array($data['data'] ?? null) ? $data['data'] : $data;
    }

    /** Whether sandbox credentials are saved, so the public search knows to include this supplier. */
    public function sandboxConfigured(): bool
    {
        try {
            $row = DB::table('supplier_integrations')->where('provider', 'flightota')->first();
        } catch (Throwable) {
            return false;
        }

        return $row !== null && (string) $row->environment === 'sandbox' && (bool) $row->credentials;
    }

    public function testConnection(): array
    {
        $this->integration(true);
        return $this->request('GET', '/ping', [], true);
    }

    public function testSearch(array $payload): array
    {
        $this->integration(true);
        return $this->request('POST', '/flights/search', $payload, true);
    }
}
