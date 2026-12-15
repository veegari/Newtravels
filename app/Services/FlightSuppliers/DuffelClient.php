<?php

namespace App\Services\FlightSuppliers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DuffelClient
{
    private function integration(bool $requireEnabled = true): array
    {
        $row = DB::table('supplier_integrations')->where('provider', 'duffel')->first();

        if (! $row || ! $row->credentials) {
            throw new RuntimeException('Duffel access token has not been configured.');
        }
        if ($requireEnabled && ! (bool) $row->enabled) {
            throw new RuntimeException('Duffel is disabled until its integration is certified.');
        }
        if (! in_array((string) $row->environment, ['test', 'live'], true)) {
            throw new RuntimeException('Duffel environment is invalid.');
        }

        $credentials = json_decode(Crypt::decryptString($row->credentials), true) ?: [];
        $token = trim((string) ($credentials[$row->environment]['access_token'] ?? ''));

        if ($token === '') {
            throw new RuntimeException('Duffel access token is missing for the selected environment.');
        }

        return ['token' => $token, 'environment' => (string) $row->environment];
    }

    private function http(bool $requireEnabled = true, int $timeoutSeconds = 60): PendingRequest
    {
        $integration = $this->integration($requireEnabled);

        return Http::baseUrl('https://api.duffel.com')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout($timeoutSeconds)
            ->withHeaders([
                'Authorization' => 'Bearer '.$integration['token'],
                'Duffel-Version' => 'v2',
            ]);
    }

    public function request(string $method, string $path, array $payload = [], array $query = [], bool $requireEnabled = true, int $timeoutSeconds = 60): array
    {
        $request = $this->http($requireEnabled, $timeoutSeconds);
        $url = $path.($query !== [] ? '?'.http_build_query($query) : '');
        $response = strtoupper($method) === 'GET'
            ? $request->get($url)
            : $request->post($url, $payload);

        if (! $response->successful()) {
            $message = (string) data_get($response->json(), 'errors.0.message', 'Duffel API request failed.');
            throw new RuntimeException(
                'Duffel API returned HTTP '.$response->status().': '.$message,
                $response->status()
            );
        }

        $data = $response->json();
        if (! is_array($data) || ! is_array($data['data'] ?? null)) {
            throw new RuntimeException('Duffel returned an unexpected response format.');
        }

        return $data['data'];
    }

    /** Airport and city autocomplete. Uses the saved token without enabling bookings. */
    public function placeSuggestions(string $query): array
    {
        return $this->request('GET', '/places/suggestions', [], ['query' => $query], false, 12);
    }

    /** Read-only credential check; deliberately works while the supplier is disabled. */
    public function testConnection(): array
    {
        $integration = $this->integration(false);
        if ($integration['environment'] !== 'test' || ! str_starts_with($integration['token'], 'duffel_test_')) {
            throw new RuntimeException('Duffel Test environment requires a test access token beginning with duffel_test_.');
        }

        return $this->request('GET', '/air/offer_requests', [], ['limit' => 1], false);
    }

    /** Test-mode search used by admin certification while the supplier stays disabled. */
    public function testSearch(array $payload): array
    {
        $integration = $this->integration(false);
        if ($integration['environment'] !== 'test' || ! str_starts_with($integration['token'], 'duffel_test_')) {
            throw new RuntimeException('Duffel search certification requires the Test environment and a test access token.');
        }

        return $this->request('POST', '/air/offer_requests', ['data' => $payload], ['return_offers' => 'true'], false);
    }

    public function search(array $payload): array
    {
        return $this->request('POST', '/air/offer_requests', ['data' => $payload], ['return_offers' => 'true']);
    }

    public function getOffer(string $offerId): array
    {
        return $this->request('GET', '/air/offers/'.rawurlencode($offerId));
    }

    /** Read-only offer refresh for certification before supplier activation. */
    public function testGetOffer(string $offerId): array
    {
        $integration = $this->integration(false);
        if ($integration['environment'] !== 'test' || ! str_starts_with($integration['token'], 'duffel_test_')) {
            throw new RuntimeException('Duffel fare certification requires the Test environment and a test access token.');
        }

        return $this->request('GET', '/air/offers/'.rawurlencode($offerId), [], [], false);
    }

    public function createOrder(array $payload): array
    {
        return $this->request('POST', '/air/orders', ['data' => $payload], [], true, 135);
    }

    public function getOrder(string $orderId): array
    {
        return $this->request('GET', '/air/orders/'.rawurlencode($orderId));
    }
}
