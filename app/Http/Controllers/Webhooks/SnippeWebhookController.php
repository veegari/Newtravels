<?php

namespace App\\Http\\Controllers\\Webhooks;

use App\\Http\\Controllers\\Controller;
use App\\Services\\Payments\\SnippeClient;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Symfony\\Component\\HttpFoundation\\Response;

class SnippeWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $secret = (string) config('services.snippe.webhook_secret', '');
        $timestamp = (string) $request->header('X-Webhook-Timestamp', '');
        $signature = (string) $request->header('X-Webhook-Signature', '');

        if ($secret === '' || ! SnippeClient::verifyWebhook(
            $payload,
            $timestamp,
            $signature,
            $secret,
            (int) config('services.snippe.webhook_tolerance', 300),
        )) {
            return response()->json(['message' => 'Invalid Snippe webhook signature.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\\JsonException) {
            return response()->json(['message' => 'Invalid webhook payload.'], Response::HTTP_BAD_REQUEST);
        }

        $eventId = (string) ($event['id'] ?? '');
        $eventType = (string) ($event['type'] ?? $request->header('X-Webhook-Event', ''));
        $data = $event['data'] ?? [];

        if ($eventId === '' || ! preg_match('/^[A-Za-z0-9._:-]{1,100}$/', $eventId)
            || ! in_array($eventType, ['payment.completed', 'payment.failed', 'payment.cancelled', 'payment.reversed'], true)
            || ! is_array($data) || ! filled($data['reference'] ?? null)) {
            return response()->json(['message' => 'Unsupported or incomplete Snippe webhook event.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::table('snippe_webhook_events')->insertOrIgnore([
            'event_id' => $eventId,
            'event_type' => $eventType,
            'payment_reference' => (string) $data['reference'],
            'livemode' => (bool) ($event['livemode'] ?? false),
            'payload' => json_encode($event, JSON_THROW_ON_ERROR),
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Event capture is deliberately separate from booking settlement.
        // A payment is never marked paid merely because a webhook was received.
        return response()->json(['received' => true]);
    }
}
