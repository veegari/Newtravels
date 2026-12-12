<?php

namespace App\Contracts;

/**
 * Shared booking contract for external flight, tour and car suppliers.
 *
 * The stable booking reference is a correlation/idempotency key only where the
 * provider explicitly supports deduplication. Never assume every provider does.
 */
interface ModuleBookingSupplier
{
    /**
     * Submit the immutable provider payload and return a normalized result:
     * status (confirmed|pending|failed), optional pnr, raw_response and error.
     */
    public function book(array $bookingData, string $idempotencyKey): array;
}
