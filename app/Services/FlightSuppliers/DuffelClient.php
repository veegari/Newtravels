<?php

namespace App\Services\FlightSuppliers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DuffelClient
{
    private function integration(): array
    {
        $row = DB::table('supplier_integrations')->where('provider', 'duffel')->first();

        if (! $row || ! $row->credentials) {
            throw new RuntimeException('Duffel access token has not been configured.');
        }
        if (! (bool) $row->enabled) {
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

    private function http(): PendingRequest
    {
        $integration = $this->integration();

        return Http::baseUrl('https://api.duffel.com')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout(60)
            ->withHeaders([
                'Authorization' => 'Bearer '.$integration['token'],
                'Duffel-Version' => 'v2',
            ]);
    }

    public function request(string $method, string $path, array $payload = [], array $query = []): array
    {
        $request = $this->http();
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

    public function search(array $payload): array
    {
        return $this->request('POST', '/air/offer_requests', ['data' => $payload], ['return_offers' => 'true']);
    }

    public function getOffer(string $offerId): array
    {
        return $this->request('GET', '/air/offers/'.rawurlencode($offerId));
    }

    public function createOrder(array $payload): array
    {
        return $this->request('POST', '/air/orders', ['data' => $payload]);
    }

    public function getOrder(string $orderId): array
    {
        return $this->request('GET', '/air/orders/'.rawurlencode($orderId));
    }
}
