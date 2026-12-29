<?php

namespace App\\Services\\Payments;

use Illuminate\\Http\\Client\\PendingRequest;
use Illuminate\\Support\\Facades\\Http;
use RuntimeException;

class SnippeClient
{
    private function request(): PendingRequest
    {
        $key = (string) config('services.snippe.api_key', '');
        if ($key === '') {
            throw new RuntimeException('Snippe API credentials are not configured.');
        }

        return Http::baseUrl(rtrim((string) config('services.snippe.base_url', 'https://api.snippe.sh'), '/'))
            ->acceptJson()
            ->asJson()
            ->withToken($key)
            ->connectTimeout(10)
            ->timeout(25);
    }

    public function createMobilePayment(array $payload, string $idempotencyKey): array
    {
        $response = $this->request()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/v1/payments', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Snippe rejected the payment request (HTTP '.$response->status().'): '.mb_substr((string) data_get($response->json(), 'message', 'Payment request failed.'), 0, 300));
        }

        $data = $response->json('data');
        if (! is_array($data) || ! filled($data['reference'] ?? null)) {
            throw new RuntimeException('Snippe returned an invalid payment response.');
        }

        return $data;
    }

    public function payment(string $reference): array
    {
        $response = $this->request()->get('/v1/payments/'.rawurlencode($reference));
        if (! $response->successful()) {
            throw new RuntimeException('Snippe payment lookup failed (HTTP '.$response->status().').');
        }

        $data = $response->json('data');
        if (! is_array($data)) {
            throw new RuntimeException('Snippe returned an invalid payment status response.');
        }

        return $data;
    }

    public function balance(): array
    {
        $response = $this->request()->get('/v1/payments/balance');
        if (! $response->successful()) {
            throw new RuntimeException('Snippe connection test failed (HTTP '.$response->status().').');
        }

        return (array) $response->json('data', []);
    }

    public static function verifyWebhook(string $payload, string $timestamp, string $signature, string $secret, int $tolerance = 300): bool
    {
        if ($timestamp === '' || ! ctype_digit($timestamp) || $signature === '' || $secret === '') {
            return false;
        }

        $eventTime = (int) $timestamp;
        if (abs(time() - $eventTime) > max(30, $tolerance)) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return hash_equals($expected, strtolower(trim($signature)));
    }
}
