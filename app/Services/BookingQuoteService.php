<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use RuntimeException;

class BookingQuoteService
{
    private const MODULES = ['flights', 'hotels', 'tours', 'cars'];

    public function issue(string $module, string|int $userId, array $quote, int $ttlSeconds = 600): string
    {
        if (! in_array($module, self::MODULES, true) || $userId === '') {
            throw new InvalidArgumentException('A supported module and customer are required.');
        }

        if (! isset($quote['record']) || ! is_array($quote['record'])) {
            throw new InvalidArgumentException('The quote must contain a server-generated booking record snapshot.');
        }

        return Crypt::encryptString(json_encode([
            'id' => (string) Str::uuid(),
            'module' => $module,
            'user_id' => (string) $userId,
            'issued_at' => Carbon::now()->timestamp,
            'expires_at' => Carbon::now()->addSeconds(max(60, min($ttlSeconds, 1800)))->timestamp,
            'quote' => $quote,
        ], JSON_THROW_ON_ERROR));
    }

    public function claim(string $token, string $module, string|int $userId): array
    {
        $quote = $this->resolve($token, $module, $userId);
        $key = hash('sha256', $token);

        try {
            DB::transaction(function () use ($key): void {
                DB::table('booking_quote_claims')->where('expires_at', '<=', now())->delete();
                DB::table('booking_quote_claims')->insert([
                    'token_hash' => $key,
                    'expires_at' => now()->addMinutes(30),
                    'created_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? '');
            if (in_array($sqlState, ['23000', '23505'], true)) {
                throw new InvalidArgumentException('This booking quote has already been used. Please request a fresh quote.', previous: $exception);
            }

            throw $exception;
        }

        return $quote;
    }

    public function resolve(string $token, string $module, string|int $userId): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $exception) {
            throw new InvalidArgumentException('The booking quote is invalid or has expired.', previous: $exception);
        }

        if (! is_array($payload)
            || ($payload['module'] ?? null) !== $module
            || (string) ($payload['user_id'] ?? '') !== (string) $userId
            || ! is_int($payload['expires_at'] ?? null)
            || $payload['expires_at'] < Carbon::now()->timestamp
            || ! is_array($payload['quote'] ?? null)
            || ! is_array($payload['quote']['record'] ?? null)) {
            throw new InvalidArgumentException('The booking quote is invalid, expired, or belongs to another account.');
        }

        return $payload['quote'];
    }
}
