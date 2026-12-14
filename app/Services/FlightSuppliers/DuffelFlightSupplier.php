<?php

namespace App\Services\FlightSuppliers;

use App\Contracts\FlightSupplier;
use InvalidArgumentException;
use Throwable;

class DuffelFlightSupplier implements FlightSupplier
{
    public function __construct(private readonly DuffelClient $client)
    {
    }

    /**
     * Accepts Umepata search criteria and returns Duffel's native offer
     * request, retaining the original offer objects for later checkout.
     */
    public function search(array $criteria): array
    {
        $origin = strtoupper(trim((string) ($criteria['origin'] ?? '')));
        $destination = strtoupper(trim((string) ($criteria['destination'] ?? '')));
        $departure = (string) ($criteria['departure_date'] ?? '');
        if ($origin === '' || $destination === '' || $departure === '') {
            throw new InvalidArgumentException('Origin, destination and departure date are required for Duffel flight search.');
        }

        $slices = [[
            'origin' => $origin,
            'destination' => $destination,
            'departure_date' => $departure,
        ]];

        if (! empty($criteria['return_date'])) {
            $slices[] = [
                'origin' => $destination,
                'destination' => $origin,
                'departure_date' => (string) $criteria['return_date'],
            ];
        }

        $passengers = [];
        $adults = max(1, (int) ($criteria['adults'] ?? 1));
        for ($i = 0; $i < $adults; $i++) {
            $passengers[] = ['type' => 'adult'];
        }
        foreach (($criteria['child_ages'] ?? []) as $age) {
            $age = filter_var($age, FILTER_VALIDATE_INT);
            if ($age === false || $age < 0 || $age > 17) {
                throw new InvalidArgumentException('Every child passenger must have a valid age from 0 to 17.');
            }
            $passengers[] = ['age' => $age];
        }

        if (count($passengers) > 9) {
            throw new InvalidArgumentException('Duffel supports up to nine passengers per order.');
        }

        $cabin = strtolower((string) ($criteria['cabin_class'] ?? 'economy'));
        if (! in_array($cabin, ['economy', 'premium_economy', 'business', 'first'], true)) {
            throw new InvalidArgumentException('The selected cabin class is not supported by Duffel.');
        }

        $result = $this->client->search([
            'slices' => $slices,
            'passengers' => $passengers,
            'cabin_class' => $cabin,
        ]);

        return [
            'provider' => 'duffel',
            'offer_request_id' => $result['id'] ?? null,
            'offers' => $result['offers'] ?? [],
            'passengers' => $result['passengers'] ?? [],
            'slices' => $result['slices'] ?? $slices,
            'raw_response' => $result,
        ];
    }

    /**
     * The booking snapshot must contain offer_id, expected_total_amount,
     * expected_total_currency, passengers (including Duffel passenger IDs),
     * and any services selected by the traveller.
     */
    public function book(array $bookingData, string $idempotencyKey): array
    {
        $offerId = trim((string) ($bookingData['offer_id'] ?? ''));
        $expectedAmount = (string) ($bookingData['expected_total_amount'] ?? '');
        $expectedCurrency = strtoupper((string) ($bookingData['expected_total_currency'] ?? ''));
        $passengers = $bookingData['passengers'] ?? [];

        if ($offerId === '' || ! is_numeric($expectedAmount) || $expectedCurrency === '' || ! is_array($passengers) || $passengers === []) {
            return ['status' => 'failed', 'error' => 'The saved Duffel booking payload is incomplete.'];
        }

        try {
            // Duffel offers expire. Retrieve the selected offer immediately
            // before order creation and never silently accept a changed price.
            $offer = $this->client->getOffer($offerId);
            if (strtoupper((string) ($offer['total_currency'] ?? '')) !== $expectedCurrency
                || abs((float) ($offer['total_amount'] ?? -1) - (float) $expectedAmount) > 0.01) {
                return [
                    'status' => 'failed',
                    'error' => 'The selected Duffel fare changed after checkout. No airline order was created.',
                    'raw_response' => ['latest_offer' => $offer],
                ];
            }

            $payment = [
                'type' => 'balance',
                'currency' => $expectedCurrency,
                'amount' => number_format((float) $expectedAmount, 2, '.', ''),
            ];

            $orderPayload = [
                'type' => 'instant',
                'selected_offers' => [$offerId],
                'payments' => [$payment],
                'passengers' => $passengers,
                'metadata' => [
                    'umepata_booking_reference' => substr($idempotencyKey, 0, 100),
                ],
            ];

            $order = $this->client->createOrder($orderPayload);
            $orderId = (string) ($order['id'] ?? '');
            $pnr = (string) ($order['booking_reference'] ?? '');

            if ($orderId === '' || $pnr === '') {
                return [
                    'status' => 'pending',
                    'error' => 'Duffel accepted the order request but did not return a complete booking reference. Reconcile before retrying.',
                    'raw_response' => $order,
                ];
            }

            return [
                'status' => 'confirmed',
                'pnr' => $pnr,
                'raw_response' => [
                    'order_id' => $orderId,
                    'booking_reference' => $pnr,
                    'order' => $order,
                ],
            ];
        } catch (Throwable $exception) {
            report($exception);
            $status = (int) $exception->getCode();
            return [
                'status' => $status >= 400 && $status < 500 ? 'failed' : 'unknown',
                'error' => $status >= 400 && $status < 500
                    ? 'Duffel rejected the order request. Review the supplier response before taking further action.'
                    : 'Duffel order outcome could not be confirmed. Reconcile with Duffel before retrying.',
            ];
        }
    }
}
