<?php

namespace App\Contracts;

/**
 * Optional capability for supplier adapters that expose a documented booking
 * lookup endpoint. Implementing this interface never submits or retries a booking.
 */
interface SupplierBookingStatusChecker
{
    /**
     * Look up an existing reservation using its saved native payload and
     * platform correlation reference. Return status: confirmed, pending,
     * failed or unknown, plus optional pnr, raw_response and error.
     */
    public function checkBookingStatus(array $bookingData, string $bookingReference): array;
}
