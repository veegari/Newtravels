<?php

namespace App\Contracts;

/**
 * Internal contract implemented by each external hotel-provider adapter.
 *
 * details() returns normalized hotel, room and option data as documented in
 * HotelSuppliers/README.md. Preserve native provider booking payloads.
 */
interface HotelSupplier
{
    /** Retrieve current hotel details, room rates and bookable options. */
    public function details(array $criteria): array;

    /**
     * Submit the native provider payload using a stable platform booking reference
     * as the provider idempotency or correlation key. Return status: confirmed, pending or failed,
     * plus optional pnr, raw_response and error fields.
     */
    public function book(array $bookingData, string $idempotencyKey): array;
}