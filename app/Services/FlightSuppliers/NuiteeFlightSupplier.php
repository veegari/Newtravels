<?php

namespace App\Services\FlightSuppliers;

use App\Contracts\FlightSupplier;
use App\Contracts\SupplierBookingStatusChecker;
use InvalidArgumentException;
use Throwable;

class NuiteeFlightSupplier implements FlightSupplier, SupplierBookingStatusChecker
{
    public function __construct(private readonly NuiteeClient $client)
    {
    }

    public function search(array $criteria): array
    {
        $origin = strtoupper(trim((string) ($criteria['origin'] ?? '')));
        $destination = strtoupper(trim((string) ($criteria['destination'] ?? '')));
        $departure = (string) ($criteria['departure_date'] ?? '');

        if (! preg_match('/^[A-Z]{3}$/', $origin) || ! preg_match('/^[A-Z]{3}$/', $destination)
            || $origin === $destination || ! $this->validDate($departure)) {
            throw new InvalidArgumentException('Valid IATA origin, destination and departure date are required for Nuitee.');
        }

        $legs = [[
            'origin' => $origin,
            'destination' => $destination,
            'date' => $departure,
            'direction' => 'OUTBOUND',
        ]];

        $returnDate = trim((string) ($criteria['return_date'] ?? ''));
        if ($returnDate !== '') {
            if (! $this->validDate($returnDate) || $returnDate <= $departure) {
                throw new InvalidArgumentException('The Nuitee return date must be after the departure date.');
            }
            $legs[] = [
                'origin' => $destination,
                'destination' => $origin,
                'date' => $returnDate,
                'direction' => 'INBOUND',
            ];
        }

        $adults = (int) ($criteria['adults'] ?? 1);
        $children = (int) ($criteria['children'] ?? 0);
        $infants = (int) ($criteria['infants'] ?? 0);
        if ($adults < 1 || $children < 0 || $infants < 0 || $adults + $children + $infants > 9 || $adults < $infants) {
            throw new InvalidArgumentException('Nuitee requires at least one adult, no more than nine passengers, and at least one adult per infant.');
        }

        $payload = [
            'legs' => $legs,
            'adults' => $adults,
            'children' => $children,
            'infants' => $infants,
            'currency' => strtoupper((string) ($criteria['currency'] ?? 'USD')),
            'country' => strtoupper((string) ($criteria['country'] ?? 'TZ')),
        ];

        $cabin = strtoupper(str_replace('-', '_', (string) ($criteria['cabin_class'] ?? 'economy')));
        if (in_array($cabin, ['ECONOMY', 'PREMIUM_ECONOMY', 'BUSINESS', 'FIRST'], true)) {
            $payload['cabinClass'] = $cabin;
        }

        if (! empty($criteria['children_ages'])) $payload['childrenAges'] = array_values($criteria['children_ages']);
        if (! empty($criteria['infant_ages'])) $payload['infantAges'] = array_values($criteria['infant_ages']);
        if (! empty($criteria['session_id'])) $payload['sessionId'] = (string) $criteria['session_id'];
        if (isset($criteria['filters']) && is_array($criteria['filters'])) $payload['filters'] = $criteria['filters'];

        $response = $this->client->search($payload, ! (bool) ($criteria['test_mode'] ?? false));

        return [
            'provider' => 'nuitee',
            'search_id' => data_get($response, 'data.0.searchId', data_get($response, 'searchId')),
            'session_id' => data_get($response, 'data.0.sessionId', data_get($response, 'sessionId')),
            'data' => $response['data'] ?? [],
            'raw_response' => $response,
        ];
    }

    public function verify(string $offerId, ?string $sessionId = null): array
    {
        if (trim($offerId) === '') throw new InvalidArgumentException('A Nuitee offerId is required.');
        return $this->client->verify($offerId, $sessionId, true);
    }

    public function prebook(array $payload): array
    {
        if (empty($payload['offerId']) || empty($payload['contact']) || empty($payload['passengers'])) {
            throw new InvalidArgumentException('Nuitee prebook requires offerId, contact and passenger details.');
        }
        return $this->client->prebook($payload, true);
    }

