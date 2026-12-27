<?php

namespace App\Services\FlightSuppliers;

use Illuminate\Support\Arr;

/**
 * Reads Nuitee's answer to "complete a booking".
 *
 * Nuitee's documentation names the fields (bookingId, bookingRef, airlineLocators[].airlinePnr, status) but not where
 * they sit in the answer, and an HTTP 2xx already means a booking exists. So this looks for the fields wherever they
 * are, shallowest first, instead of only at one fixed place. A booking answer that is not understood must never be
 * shown to a traveller who has already paid as if the booking had failed.
 */
class NuiteeBookingAnswer
{
    /** Words an answer uses for "the airline has the booking". */
    private const CONFIRMED = ['confirmed', 'success', 'successful', 'ok', 'completed', 'booked', 'ticketed', 'issued'];

    /** Words an answer uses for "this booking is dead". */
    private const FAILED = ['failed', 'failure', 'cancelled', 'canceled', 'rejected', 'declined', 'error', 'expired', 'refused'];

    /**
     * `state` is "confirmed", "pending" (the airline has not confirmed yet) or "failed".
     *
     * @return array{id: string, ref: string, status: string, state: string, pnrs: list<string>}
     */
    public static function from(array $response): array
    {
        $flat = Arr::dot($response);

        $id = self::first($flat, ['bookingid']);
        $ref = self::first($flat, ['bookingref', 'bookingreference']);
        $status = self::first($flat, ['status']);

        $pnrs = [];
        foreach ($flat as $path => $value) {
            if (self::lastPart($path) === 'airlinepnr' && is_scalar($value) && trim((string) $value) !== '') {
                $pnrs[] = trim((string) $value);
            }
        }

        $word = strtolower($status);
        $state = in_array($word, self::FAILED, true) ? 'failed' : ($word === '' || in_array($word, self::CONFIRMED, true) ? 'confirmed' : 'pending');

        return ['id' => $id, 'ref' => $ref, 'status' => $status, 'state' => $state, 'pnrs' => array_values(array_unique($pnrs))];
    }

    /** Only the shape of an answer (names and types, never values), safe to write to the log when it is not understood. */
    public static function shape(mixed $value, int $depth = 0): mixed
    {
        if (! is_array($value)) {
            return get_debug_type($value);
        }
        if ($depth >= 4) {
            return 'array';
        }

        return array_map(fn ($item) => self::shape($item, $depth + 1), array_slice($value, 0, 25, true));
    }

    /** The value of the shallowest field with one of these names. */
    private static function first(array $flat, array $names): string
    {
        $best = '';
        $bestDepth = PHP_INT_MAX;
        foreach ($flat as $path => $value) {
            if (! in_array(self::lastPart($path), $names, true) || ! is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            $depth = substr_count((string) $path, '.');
            if ($depth < $bestDepth) {
                $best = trim((string) $value);
                $bestDepth = $depth;
            }
        }

        return $best;
    }

    private static function lastPart(int|string $path): string
    {
        $path = (string) $path;
        $dot = strrpos($path, '.');

        return strtolower($dot === false ? $path : substr($path, $dot + 1));
    }
}
