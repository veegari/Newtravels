<?php

namespace Tests\Unit;

use App\Support\FlightServiceGroups;
use PHPUnit\Framework\TestCase;

class FlightServiceGroupsTest extends TestCase
{
    private function seat(string $id, string $segment, string $passengerType = 'ADT'): array
    {
        return ['serviceId' => $id, 'category' => 'seat', 'name' => 'Seat '.$id, 'segmentKey' => $segment, 'passengerType' => $passengerType,
            'metadata' => ['seat' => ['seatRow' => 12, 'seatColumn' => 'C', 'seatNumber' => '12C', 'available' => true]]];
    }

    private function bag(string $id, string $segment): array
    {
        return ['serviceId' => $id, 'category' => 'baggage', 'name' => 'Extra bag', 'segmentKey' => $segment];
    }

    public function test_seats_are_found_by_the_seats_own_category_even_when_the_group_is_a_mixed_bundle(): void
    {
        $groups = FlightServiceGroups::normalise([['services' => [$this->bag('b1', 'JRO-DAR'), $this->seat('s1', 'JRO-DAR')]]]);

        $this->assertSame(['SEAT', 'BAGGAGE'], array_column($groups, 'type'));
        $this->assertSame('s1', $groups[0]['services'][0]['serviceId']);
        $this->assertSame('JRO-DAR', $groups[0]['segmentKey']);
    }

    public function test_each_flight_leg_gets_its_own_group_in_the_airlines_order(): void
    {
        $groups = FlightServiceGroups::normalise([['type' => 'anything', 'services' => [
            $this->seat('out-1', 'JRO-DAR'), $this->seat('ret-1', 'DAR-JRO'), $this->seat('out-2', 'JRO-DAR'), $this->bag('bag-out', 'JRO-DAR'),
        ]]]);

        $this->assertSame(['SEAT|JRO-DAR', 'SEAT|DAR-JRO', 'BAGGAGE|JRO-DAR'], array_map(fn (array $g): string => $g['type'].'|'.$g['segmentKey'], $groups));
        $this->assertCount(2, $groups[0]['services']);
    }

    public function test_the_old_group_label_still_works_when_services_carry_no_category(): void
    {
        $groups = FlightServiceGroups::normalise([
            ['type' => 'SEAT', 'segmentKey' => 'S1', 'services' => [['serviceId' => 'a', 'name' => 'Seat 3A']]],
            ['type' => 'BAGGAGE', 'segmentKey' => 'S1', 'services' => [['serviceId' => 'b', 'name' => 'Bag']]],
        ]);

        $this->assertSame(['SEAT', 'BAGGAGE'], array_column($groups, 'type'));
        $this->assertSame('S1', $groups[0]['segmentKey']);
    }

    public function test_bag_style_categories_are_all_shown_as_baggage_and_unknown_ones_are_kept(): void
    {
        $groups = FlightServiceGroups::normalise([['services' => [
            ['serviceId' => 'x', 'category' => 'checked_bag', 'segmentKey' => 'S1'],
            ['serviceId' => 'y', 'category' => 'meal', 'segmentKey' => 'S1'],
            ['serviceId' => 'z', 'segmentKey' => 'S1'],
        ]]]);

        $this->assertSame(['BAGGAGE', 'MEAL', 'EXTRA'], array_column($groups, 'type'));
    }

    public function test_a_seat_priced_for_children_does_not_sit_on_top_of_the_adult_seat(): void
    {
        $groups = FlightServiceGroups::normalise([['services' => [$this->seat('adult', 'S1', 'ADT'), $this->seat('child', 'S1', 'CHD')]]]);

        $this->assertSame(['adult'], array_column($groups[0]['services'], 'serviceId'));
    }

    public function test_nothing_offered_means_no_groups(): void
    {
        $this->assertSame([], FlightServiceGroups::normalise([]));
        $this->assertSame([], FlightServiceGroups::normalise([['type' => 'SEAT', 'services' => []]]));
    }
}