    public function book(array $bookingData, string $idempotencyKey): array
    {
        $prebookId = trim((string) ($bookingData['prebookId'] ?? ''));
        $payment = $bookingData['payment'] ?? null;
        if ($prebookId === '' || ! is_array($payment) || empty($payment['method'])) {
            return ['status' => 'failed', 'error' => 'Nuitee booking requires a completed prebook and confirmed payment details.'];
        }

        try {
            $response = $this->client->book([
                'prebookId' => $prebookId,
                'payment' => $payment,
                'clientReference' => substr($idempotencyKey, 0, 255),
            ], true);
            $data = data_get($response, 'data.0', data_get($response, 'data', $response));
            $booking = data_get($data, 'booking', data_get($response, 'booking', $data));
            $bookingId = (string) data_get($booking, 'bookingId', data_get($data, 'bookingId', data_get($booking, 'id', '')));
            $bookingRef = (string) data_get($booking, 'bookingRef', data_get($data, 'bookingRef', ''));
            $pnr = (string) data_get($booking, 'airlineLocators.0.airlinePnr', '');

            return [
                'status' => strtoupper((string) data_get($booking, 'status', '')) === 'CONFIRMED' ? 'confirmed' : 'pending',
                'pnr' => $pnr !== '' ? $pnr : null,
                'raw_response' => [
                    'booking_id' => $bookingId,
                    'booking_ref' => $bookingRef,
                    'booking' => $response,
                    'reconciliation_required' => $bookingId === '' || $pnr === '',
                ],
            ];
        } catch (Throwable $exception) {
            report($exception);
            $status = (int) $exception->getCode();
            return [
                'status' => $status >= 400 && $status < 500 ? 'failed' : 'unknown',
                'error' => $status >= 400 && $status < 500
                    ? 'Nuitee rejected the booking request. Review the supplier response.'
                    : 'Nuitee booking outcome is not confirmed. Reconcile the prebook before retrying.',
            ];
        }
    }


    /**
     * Fetch the current state of an existing Nuitee flight booking.
     * This is a read-only GET; it never creates or retries a reservation.
     */
    public function checkBookingStatus(array $bookingData, string $bookingReference): array
    {
        $savedResponse = $bookingData['_platform_supplier_response'] ?? [];
        $bookingId = trim((string) data_get($savedResponse, 'booking_id',
            data_get($savedResponse, 'booking.data.0.booking.bookingId',
                data_get($savedResponse, 'booking.data.booking.bookingId', ''))));

        if ($bookingId === '') {
            return [
                'status' => 'unknown',
                'error' => 'Nuitee booking ID is missing; automatic status lookup is not possible.',
                'raw_response' => null,
            ];
        }

        $response = $this->client->getBooking($bookingId, true);
        $booking = data_get($response, 'data.0.booking',
            data_get($response, 'data.0', data_get($response, 'data.booking', data_get($response, 'data', $response))));
        $providerStatus = strtoupper((string) data_get($booking, 'status', 'UNKNOWN'));

        $status = match ($providerStatus) {
            'CONFIRMED' => 'confirmed',
            'PENDING_CONFIRMATION', 'CREATED' => 'pending',
            'CANCELLED', 'CANCELLED_WITH_CHARGES', 'CANCELED' => 'cancelled',
            'FAILED', 'REJECTED' => 'failed',
            default => 'unknown',
        };

        $pnr = (string) data_get($booking, 'airlineLocators.0.airlinePnr', '');
        $ticketData = data_get($booking, 'ticketData');

        return [
            'status' => $status,
            'pnr' => $pnr !== '' ? $pnr : null,
            'booking_id' => $bookingId,
            'booking_ref' => data_get($booking, 'bookingRef', data_get($savedResponse, 'booking_ref')),
            'ticket_data' => $ticketData,
            'ticket_issued' => $status === 'confirmed',
            'raw_response' => $response,
        ];
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
