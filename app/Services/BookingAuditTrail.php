<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Append-only, minimal audit history for booking lifecycle operations.
 * Sensitive supplier payloads, card data, credentials and guest PII are never stored.
 */
class BookingAuditTrail
{
    public function record(
        string $module,
        string $reference,
        string $event,
        string $summary,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        array $metadata = [],
        ?string $actorType = null,
        ?string $actorId = null,
    ): void {
        try {
            if (! Schema::hasTable('booking_audit_events')) {
                return;
            }

            $user = Auth::user();
            $safeMetadata = $this->sanitize($metadata);

            DB::table('booking_audit_events')->insert([
                'module' => substr($module, 0, 20),
                'booking_reference' => substr($reference, 0, 64),
                'event' => substr($event, 0, 80),
                'actor_type' => $actorType ?? ($user ? 'staff' : 'system'),
                'actor_id' => $actorId ?? ($user ? (string) $user->getAuthIdentifier() : null),
                'from_status' => $fromStatus ? substr($fromStatus, 0, 32) : null,
                'to_status' => $toStatus ? substr($toStatus, 0, 32) : null,
                'summary' => substr($summary, 0, 255),
                'metadata' => $safeMetadata === [] ? null : json_encode($safeMetadata, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            // Audit persistence must not cause payment or reservation fulfilment to fail.
            report($exception);
        }
    }

    private function sanitize(array $metadata): array
    {
        $allowed = [
            'gateway', 'transaction_id', 'amount', 'currency', 'supplier',
            'attempt', 'pnr', 'error_code', 'reason', 'reconciliation_count',
        ];
        $safe = [];
        foreach ($allowed as $key) {
            if (! array_key_exists($key, $metadata) || ! is_scalar($metadata[$key])) {
                continue;
            }
            $value = (string) $metadata[$key];
            $safe[$key] = in_array($key, ['transaction_id', 'pnr', 'reason'], true)
                ? substr($value, 0, 120)
                : substr($value, 0, 64);
        }

        return $safe;
    }
}
