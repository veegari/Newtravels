<?php

namespace Tests\Unit;

use App\Support\ICalParser;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ICalParserTest extends TestCase
{
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::create(2027, 1, 2, 12, 0, 0, ICalParser::TIMEZONE);
    }

    private function calendar(string ...$events): string
    {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Test//EN\r\n".implode("\r\n", $events)."\r\nEND:VCALENDAR\r\n";
    }

    private function event(string ...$lines): string
    {
        return "BEGIN:VEVENT\r\n".implode("\r\n", $lines)."\r\nEND:VEVENT";
    }

    public function test_all_day_events_block_the_nights_up_to_the_day_the_guest_leaves(): void
    {
        $ics = $this->calendar($this->event('DTSTART;VALUE=DATE:20270110', 'DTEND;VALUE=DATE:20270113', 'SUMMARY:Reserved'));

        $result = ICalParser::nights($ics, $this->today());

        $this->assertSame([['2027-01-10', '2027-01-13']], $result['ranges']);
        $this->assertSame(1, $result['events']);
        $this->assertNull($result['notice']);
    }

    public function test_utc_times_are_read_in_tanzania_time(): void
    {
        // 22:00 UTC on the 10th is 01:00 on the 11th in Tanzania (UTC+3).
        $ics = $this->calendar($this->event('DTSTART:20270110T220000Z', 'DTEND:20270113T090000Z'));

        $this->assertSame([['2027-01-11', '2027-01-13']], ICalParser::nights($ics, $this->today())['ranges']);
    }

    public function test_times_with_a_zone_name_and_floating_times_are_understood(): void
    {
        $ics = $this->calendar(
            $this->event('DTSTART;TZID=Europe/London:20270120T230000', 'DTEND;TZID=Europe/London:20270122T100000'),
            $this->event('DTSTART:20270201T140000', 'DTEND:20270203T100000'),
        );

        $this->assertSame([['2027-01-21', '2027-01-22'], ['2027-02-01', '2027-02-03']], ICalParser::nights($ics, $this->today())['ranges']);
    }

    public function test_a_duration_can_replace_the_end_date(): void
    {
        $ics = $this->calendar($this->event('DTSTART;VALUE=DATE:20270115', 'DURATION:P3D'));

        $this->assertSame([['2027-01-15', '2027-01-18']], ICalParser::nights($ics, $this->today())['ranges']);
    }

    public function test_an_event_that_starts_and_ends_the_same_day_still_blocks_that_night(): void
    {
        $ics = $this->calendar(
            $this->event('DTSTART:20270115T100000Z', 'DTEND:20270115T110000Z'),
            $this->event('DTSTART;VALUE=DATE:20270120'),
        );

        $this->assertSame([['2027-01-15', '2027-01-16'], ['2027-01-20', '2027-01-21']], ICalParser::nights($ics, $this->today())['ranges']);
    }

    public function test_cancelled_free_and_past_events_are_ignored(): void
    {
        $ics = $this->calendar(
            $this->event('DTSTART;VALUE=DATE:20270110', 'DTEND;VALUE=DATE:20270112', 'STATUS:CANCELLED'),
            $this->event('DTSTART;VALUE=DATE:20270112', 'DTEND;VALUE=DATE:20270114', 'TRANSP:TRANSPARENT'),
            $this->event('DTSTART;VALUE=DATE:20261220', 'DTEND;VALUE=DATE:20261225'),
            $this->event('DTSTART;VALUE=DATE:20270116', 'DTEND;VALUE=DATE:20270118', 'STATUS:CONFIRMED'),
        );

        $result = ICalParser::nights($ics, $this->today());

        $this->assertSame([['2027-01-16', '2027-01-18']], $result['ranges']);
        $this->assertSame(1, $result['events']);
    }

    public function test_a_stay_in_progress_is_kept_and_sorted_with_the_rest(): void
    {
        $ics = $this->calendar(
            $this->event('DTSTART;VALUE=DATE:20270301', 'DTEND;VALUE=DATE:20270305'),
            $this->event('DTSTART;VALUE=DATE:20261231', 'DTEND;VALUE=DATE:20270104'),
        );

        $this->assertSame([['2026-12-31', '2027-01-04'], ['2027-03-01', '2027-03-05']], ICalParser::nights($ics, $this->today())['ranges']);
    }

    public function test_folded_lines_are_joined(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nSUMMARY:A very long\r\n  summary\r\nDTSTART;VALUE=\r\n DATE:20270110\r\nDTEND;VALUE=DATE:20270112\r\nEND:VEVENT\r\nEND:VCALENDAR";

        $this->assertSame([['2027-01-10', '2027-01-12']], ICalParser::nights($ics, $this->today())['ranges']);
    }

    public function test_repeating_events_count_once_and_say_so(): void
    {
        $ics = $this->calendar($this->event('DTSTART;VALUE=DATE:20270110', 'DTEND;VALUE=DATE:20270111', 'RRULE:FREQ=WEEKLY;COUNT=10'));

        $result = ICalParser::nights($ics, $this->today());

        $this->assertSame([['2027-01-10', '2027-01-11']], $result['ranges']);
        $this->assertStringContainsString('repeating', (string) $result['notice']);
    }

    public function test_events_without_a_usable_start_are_skipped(): void
    {
        $ics = $this->calendar(
            $this->event('SUMMARY:No dates'),
            $this->event('DTSTART:not-a-date', 'DTEND:also-not'),
            $this->event('DTSTART;VALUE=DATE:20270230'),
        );

        $this->assertSame([], ICalParser::nights($ics, $this->today())['ranges']);
    }

    public function test_an_empty_calendar_is_valid(): void
    {
        $result = ICalParser::nights($this->calendar(), $this->today());

        $this->assertSame(['ranges' => [], 'events' => 0, 'notice' => null], $result);
    }

    public function test_something_that_is_not_a_calendar_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ICalParser::nights('<html><body>Please sign in</body></html>', $this->today());
    }
}
