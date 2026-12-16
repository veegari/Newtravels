<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $mode = (string) $request->query('hub_mode', $request->query('hub.mode', ''));
        $token = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));
        $expected = $this->credential('verify_token', (string) config('services.whatsapp.verify_token', ''));

        if ($mode !== 'subscribe' || $expected === '' || $token === '' || ! hash_equals($expected, $token)) {
            return response('Forbidden', Response::HTTP_FORBIDDEN);
        }

        if (Schema::hasTable('whatsapp_settings')) {
            DB::table('whatsapp_settings')->updateOrInsert(
                ['id' => 1],
                ['webhook_verified_at' => now(), 'updated_at' => now(), 'created_at' => now()]
            );
        }

        return response($challenge, Response::HTTP_OK)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $secret = $this->credential('app_secret', (string) config('services.whatsapp.app_secret', ''));
        $signature = (string) $request->header('X-Hub-Signature-256', '');

        if ($secret === '' || ! $this->validSignature($payload, $signature, $secret)) {
            return response()->json(['message' => 'Invalid WhatsApp webhook signature.'], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return response()->json(['message' => 'Invalid webhook payload.'], Response::HTTP_BAD_REQUEST);
        }

        if (($event['object'] ?? null) !== 'whatsapp_business_account' || ! is_array($event['entry'] ?? null)) {
            return response()->json(['message' => 'Unsupported webhook payload.'], Response::HTTP_BAD_REQUEST);
        }

        $messageCount = 0;
        $statusCount = 0;
        foreach ($event['entry'] as $entry) {
            foreach (($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') !== 'messages' || ! is_array($change['value'] ?? null)) {
                    continue;
                }
                $value = $change['value'];
                $messageCount += is_array($value['messages'] ?? null) ? count($value['messages']) : 0;
                $statusCount += is_array($value['statuses'] ?? null) ? count($value['statuses']) : 0;
            }
        }

        if (Schema::hasTable('whatsapp_settings')) {
            DB::table('whatsapp_settings')->updateOrInsert(
                ['id' => 1],
                ['last_webhook_at' => now(), 'updated_at' => now(), 'created_at' => now()]
            );
        }

        Log::info('WhatsApp webhook received.', ['message_count' => $messageCount, 'status_count' => $statusCount]);

        return response()->json(['received' => true]);
    }

    private function credential(string $key, string $fallback = ''): string
    {
        if (Schema::hasTable('whatsapp_settings')) {
            $row = DB::table('whatsapp_settings')->first();
            if ($row?->credentials) {
                try {
                    $credentials = json_decode(Crypt::decryptString($row->credentials), true, 512, JSON_THROW_ON_ERROR) ?: [];
                    if (filled($credentials[$key] ?? null)) {
                        return (string) $credentials[$key];
                    }
                } catch (\Throwable) {
                    // Keep environment-variable fallback available during migration and key rotation.
                }
            }
        }

        return $fallback;
    }

    private function validSignature(string $payload, string $signature, string $secret): bool
    {
        if (! str_starts_with($signature, 'sha256=')) {
            return false;
        }

        $provided = substr($signature, 7);
        return $provided !== '' && hash_equals(hash_hmac('sha256', $payload, $secret), $provided);
    }
}