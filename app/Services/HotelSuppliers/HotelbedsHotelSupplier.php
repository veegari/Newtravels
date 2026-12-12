<?php

namespace App\Services\HotelSuppliers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class HotelbedsHotelSupplier implements \App\Contracts\HotelSupplier
{
    public function details(array $criteria): array
    {
        $hotelCode = filter_var($criteria['hotel_id'] ?? null, FILTER_VALIDATE_INT);
        if (! $hotelCode || $hotelCode < 1) {
            throw new InvalidArgumentException('Hotelbeds requires a numeric hotel code.');
        }

        $occupancies = $this->occupancies($criteria);
        $response = $this->request()->post('/hotel-api/1.0/hotels', [
            'stay' => [
                'checkIn' => $criteria['checkin'],
                'checkOut' => $criteria['checkout'],
            ],
            'occupancies' => $occupancies,
            'hotels' => ['hotel' => [$hotelCode]],
            'language' => strtoupper((string) ($criteria['language'] ?? 'EN')),
            'sourceMarket' => strtoupper((string) ($criteria['nationality'] ?? '')),
        ]);

        $data = $this->decode($response);
        $hotels = $data['hotels']['hotels'] ?? [];
        $hotel = collect($hotels)->first(fn (array $item): bool => (string) ($item['code'] ?? '') === (string) $hotelCode);
        if (! is_array($hotel)) {
            throw new InvalidArgumentException('Hotelbeds returned no availability for the selected hotel.');
        }

        $rooms = [];
        foreach (($hotel['rooms'] ?? []) as $room) {
            if (! is_array($room)) {
                continue;
            }

            $options = [];
            foreach (($room['rates'] ?? []) as $rate) {
                if (! is_array($rate) || empty($rate['rateKey']) || ! is_numeric($rate['net'] ?? null)) {
                    continue;
                }

                $options[] = [
                    'id' => (string) $rate['rateKey'],
                    'price' => (float) $rate['net'],
                    'currency' => (string) ($hotel['currency'] ?? $criteria['currency']),
                    'booking_data' => [
                        'provider' => 'hotelbeds',
                        'hotel_code' => $hotelCode,
                        'room_code' => (string) ($room['code'] ?? ''),
                        'rate_key' => (string) $rate['rateKey'],
                        'rate_type' => strtoupper((string) ($rate['rateType'] ?? 'RECHECK')),
                        'quoted_net' => (float) $rate['net'],
                        'currency' => (string) ($hotel['currency'] ?? $criteria['currency']),
                        'occupancies' => $occupancies,
                        'checkin' => $criteria['checkin'],
                        'checkout' => $criteria['checkout'],
                    ],
                ];
            }

            if ($options !== []) {
                $rooms[] = [
                    'id' => (string) ($room['code'] ?? ''),
                    'name' => (string) ($room['name'] ?? $room['code'] ?? 'Hotel room'),
                    'currency' => (string) ($hotel['currency'] ?? $criteria['currency']),
                    'options' => $options,
                ];
            }
        }

        return [
            'hotel' => [
                'id' => (string) $hotelCode,
                'name' => (string) ($hotel['name'] ?? ''),
                'city' => (string) ($hotel['destinationName'] ?? ''),
                'country' => '',
                'address' => '',
                'stars' => (string) ($hotel['categoryName'] ?? ''),
                'image' => 'hotel.jpg',
                'location_cords' => (string) ($hotel['latitude'] ?? '0').','.((string) ($hotel['longitude'] ?? '0')),
                'phone' => 'N/A',
                'email' => 'N/A',
                'website' => 'N/A',
            ],
            'rooms' => $rooms,
        ];
    }

    public function book(array $bookingData, string $idempotencyKey): array
    {
        try {
            return $this->submitBooking($bookingData, $idempotencyKey);
        } catch (InvalidArgumentException $exception) {
            return ['status' => 'failed', 'error' => $exception->getMessage()];
        }
    }

