<?php

namespace Tests\Unit;

use App\Support\RoomOccupancy;
use PHPUnit\Framework\TestCase;

class RoomOccupancyTest extends TestCase
{
    public function test_it_reads_adults_and_children_with_their_ages(): void
    {
        $this->assertSame(['adults' => 2, 'children' => 1, 'ages' => '5–11 yrs'], RoomOccupancy::parse('Triple (2 adults + 1 child 5-11 yrs)'));
        $this->assertSame(['adults' => 1, 'children' => 2, 'ages' => '5–11 yrs'], RoomOccupancy::parse('Triple (1 adult + 2 children 5-11 yrs)'));
        $this->assertSame(['adults' => 3, 'children' => 0, 'ages' => ''], RoomOccupancy::parse('Triple (3 adults)'));
    }

    public function test_children_without_an_age_range_are_counted_and_flagged(): void
    {
        $this->assertSame(['adults' => 2, 'children' => 2, 'ages' => 'age to be confirmed'], RoomOccupancy::parse('Double (2 adults + 2 children)'));
    }

    public function test_a_plain_room_type_means_its_usual_number_of_adults(): void
    {
        foreach (['Single' => 1, 'Double' => 2, 'Twin' => 2, 'Triple' => 3, 'Quad' => 4, 'Quadruple' => 4, 'double' => 2] as $label => $adults) {
            $this->assertSame(['adults' => $adults, 'children' => 0, 'ages' => ''], RoomOccupancy::parse($label), $label);
        }
    }

    public function test_a_label_it_cannot_read_gives_no_guests_instead_of_an_error(): void
    {
        $empty = ['adults' => 0, 'children' => 0, 'ages' => ''];
        $this->assertSame($empty, RoomOccupancy::parse('Family room'));
        $this->assertSame($empty, RoomOccupancy::parse(''));
        $this->assertSame($empty, RoomOccupancy::parse(null));
    }
}
