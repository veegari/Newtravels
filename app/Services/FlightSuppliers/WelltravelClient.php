<?php

namespace App\\Services\\FlightSuppliers;

use Illuminate\\Support\\Facades\\Cache;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Http;
use RuntimeException;

class WelltravelClient
{
    private const PROVIDER = 'welltravel';

    private function credentials(): array
    {
        $row = DB::table('supplier_integrations')->where('provider', self::PROVIDER)->first();
        if (! $row || ! $row->credentials) {
            throw new RuntimeException('Welltravel Client ID and Client Secret have not been configured.');
        }

        $credentials = json_decode(Crypt::decryptString($row->credentials), true) ?: [];
        $clientId = trim((string) ($credentials['client_id'] ?? ''));
        $clientSecret = trim((string) ($credentials['client_secret'] ?? ''));

        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Both Welltravel Client ID and Client Secret are required.');
        }

        return compact('clientId', 'clientSecret');
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.welltravel.base_url', 'https://api.welltravel.com'), '/');
    }

    private function token(bool $refresh = false): string
    {
        $credentials = $this->credentials();
        $cacheKey = 'welltravel.oauth.'.hash('sha256', $credentials['clientId']);

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addMinutes(110), function () use ($credentials): string {
            $response = Http::baseUrl($this->baseUrl())
                ->acceptJson()
                ->asJson()
                ->connectTimeout(10)
                ->timeout(30)
                ->post('/oauth/token', [
                    'client_id' => $credentials['clientId'],
                    'client_secret' => $credentials['clientSecret'],
                    'grant_type' => 'client_credentials',
                ]);

            if (! $response->successful()) {
                throw new RuntimeException('Welltravel OAuth failed (HTTP '.$response->status().'): '.(string) data_get($response->json(), 'error_description', data_get($response->json(), 'message', 'Unable to obtain an access token.')));
            }

            $token = trim((string) $response->json('access_token', ''));
            if ($token === '') {
                throw new RuntimeException('Welltravel OAuth response did not include an access token.');
            }

            $expiresIn = max(120, (int) $response->json('expires_in', 7200) - 120);
            Cache::put('welltravel.oauth.'.hash('sha256', $credentials['clientId']), $token, now()->addSeconds($expiresIn));

            return $token;
        });
    }

    public function request(string $method, string $path, array $payload = [], array $query = []): array
    {
        $send = function (string $token) use ($method, $path, $payload, $query) {
            $request = Http::baseUrl($this->baseUrl())
                ->acceptJson()
                ->asJson()
                ->connectTimeout(10)
                ->timeout(75)
                ->withHeaders([
                    'Authorization' => 'Bearer '.$token,
                    'Accept-Version' => 'v1',
                ]);

            return strtoupper($method) === 'GET'
                ? $request->get($path, $query)
                : $request->post($path, $payload);
        };

        $response = $send($this->token());
        if ($response->status() === 401) {
            $response = $send($this->token(true));
        }

        if (! $response->successful()) {
            $message = (string) data_get($response->json(), 'errors.0.detail',
                data_get($response->json(), 'message', data_get($response->json(), 'error', 'Welltravel API request failed.')));
            throw new RuntimeException('Welltravel API returned HTTP '.$response->status().': '.$message, $response->status());
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Welltravel returned an unexpected response format.');
        }

        return is_array($data['data'] ?? null) ? $data['data'] : $data;
    }

    public function testConnection(): array
    {
        $token = $this->token();
        return ['authenticated' => $token !== ''];
    }

    public function isConfigured(): bool
    {
        try {
            $this->credentials();
            return true;
        } catch (\\Throwable) {
            return false;
        }
    }

    public function search(array $payload): array
    {
        $created = $this->request('POST', '/api/flights/searches', $payload);
        $searchId = trim((string) ($created['id'] ?? ''));
        if ($searchId === '') {
            throw new RuntimeException('Welltravel accepted the search but did not return a search ID.');
        }

        $results = $this->request('GET', '/api/flights/searches/'.rawurlencode($searchId).'/results', [], [
            'page' => 1,
            'per_page' => 100,
            'order_by' => 'total_price',
            'order_direction' => 'asc',
        ]);

        if (isset($results['results']) && is_array($results['results'])) {
            $offers = $results['results'];
        } elseif (array_is_list($results)) {
            $offers = $results;
        } else {
            $offers = [];
        }

        return ['search_id' => $searchId, 'offers' => $offers, 'raw_response' => $results];
    }

    public function selectResult(string $resultId): array
    {
        return $this->request('GET', '/api/flights/results/'.rawurlencode($resultId));
    }

    public function reserve(string $resultId, array $travelers): array
    {
        return $this->request('POST', '/api/flights/reservations', [
            'result_id' => $resultId,
            'travelers' => array_values($travelers),
        ]);
    }

    public function getReservation(string $reservationId): array
    {
        return $this->request('GET', '/api/reservations/'.rawurlencode($reservationId));
    }
}
