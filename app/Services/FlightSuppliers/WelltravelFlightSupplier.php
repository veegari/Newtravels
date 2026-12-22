<?php

namespace App\\Services\\FlightSuppliers;

use App\\Contracts\\FlightSupplier;
use InvalidArgumentException;
use Throwable;

class WelltravelFlightSupplier implements FlightSupplier
{
    public function __construct(private readonly WelltravelClient $client)
    {
    }

    public function search(array $criteria): array
    {
        $origin = strtoupper(trim((string) ($criteria['origin'] ?? '')));
        $destination = strtoupper(trim((string) ($criteria['destination'] ?? '')));
        $departure = (string) ($criteria['departure_date'] ?? '');

        if (! preg_match('/^[A-Z]{3}$/', $origin) || ! preg_match('/^[A-Z]{3}$/', $destination)
            || $origin === $destination || $departure === '') {
            throw new InvalidArgumentException('Valid origin, destination and departure date are required.');
        }

        $trips = [[
            'origin' => $origin,
            'destination' => $destination,
            'date' => $departure,
            'cabin_class' => (string) ($criteria['cabin_class'] ?? 'economy'),
        ]];

        if (! empty($criteria['return_date'])) {
            $trips[] = [
                'origin' => $destination,
                'destination' => $origin,
                'date' => (string) $criteria['return_date'],
                'cabin_class' => (string) ($criteria['cabin_class'] ?? 'economy'),
            ];
        }

        $adults = (int) ($criteria['adults'] ?? 1);
        $children = (int) ($criteria['children'] ?? 0);
        $infants = (int) ($criteria['infants'] ?? 0);
        if ($adults < 1 || $adults <= $infants || ($adults + $children + $infants) > 9) {
            throw new InvalidArgumentException('Welltravel requires at least one adult, more adults than infants, and no more than nine passengers.');
        }

        $payload = [
            'trips' => $trips,
            'adults' => $adults,
            'children' => $children,
            'infants' => $infants,
            'passenger_code' => null,
            'currency' => strtoupper((string) ($criteria['currency'] ?? 'USD')),
            'include_welltravel_results' => true,
            // Welltravel's own inventory does not need a GDS account/IPCC.
            // The API documents accounts as an object; an empty object selects
            // Welltravel suppliers without selecting an external GDS account.
            'accounts' => (object) [],
        ];

        if (array_key_exists('non_stop', $criteria)) {
            $payload['non_stop'] = (bool) $criteria['non_stop'];
        }

        return ['provider' => 'welltravel'] + $this->client->search($payload);
    }

    /**
     * A booking must re-select the result before reservation. The caller must
     * provide traveler details in Welltravel's documented reservation format.
     */
    public function book(array $bookingData, string $idempotencyKey): array
    {
        $resultId = trim((string) ($bookingData['result_id'] ?? ''));
        $travelers = $bookingData['travelers'] ?? [];
        if ($resultId === '' || ! is_array($travelers) || $travelers === []) {
            return ['status' => 'failed', 'error' => 'The saved Welltravel reservation payload is incomplete.'];
        }

        try {
            $selected = $this->client->selectResult($resultId);
            if (isset($selected['available']) && $selected['available'] === false) {
                return ['status' => 'failed', 'error' => 'The selected Welltravel flight is no longer available.'];
            }

            $reservation = $this->client->reserve($resultId, $travelers);
            $reservationId = (string) ($reservation['id'] ?? '');
            if ($reservationId === '') {
                return [
                    'status' => 'unknown',
                    'error' => 'Welltravel did not return a reservation ID. Reconcile with the supplier before retrying.',
                    'raw_response' => $reservation,
                ];
            }

            return [
                'status' => 'pending',
                'pnr' => null,
                'raw_response' => [
                    'reservation_id' => $reservationId,
                    'reservation' => $reservation,
                    'selection' => $selected,
                    'reconciliation_required' => true,
                ],
            ];
        } catch (Throwable $exception) {
            report($exception);
            $status = (int) $exception->getCode();

            return [
                'status' => $status >= 400 && $status < 500 ? 'failed' : 'unknown',
                'error' => $status >= 400 && $status < 500
                    ? 'Welltravel rejected the reservation request.'
                    : 'Welltravel reservation outcome is not confirmed. Reconcile before retrying.',
            ];
        }
    }
}