    private function submitBooking(array $bookingData, string $idempotencyKey): array
    {
        $rateKey = (string) ($bookingData['rate_key'] ?? '');
        if ($rateKey === '') {
            return ['status' => 'failed', 'error' => 'The Hotelbeds rate key is missing.'];
        }

        if (strtoupper((string) ($bookingData['rate_type'] ?? 'RECHECK')) === 'RECHECK') {
            $checked = $this->request()->post('/hotel-api/1.0/checkrates', [
                'rooms' => [['rateKey' => $rateKey]],
            ]);
            $checkData = $this->decode($checked);
            $freshRate = $this->firstRate($checkData);
            if (! $freshRate || empty($freshRate['rateKey']) || ! is_numeric($freshRate['net'] ?? null)) {
                return ['status' => 'failed', 'error' => 'Hotelbeds could not revalidate the selected rate.'];
            }

            $quoted = (float) ($bookingData['quoted_net'] ?? 0);
            if ($quoted <= 0 || abs($quoted - (float) $freshRate['net']) > 0.01) {
                return [
                    'status' => 'failed',
                    'error' => 'The Hotelbeds rate changed after payment. The reservation was not submitted.',
                    'raw_response' => $checkData,
                ];
            }
            $rateKey = (string) $freshRate['rateKey'];
        }

        $holder = $bookingData['holder'] ?? [];
        $guests = $bookingData['guests'] ?? [];
        $paxes = $this->paxes($guests, $bookingData['occupancies'] ?? []);
        if (empty($holder['name']) || empty($holder['surname']) || $paxes === []) {
            return ['status' => 'failed', 'error' => 'Hotelbeds requires a named booking holder and named room guests.'];
        }

        $payload = [
            'holder' => [
                'name' => (string) $holder['name'],
                'surname' => (string) $holder['surname'],
                'email' => (string) ($holder['email'] ?? ''),
                'phone' => (string) ($holder['phone'] ?? ''),
            ],
            'rooms' => [[
                'rateKey' => $rateKey,
                'paxes' => $paxes,
            ]],
            'clientReference' => substr($idempotencyKey, 0, 20),
        ];

        $response = $this->request()->post('/hotel-api/1.0/bookings', $payload);
        $data = $this->decode($response);
        $booking = $data['booking'] ?? [];
        $reference = (string) ($booking['reference'] ?? '');
        $status = strtoupper((string) ($booking['status'] ?? ''));

        if ($reference === '') {
            return [
                'status' => 'pending',
                'error' => 'Hotelbeds accepted the request without returning a booking reference yet.',
                'raw_response' => $data,
            ];
        }

        return [
            'status' => in_array($status, ['CONFIRMED', 'OK'], true) ? 'confirmed' : 'pending',
            'pnr' => $reference,
            'raw_response' => $data,
        ];
    }

    private function request(): PendingRequest
    {
        $config = config('hotel_suppliers.providers.hotelbeds', []);
        $apiKey = (string) ($config['api_key'] ?? '');
        $secret = (string) ($config['api_secret'] ?? '');
        $certificate = (string) ($config['client_certificate'] ?? '');
        $privateKey = (string) ($config['client_private_key'] ?? '');

        if ($apiKey === '' || $secret === '' || $certificate === '' || $privateKey === ''
            || ! is_file($certificate) || ! is_file($privateKey)) {
            throw new RuntimeException('Hotelbeds API credentials and mTLS certificate files are required.');
        }

        $timestamp = (string) time();
        $signature = hash('sha256', $apiKey.$secret.$timestamp);
        $baseUrl = rtrim((string) ($config['base_url'] ?? 'https://api-mtls.test.hotelbeds.com'), '/');

        $options = [
            'cert' => $certificate,
            'ssl_key' => [
                $privateKey,
                (string) ($config['client_private_key_passphrase'] ?? ''),
            ],
        ];

        return Http::baseUrl($baseUrl)
            ->withOptions($options)
            ->withHeaders([
                'Api-key' => $apiKey,
                'X-Signature' => $signature,
                'Accept' => 'application/json',
                'Accept-Encoding' => 'gzip',
                'Content-Type' => 'application/json',
            ])
            ->timeout((int) ($config['timeout'] ?? 30));
    }

