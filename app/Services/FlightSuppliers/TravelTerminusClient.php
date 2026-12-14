<?php

namespace App\Services\FlightSuppliers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class TravelTerminusClient
{
    private const TOKEN_SAFETY_SECONDS = 300;

    private function integration(): array
    {
        $row = DB::table('supplier_integrations')
            ->where('provider', 'travel_terminus')
            ->first();

        if (!$row || !$row->credentials) {
            throw new RuntimeException('Travel Terminus credentials have not been configured.');
        }
        if (!(bool) $row->enabled) {
            throw new RuntimeException('Travel Terminus is disabled until its integration is certified.');
        }

        $environment = (string) $row->environment;
        if (!in_array($environment, ['stage', 'production'], true)) {
            throw new RuntimeException('Travel Terminus environment is invalid.');
        }

        $allCredentials = json_decode(Crypt::decryptString($row->credentials), true) ?: [];
        $credentials = $allCredentials[$environment] ?? [];

        if (blank($credentials['api_key'] ?? null) || blank($credentials['secret_key'] ?? null)) {
            throw new RuntimeException('Travel Terminus credentials are incomplete for the selected environment.');
        }

        $baseUrl = rtrim((string) config('services.travel_terminus.base_urls.'.$environment), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('The Travel Terminus '.ucfirst($environment).' base URL is not configured.');
        }

        return [
            'environment' => $environment,
            'base_url' => $baseUrl,
            'api_key' => $credentials['api_key'],
            'secret_key' => $credentials['secret_key'],
        ];
    }

    private function http(string $baseUrl): PendingRequest
    {
        return Http::baseUrl($baseUrl)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout(45)
            ->withHeaders([
                'version' => '1',
                'language' => 'en',
            ]);
    }

    private function accessToken(array $integration, bool $force = false): string
    {
        $cacheKey = 'travel_terminus.token.'
            .$integration['environment'].'.'
            .hash('sha256', $integration['api_key']);

        if ($force) {
            Cache::forget($cacheKey);
        }

        return Cache::remember(
            $cacheKey,
            now()->addSeconds(86400 - self::TOKEN_SAFETY_SECONDS),
            function () use ($integration): string {
                $response = $this->http($integration['base_url'])
                    ->post('/api/auth/generate-token', [
                        'apiKey' => $integration['api_key'],
                        'secretKey' => $integration['secret_key'],
                    ]);

                if (!$response->successful()) {
                    throw new RuntimeException('Travel Terminus authentication failed (HTTP '.$response->status().').');
                }

                $token = data_get($response->json(), 'data.accessToken');
                if (!is_string($token) || $token === '') {
                    throw new RuntimeException('Travel Terminus authentication returned no access token.');
                }

                return $token;
            }
        );
    }

    private function request(array $integration, string $method, string $path, array $payload = [], array $headers = [])
    {
        $token = $this->accessToken($integration);
        $response = $this->send($integration, $method, $path, $payload, $headers, $token);

        if ($response->status() === 401) {
            $token = $this->accessToken($integration, true);
            $response = $this->send($integration, $method, $path, $payload, $headers, $token);
        }

        if ($response->status() === 429) {
            $retryAfter = $response->header('Retry-After');
            throw new RuntimeException('Travel Terminus rate limit reached. Retry-After: '.($retryAfter ?: 'not supplied').'.');
        }

        if (!$response->successful()) {
            $code = (string) data_get($response->json(), 'code', 'supplier_error');
            throw new RuntimeException('Travel Terminus request failed (HTTP '.$response->status().', '.$code.').');
        }

        return $response;
    }

    private function send(array $integration, string $method, string $path, array $payload, array $headers, string $token)
    {
        $request = $this->http($integration['base_url'])
            ->withHeaders(array_merge($headers, ['access-token' => $token]));

        return strtoupper($method) === 'GET'
            ? $request->get($path, $payload)
            : $request->post($path, $payload);
    }

    /**
     * Search returns SSE events. The complete response is parsed into event
     * objects here; the UI can later consume these progressively via a stream route.
     */
    public function search(array $criteria, string $endUserIp, string $browserAgent): array
    {
        $integration = $this->integration();
        $query = [
            'searchAirLegs' => json_encode($criteria['search_air_legs'], JSON_THROW_ON_ERROR),
            'paxes' => json_encode($criteria['passengers'], JSON_THROW_ON_ERROR),
            'travelPreferences' => json_encode($criteria['travel_preferences'], JSON_THROW_ON_ERROR),
            'endUserIP' => $endUserIp,
            'endUserBrowserAgent' => Str::limit($browserAgent, 1000, ''),
        ];

        $response = $this->request(
            $integration,
            'GET',
            '/api/flights/search-stream',
            $query,
            ['Accept' => 'text/event-stream', 'Currency-Preference' => strtoupper($criteria['currency'] ?? 'USD')]
        );

        return $this->parseServerSentEvents($response->body());
    }

    public function brandedFare(array $payload): array
    {
        $integration = $this->integration();
        $required = ['searchReqId', 'hashReqKey', 'flightObject', 'endUserIP', 'endUserBrowserAgent'];
        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new RuntimeException('Missing required Branded Fare field: '.$field);
            }
        }

        $response = $this->request($integration, 'POST', '/api/flights/branded-fare', $payload);
        $data = $response->json();

        if (data_get($data, 'data.status') !== 'success') {
            throw new RuntimeException('Travel Terminus could not return branded fares.');
        }

        return $data;
    }

    private function parseServerSentEvents(string $body): array
    {
        $events = [];
        $dataLines = [];

        foreach (preg_split('/\r\n|\n|\r/', $body) as $line) {
            if ($line === '') {
                if ($dataLines !== []) {
                    $decoded = json_decode(implode("\n", $dataLines), true);
                    if (is_array($decoded)) {
                        $events[] = $decoded;
                    }
                    $dataLines = [];
                }
                continue;
            }

            if (str_starts_with($line, 'data:')) {
                $dataLines[] = ltrim(substr($line, 5));
            }
        }

        if ($dataLines !== []) {
            $decoded = json_decode(implode("\n", $dataLines), true);
            if (is_array($decoded)) {
                $events[] = $decoded;
            }
        }

        return $events;
    }
}
