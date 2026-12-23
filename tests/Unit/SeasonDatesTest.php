<?php

namespace Tests\Unit;

use App\Support\SeasonDates;
use PHPUnit\Framework\TestCase;

class SeasonDatesTest extends TestCase
{
    public function test_typed_dates_become_the_ranges_the_hotel_page_reads(): void
    {
        $this->assertSame(
            '01-01/02-28,07-01/08-31,12-14/12-31',
            SeasonDates::parse('1 Jan - 28 Feb, 1 Jul - 31 Aug and 14 - 31 Dec')['ranges'],
        );
        $this->assertSame('03-01/04-10', SeasonDates::parse('1 March - 10 April')['ranges']);
        $this->assertSame('09-01/11-30', SeasonDates::parse('1 sept - 30 nov')['ranges']);
        $this->assertNull(SeasonDates::parse('1 Jan - 28 Feb')['error']);
    }

    public function test_nothing_typed_means_the_season_applies_all_year(): void
    {
        $this->assertSame(['ranges' => null, 'error' => null], SeasonDates::parse(''));
        $this->assertSame(['ranges' => null, 'error' => null], SeasonDates::parse('   '));
    }

    public function test_a_range_over_new_year_is_stored_as_two_ranges(): void
    {
        $this->assertSame('12-14/12-31,01-01/01-10', SeasonDates::parse('14 Dec - 10 Jan')['ranges']);
    }

    public function test_dates_that_cannot_be_read_are_reported_in_plain_words(): void
    {
        $this->assertStringContainsString('is not a date range', SeasonDates::parse('summer')['error']);
        $this->assertStringContainsString('month that is not recognised', SeasonDates::parse('1 Foo - 3 Mar')['error']);
        $this->assertStringContainsString('day that does not exist', SeasonDates::parse('30 Feb - 3 Mar')['error']);
        $this->assertNull(SeasonDates::parse('30 Feb - 3 Mar')['ranges']);
    }

    public function test_stored_ranges_are_written_back_the_way_staff_type_them(): void
    {
        $this->assertSame('1 Jan - 29 Feb, 1 Jul - 31 Aug, 14 Dec - 31 Dec', SeasonDates::format('01-01/02-29,07-01/08-31,12-14/12-31'));
        $this->assertSame('', SeasonDates::format(null));
        $this->assertSame('', SeasonDates::format(''));
        $this->assertSame('1 Jan - 10 Apr, 1 Jun - 31 Dec', SeasonDates::format(SeasonDates::parse('1 Jan - 10 Apr, 1 Jun - 31 Dec')['ranges']));
    }
}