    private function decode(\Illuminate\Http\Client\Response $response): array
    {
        if (! $response->successful()) {
            if ($response->status() >= 500 || $response->status() === 429) {
                throw new RuntimeException('Hotelbeds returned a temporary API error (HTTP '.$response->status().').');
            }

            throw new InvalidArgumentException('Hotelbeds rejected the request (HTTP '.$response->status().').');
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Hotelbeds returned an invalid JSON response.');
        }

        return $data;
    }

    private function firstRate(array $response): ?array
    {
        foreach (($response['hotels']['hotels'] ?? []) as $hotel) {
            foreach (($hotel['rooms'] ?? []) as $room) {
                foreach (($room['rates'] ?? []) as $rate) {
                    if (is_array($rate)) {
                        return $rate;
                    }
                }
            }
        }

        return null;
    }

    private function occupancies(array $criteria): array
    {
        $roomCount = max(1, (int) ($criteria['rooms'] ?? 1));
        if ($roomCount !== 1) {
            throw new InvalidArgumentException('Hotelbeds currently supports one room per booking until per-room rate selection is implemented.');
        }
        $adults = (int) ($criteria['adults'] ?? 1);
        $children = (int) ($criteria['childs'] ?? 0);
        $ages = array_values($criteria['child_age'] ?? []);
        if ($children !== count($ages)) {
            throw new InvalidArgumentException('Hotelbeds requires an age for every child.');
        }
        if ($adults < $roomCount) {
            throw new InvalidArgumentException('Hotelbeds requires at least one adult per room.');
        }

        $result = [];
        $adultBase = intdiv($adults, $roomCount);
        $adultRemainder = $adults % $roomCount;
        $childChunks = array_fill(0, $roomCount, []);
        foreach ($ages as $index => $age) {
            $childChunks[$index % $roomCount][] = (int) $age;
        }

        for ($room = 0; $room < $roomCount; $room++) {
            $result[] = [
                'rooms' => 1,
                'adults' => $adultBase + ($room < $adultRemainder ? 1 : 0),
                'children' => count($childChunks[$room]),
                'childrenAges' => $childChunks[$room],
            ];
        }

        return $result;
    }

    private function paxes(array $guests, array $occupancies): array
    {
        $remaining = [];
        foreach (array_values($occupancies) as $index => $occupancy) {
            $remaining[$index + 1] = [
                'AD' => (int) ($occupancy['adults'] ?? 0),
                'CH' => (int) ($occupancy['children'] ?? 0),
            ];
        }

        $paxes = [];
        foreach (array_values($guests) as $guest) {
            if (! is_array($guest)) {
                continue;
            }

            $name = trim((string) ($guest['first_name'] ?? $guest['name'] ?? ''));
            $surname = trim((string) ($guest['last_name'] ?? $guest['surname'] ?? ''));
            $age = isset($guest['age']) ? (int) $guest['age'] : null;
            $type = strtoupper((string) ($guest['type'] ?? (($age !== null && $age < 18) ? 'CH' : 'AD')));
            if ($name === '' || $surname === '' || ! in_array($type, ['AD', 'CH'], true)) {
                continue;
            }
            if ($type === 'CH' && ($age === null || $age < 0 || $age > 17)) {
                continue;
            }

            $roomId = isset($guest['room_id']) ? (int) $guest['room_id'] : 0;
            if ($roomId > 0) {
                if (! isset($remaining[$roomId]) || $remaining[$roomId][$type] < 1) {
                    continue;
                }
            } else {
                $roomId = 0;
                foreach ($remaining as $candidate => $counts) {
                    if ($counts[$type] > 0) {
                        $roomId = $candidate;
                        break;
                    }
                }
                if ($roomId === 0) {
                    continue;
                }
            }

            $remaining[$roomId][$type]--;
            $pax = [
                'roomId' => $roomId,
                'type' => $type,
                'name' => $name,
                'surname' => $surname,
            ];
            if ($type === 'CH') {
                $pax['age'] = $age;
            }
            $paxes[] = $pax;
        }

        foreach ($remaining as $counts) {
            if ($counts['AD'] !== 0 || $counts['CH'] !== 0) {
                return [];
            }
        }

        return $paxes;
    }
}
