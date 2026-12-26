<?php

namespace Tests\Unit;

use App\Support\FlightSeatMap;
use PHPUnit\Framework\TestCase;

class FlightSeatMapTest extends TestCase
{
    private function seat(int $row, string $column, ?float $price = 0.0, array $meta = [], ?string $id = null): array
    {
        return [
            'serviceId' => $id ?? "seat-{$row}{$column}",
            'name' => "Seat {$row}{$column}",
            'pricing' => ['display' => ['amount' => $price, 'currency' => 'USD']],
            'metadata' => ['seat' => array_merge(['seatRow' => $row, 'seatColumn' => $column, 'seatNumber' => "{$row}{$column}", 'available' => true], $meta)],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function cabin(string $letters, int $fromRow, int $toRow, float $price = 12.0): array
    {
        $services = [];
        for ($row = $fromRow; $row <= $toRow; $row++) {
            foreach (str_split($letters) as $letter) {
                $services[] = $this->seat($row, $letter, $price);
            }
        }

        return $services;
    }

    public function test_it_returns_nothing_when_the_airline_listed_no_seats(): void
    {
        $this->assertNull(FlightSeatMap::build([], 'USD'));
        $this->assertNull(FlightSeatMap::build([['serviceId' => 'bag-1', 'name' => 'Extra bag 23kg']], 'USD'));
    }

    public function test_a_six_abreast_cabin_has_one_aisle_in_the_middle(): void
    {
        $map = FlightSeatMap::build($this->cabin('ABCDEF', 10, 12), 'USD');

        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F'], $map['columns']);
        $this->assertSame([3, 3], $map['blocks']);
        $this->assertSame([10, 11, 12], array_keys($map['rows']));
        $this->assertSame(18, $map['count']);
        $this->assertSame(18, $map['available']);
    }

    public function test_it_knows_window_aisle_and_middle_seats(): void
    {
        $row = FlightSeatMap::build($this->cabin('ABCDEF', 10, 10), 'USD')['rows'][10]['seats'];

        $kinds = array_map(fn (array $seat): string => $seat['kind'], $row);
        $this->assertSame(['A' => 'window', 'B' => 'middle', 'C' => 'aisle', 'D' => 'aisle', 'E' => 'middle', 'F' => 'window'], $kinds);
    }

    public function test_the_aisle_layouts_for_common_aircraft_widths(): void
    {
        $this->assertSame([2, 2], FlightSeatMap::build($this->cabin('ABCD', 1, 2), 'USD')['blocks']);
        $this->assertSame([2, 4, 2], FlightSeatMap::build($this->cabin('ABCDEFGH', 1, 2), 'USD')['blocks']);
        $this->assertSame([3, 3, 3], FlightSeatMap::build($this->cabin('ABCDEFGHJ', 1, 2), 'USD')['blocks']);
        // An unusual width still gets one aisle, in the middle, rather than breaking the layout.
        $this->assertSame([5, 6], FlightSeatMap::build($this->cabin('ABCDEFGHJKL', 1, 2), 'USD')['blocks']);
    }

    public function test_a_seat_the_airline_does_not_list_is_an_empty_cell_and_one_marked_unavailable_is_taken(): void
    {
        $services = $this->cabin('ABCDEF', 10, 11);
        unset($services[1]); // 10B is not offered at all
        $services[2] = $this->seat(10, 'C', 12.0, ['available' => false]);

        $map = FlightSeatMap::build(array_values($services), 'USD');
        $seats = $map['rows'][10]['seats'];

        $this->assertNull($seats['B']);
        $this->assertFalse($seats['C']['available']);
        $this->assertTrue($seats['A']['available']);
        $this->assertTrue($map['rows'][11]['seats']['B']['available']);
        $this->assertSame(11, $map['count']);
        $this->assertSame(10, $map['available']);
    }

    /** @return array<int, array<string, mixed>> */
    private function positioned(array $positions, int $row = 5): array
    {
        $services = [];
        foreach ($positions as $letter => $position) {
            $services[] = $this->seat($row, (string) $letter, 10.0, ['position' => $position]);
        }

        return $services;
    }

    public function test_the_aisle_is_read_from_the_airlines_seat_positions(): void
    {
        $threeFourThree = ['A' => 'window', 'B' => 'middle', 'C' => 'aisle', 'D' => 'aisle', 'E' => 'middle', 'F' => 'middle', 'G' => 'aisle', 'H' => 'aisle', 'J' => 'middle', 'K' => 'window'];
        $map = FlightSeatMap::build(array_merge($this->positioned($threeFourThree, 5), $this->positioned($threeFourThree, 6)), 'USD');
        $this->assertSame([3, 4, 3], $map['blocks']);

        $twoTwo = ['A' => 'window', 'B' => 'aisle', 'C' => 'aisle', 'D' => 'window'];
        $this->assertSame([2, 2], FlightSeatMap::build($this->positioned($twoTwo), 'USD')['blocks']);
    }

    public function test_the_seat_position_decides_window_aisle_or_middle(): void
    {
        $map = FlightSeatMap::build($this->positioned(['A' => 'window', 'B' => 'middle', 'C' => 'aisle', 'D' => 'aisle', 'E' => 'middle', 'F' => 'window']), 'USD');

        $this->assertSame(['window', 'middle', 'aisle', 'aisle', 'middle', 'window'], array_values(array_map(fn (array $seat): string => $seat['kind'], $map['rows'][5]['seats'])));
    }

    public function test_unusable_positions_fall_back_to_the_usual_layout(): void
    {
        $map = FlightSeatMap::build($this->positioned(['A' => 'window', 'B' => 'seat', 'C' => 'seat', 'D' => 'seat', 'E' => 'seat', 'F' => 'window']), 'USD');

        $this->assertSame([3, 3], $map['blocks']);
    }

    public function test_exit_rows_and_extra_legroom_are_flagged_from_the_seat_type(): void
    {
        $services = array_merge(
            $this->cabin('ABCDEF', 10, 10),
            [$this->seat(11, 'A', 20.0, ['seatType' => 'exit_row']), $this->seat(11, 'B', 20.0, ['seatType' => 'extra_legroom'])],
        );

        $map = FlightSeatMap::build($services, 'USD');

        $this->assertFalse($map['rows'][10]['exit']);
        $this->assertTrue($map['rows'][11]['exit']);
        $this->assertTrue($map['rows'][11]['seats']['A']['exit']);
        $this->assertTrue($map['rows'][11]['seats']['B']['legroom']);
        $this->assertFalse($map['rows'][11]['seats']['B']['exit']);
    }

    public function test_free_seats_have_no_price_and_are_reported_as_free(): void
    {
        $map = FlightSeatMap::build($this->cabin('ABCDEF', 10, 10, 0.0), 'USD');

        $this->assertTrue($map['hasFree']);
        $this->assertNull($map['rows'][10]['seats']['A']['price']);
        $this->assertSame(0, $map['rows'][10]['seats']['A']['tier']);
        $this->assertSame([], $map['tiers']);
    }

    public function test_paid_seats_are_grouped_into_at_most_three_price_tiers(): void
    {
        $services = [];
        foreach ([8, 10, 12, 15, 20, 25, 40] as $index => $price) {
            $services[] = $this->seat($index + 1, 'A', (float) $price);
        }

        $map = FlightSeatMap::build($services, 'USD');

        $this->assertFalse($map['hasFree']);
        $this->assertLessThanOrEqual(3, count($map['tiers']));
        $this->assertSame(8.0, $map['tiers'][0]['from']);
        $this->assertSame(40.0, end($map['tiers'])['to']);
        // A dearer seat never sits in a cheaper tier than a cheaper seat.
        $tierOf = fn (int $row): int => $map['rows'][$row]['seats']['A']['tier'];
        $this->assertSame(1, $tierOf(1));
        $this->assertSame(3, $tierOf(7));
        $this->assertGreaterThanOrEqual($tierOf(2), $tierOf(5));
    }

    public function test_the_seat_can_be_read_from_its_name_when_the_airline_sends_no_metadata(): void
    {
        $map = FlightSeatMap::build([
            ['serviceId' => 's1', 'name' => 'Seat 14C', 'pricing' => ['display' => ['amount' => 9, 'currency' => 'EUR']]],
            ['serviceId' => 's2', 'name' => 'Seat 14D', 'pricing' => ['display' => ['amount' => 9, 'currency' => 'EUR']]],
        ], 'USD');

        $this->assertSame('14C', $map['rows'][14]['seats']['C']['label']);
        $this->assertSame('EUR', $map['rows'][14]['seats']['C']['currency']);
        $this->assertSame(9.0, $map['rows'][14]['seats']['D']['price']);
    }

    public function test_the_default_currency_is_used_when_a_seat_has_none(): void
    {
        $service = $this->seat(3, 'A', 5.0);
        unset($service['pricing']['display']['currency']);

        $this->assertSame('TZS', FlightSeatMap::build([$service], 'TZS')['rows'][3]['seats']['A']['currency']);
    }

    public function test_a_seat_without_a_service_id_cannot_be_chosen(): void
    {
        $service = $this->seat(3, 'A', 5.0);
        $service['serviceId'] = '';

        $this->assertFalse(FlightSeatMap::build([$service], 'USD')['rows'][3]['seats']['A']['available']);
    }
}
