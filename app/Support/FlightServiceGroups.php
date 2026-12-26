<?php

namespace App\Support;

/**
 * Sorts the airline's attachable services into one group per kind of service and flight leg
 * (seats for the outbound leg, seats for the return leg, extra bags, and so on).
 *
 * The airline documents each service with its own `category` ("seat") and `segmentKey`, and does not promise
 * that a group holds only one kind. Reading the kind from the service itself, not from the group label,
 * means the seat map is drawn whenever seats are offered, however the airline happened to bundle them.
 */
final class FlightServiceGroups
{
    /** Seats first, then bags, then everything else; the airline's own order is kept inside each kind. */
    private const ORDER = ['SEAT' => 0, 'BAGGAGE' => 1];

    /**
     * @param  array<int|string, mixed>  $groups  `servicesAttachable.groups` from the prebook response.
     * @return list<array{type: string, segmentKey: mixed, services: list<array<string, mixed>>}>
     */
    public static function normalise(array $groups): array
    {
        $out = [];
        foreach ($groups as $group) {
            $groupKind = strtoupper((string) data_get($group, 'type', data_get($group, 'category', '')));
            foreach ((array) data_get($group, 'services', []) as $service) {
                if (! is_array($service)) {
                    continue;
                }
                $kind = self::kind($service, $groupKind);
                $segment = data_get($service, 'segmentKey', data_get($group, 'segmentKey'));
                $out[$kind.'|'.(string) $segment] ??= ['type' => $kind, 'segmentKey' => $segment, 'services' => []];
                $out[$kind.'|'.(string) $segment]['services'][] = $service;
            }
        }

        $out = array_map(fn (array $group): array => self::adultsOnly($group), array_values($out));
        usort($out, fn (array $a, array $b): int => (self::ORDER[$a['type']] ?? 2) <=> (self::ORDER[$b['type']] ?? 2));

        return $out;
    }

    private static function kind(array $service, string $groupKind): string
    {
        $category = strtoupper((string) data_get($service, 'category', ''));
        if ($category === 'SEAT' || is_array(data_get($service, 'metadata.seat'))) {
            return 'SEAT';
        }
        $kind = $category !== '' ? $category : ($groupKind !== '' ? $groupKind : 'EXTRA');

        return str_contains($kind, 'BAG') ? 'BAGGAGE' : $kind;
    }

    /** Every traveller here is booked as an adult, so a seat priced for another passenger type would only sit on top of the adult one. */
    private static function adultsOnly(array $group): array
    {
        $types = collect($group['services'])->map(fn (array $service): string => strtoupper((string) data_get($service, 'passengerType', '')))->filter()->unique();
        if ($group['type'] !== 'SEAT' || $types->count() < 2) {
            return $group;
        }
        $adult = $types->first(fn (string $type): bool => in_array($type, ['ADT', 'ADULT'], true));
        if ($adult !== null) {
            $group['services'] = array_values(array_filter($group['services'], fn (array $service): bool => in_array(strtoupper((string) data_get($service, 'passengerType', $adult)), ['ADT', 'ADULT'], true)));
        }

        return $group;
    }
}
