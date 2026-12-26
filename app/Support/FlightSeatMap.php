<?php

namespace App\Support;

/**
 * Turns the airline's list of seat services for one flight into a drawable cabin: columns with aisle gaps,
 * rows, window/aisle/middle seats, exit rows and a price tier for each seat.
 *
 * It only reads what the airline sent (`serviceId`, `name`, `pricing.display`, `metadata.seat.*`) and never
 * invents seats or prices. Seats the airline does not list, or lists as unavailable, are drawn as taken.
 */
final class FlightSeatMap
{
    /** Seats per block between aisles, by the number of seat letters across the cabin. */
    private const BLOCKS = [
        1 => [1], 2 => [2], 3 => [3], 4 => [2, 2], 5 => [2, 3], 6 => [3, 3],
        7 => [2, 3, 2], 8 => [2, 4, 2], 9 => [3, 3, 3], 10 => [3, 4, 3],
    ];

    /**
     * @param  array<int, array<string, mixed>>  $services  The `services` of one SEAT group.
     * @return array{columns: list<string>, blocks: list<int>, rows: array<int, array{number: int, exit: bool, seats: array<string, ?array<string, mixed>>}>, tiers: list<array{tier: int, from: float, to: float}>, hasFree: bool, count: int, available: int}|null
     */
    public static function build(array $services, string $defaultCurrency): ?array
    {
        $seats = [];
        foreach ($services as $service) {
            $seat = self::seat($service, $defaultCurrency);
            if ($seat !== null) {
                $seats[] = $seat;
            }
        }
        if ($seats === []) {
            return null;
        }

        $columns = collect($seats)->pluck('column')->unique()->sort()->values()->all();
        // Where the airline says which seats are on the aisle, trust that; otherwise fall back to the usual layout.
        $blocks = self::blocksFromPositions($seats, $columns) ?? self::BLOCKS[count($columns)] ?? self::halves(count($columns));
        $aisleAfter = [];
        $running = 0;
        foreach ($blocks as $block) {
            $running += $block;
            $aisleAfter[] = $running - 1;
        }

        $byCell = [];
        foreach ($seats as $seat) {
            $byCell[$seat['row']][$seat['column']] = $seat;
        }
        ksort($byCell);

        $tiers = self::tiers($seats);
        $rows = [];
        foreach ($byCell as $number => $cells) {
            $row = ['number' => (int) $number, 'exit' => false, 'seats' => []];
            foreach ($columns as $index => $column) {
                $seat = $cells[$column] ?? null;
                if ($seat !== null) {
                    $seat['kind'] = $seat['position'] ?? self::kind($index, count($columns), $aisleAfter);
                    $seat['tier'] = $seat['price'] === null ? 0 : $tiers['byPrice'][(string) $seat['price']];
                    $row['exit'] = $row['exit'] || $seat['exit'];
                }
                $row['seats'][$column] = $seat;
            }
            $rows[(int) $number] = $row;
        }

        return [
            'columns' => $columns,
            'blocks' => $blocks,
            'rows' => $rows,
            'tiers' => $tiers['legend'],
            'hasFree' => collect($seats)->contains(fn (array $seat): bool => $seat['price'] === null && $seat['available']),
            'count' => count($seats),
            'available' => collect($seats)->where('available', true)->count(),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function seat(array $service, string $defaultCurrency): ?array
    {
        $meta = (array) data_get($service, 'metadata.seat', []);
        $name = (string) data_get($service, 'name', '');
        $row = data_get($meta, 'seatRow');
        $column = data_get($meta, 'seatColumn');
        $number = (string) data_get($meta, 'seatNumber', '');

        // Some airlines only send the seat in its name, such as "Seat 12A".
        if ((! $row || ! $column) && preg_match('/(\d+)\s*([A-Z])\b/i', $number !== '' ? $number : $name, $match)) {
            $row = $row ?: $match[1];
            $column = $column ?: strtoupper($match[2]);
        }
        if (! is_numeric($row) || ! $column) {
            return null;
        }

        $price = data_get($service, 'pricing.display.amount');
        $type = strtolower((string) data_get($meta, 'seatType', ''));

        return [
            'id' => (string) data_get($service, 'serviceId', ''),
            'row' => (int) $row,
            'column' => strtoupper((string) $column),
            'label' => (int) $row.strtoupper((string) $column),
            'price' => is_numeric($price) && (float) $price > 0 ? round((float) $price, 2) : null,
            'currency' => strtoupper((string) data_get($service, 'pricing.display.currency', $defaultCurrency)),
            'available' => data_get($meta, 'available', true) !== false && (string) data_get($service, 'serviceId', '') !== '',
            'exit' => str_contains($type, 'exit'),
            'legroom' => str_contains($type, 'legroom') || str_contains($type, 'bulkhead'),
            'position' => in_array($position = strtolower((string) data_get($meta, 'position', '')), ['window', 'middle', 'aisle'], true) ? $position : null,
            'kind' => 'middle',
            'tier' => 0,
        ];
    }

    /**
     * Aisle blocks read from each seat's `position` (window, middle or aisle): the most common position in a seat
     * letter decides that letter, and two aisle letters side by side have the aisle between them.
     * Returns null when the airline sent no positions or they do not show an aisle.
     *
     * @param  list<array<string, mixed>>  $seats
     * @param  list<string>  $columns
     * @return list<int>|null
     */
    private static function blocksFromPositions(array $seats, array $columns): ?array
    {
        $types = [];
        foreach ($columns as $column) {
            $positions = collect($seats)->where('column', $column)->pluck('position')->filter()->countBy();
            if ($positions->isEmpty()) {
                return null;
            }
            $types[] = $positions->sortDesc()->keys()->first();
        }

        $blocks = [];
        $size = 0;
        foreach ($types as $index => $type) {
            $size++;
            if ($type === 'aisle' && ($types[$index + 1] ?? null) === 'aisle') {
                $blocks[] = $size;
                $size = 0;
            }
        }
        if ($blocks === []) {
            return null;
        }
        $blocks[] = $size;

        return array_values(array_filter($blocks));
    }

    /** window, aisle or middle, from where the seat sits between the aisles. */
    private static function kind(int $index, int $columns, array $aisleAfter): string
    {
        if ($index === 0 || $index === $columns - 1) {
            return 'window';
        }
        if (in_array($index, $aisleAfter, true) || in_array($index - 1, $aisleAfter, true)) {
            return 'aisle';
        }

        return 'middle';
    }

    /**
     * Up to three price tiers (cheaper to dearer) from the prices on offer, plus a legend with what each tier costs.
     *
     * @return array{byPrice: array<string, int>, legend: list<array{tier: int, from: float, to: float}>}
     */
    private static function tiers(array $seats): array
    {
        $prices = collect($seats)->pluck('price')->filter()->unique()->sort()->values();
        $perTier = max(1, (int) ceil($prices->count() / 3));
        $byPrice = [];
        $legend = [];
        foreach ($prices as $rank => $price) {
            $tier = min(3, 1 + intdiv($rank, $perTier));
            $byPrice[(string) $price] = $tier;
            $legend[$tier] = ['tier' => $tier, 'from' => min($legend[$tier]['from'] ?? $price, $price), 'to' => max($legend[$tier]['to'] ?? $price, $price)];
        }
        ksort($legend);

        return ['byPrice' => $byPrice, 'legend' => array_values($legend)];
    }

    /** Aisle blocks for a cabin width we have no standard layout for: two halves. */
    private static function halves(int $columns): array
    {
        $left = intdiv($columns, 2);

        return [$left, $columns - $left];
    }
}
