<?php

namespace App\Contracts;

/**
 * Optional capability for provider adapters that implement cancellation.
 * No supplier is assumed to support cancellation until its API contract and
 * credentials have been configured and the adapter implements this interface.
 */
interface SupplierBookingCancellation
{
    /**
     * Submit the provider-native cancellation request.
     *
     * Return status: confirmed, pending, rejected or unknown, plus optional
     * cancellation_reference, raw_response and error.
     */
    public function cancelBooking(array $bookingData, string $bookingReference): array;
}
