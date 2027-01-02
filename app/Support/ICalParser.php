<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateInterval;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

/**
 * Reads the booked or blocked nights out of an iCal (.ics) calendar.
 *
 * Every event is one stay: the nights it covers run from the date it starts up to, but not
 * including, the date it ends (the same way check-in and check-out work). Dates are read in
 * Tanzania time. Events that are cancelled or marked "free" are ignored, and so are events that
 * are already over. Repeating events (RRULE) are not expanded: each counts once, on its first
 * date, and the result carries a notice saying so.
 */
class ICalParser
{
    public const TIMEZONE = 'Africa/Dar_es_Salaam';

    /** Nights further away than this are not kept. */
    private const HORIZON_DAYS = 1100;

    private const MAX_EVENTS = 5000;

    /**
     * @return array{ranges: list<array{0: string, 1: string}>, events: int, notice: ?string}
     *                                                                                        ranges are [first night, day after the last night] as Y-m-d, sorted by start
     */
    public static function nights(string $ics, ?CarbonImmutable $today = null): array
    {
        $zone = new DateTimeZone(self::TIMEZONE);
        $today = ($today ?? CarbonImmutable::now($zone))->setTimezone($zone)->startOfDay();
        $horizon = $today->addDays(self::HORIZON_DAYS);

        $text = str_replace(["\r\n", "\r"], "\n", $ics);
        // A long line may be folded onto the next line, which then starts with a space or a tab.
        $text = preg_replace("/\n[ \t]/", '', $text) ?? $text;
        if (! str_contains(strtoupper($text), 'BEGIN:VCALENDAR')) {
            throw new InvalidArgumentException('That address did not return an iCal calendar.');
        }

        $ranges = [];
        $events = 0;
        $repeating = 0;
        $tooMany = false;
        $event = null;

        foreach (explode("\n", $text) as $line) {
            $line = rtrim($line);
            if ($line === '') {
                continue;
            }
            $marker = strtoupper($line);
            if ($marker === 'BEGIN:VEVENT') {
                $event = [];

                continue;
            }
            if ($marker === 'END:VEVENT') {
                if ($event !== null) {
                    if (isset($event['RRULE'])) {
                        $repeating++;
                    }
                    $range = self::range($event, $zone);
                    if ($range !== null && $range[1]->gt($today) && $range[0]->lt($horizon)) {
                        if ($events >= self::MAX_EVENTS) {
                            $tooMany = true;
                        } else {
                            $end = $range[1]->gt($horizon) ? $horizon : $range[1];
                            $ranges[] = [$range[0]->toDateString(), $end->toDateString()];
                            $events++;
                        }
                    }
                }
                $event = null;

                continue;
            }
            if ($event === null || ! preg_match('/^([A-Za-z0-9-]+)((?:;[^:]*)?):(.*)$/', $line, $match)) {
                continue;
            }
            $name = strtoupper($match[1]);
            if (! isset($event[$name])) {
                $event[$name] = ['params' => self::params($match[2]), 'value' => trim($match[3])];
            }
        }

        usort($ranges, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $notices = [];
        if ($repeating > 0) {
            $notices[] = $repeating.' repeating '.($repeating === 1 ? 'event counts' : 'events count').' only once, on '.($repeating === 1 ? 'its' : 'their').' first date.';
        }
        if ($tooMany) {
            $notices[] = 'The calendar has more than '.self::MAX_EVENTS.' upcoming events; the rest were left out.';
        }

        return ['ranges' => $ranges, 'events' => $events, 'notice' => $notices === [] ? null : implode(' ', $notices)];
    }

    /** First night and the day after the last night of one event, or null when it does not block anything. */
    private static function range(array $event, DateTimeZone $zone): ?array
    {
        if (strtoupper($event['STATUS']['value'] ?? '') === 'CANCELLED' || strtoupper($event['TRANSP']['value'] ?? '') === 'TRANSPARENT') {
            return null;
        }
        $start = isset($event['DTSTART']) ? self::moment($event['DTSTART'], $zone) : null;
        if ($start === null) {
            return null;
        }

        $end = null;
        if (isset($event['DTEND'])) {
            $end = self::moment($event['DTEND'], $zone);
        } elseif (isset($event['DURATION']['value']) && preg_match('/^P/i', $event['DURATION']['value'])) {
            try {
                $end = ['date' => $start['at']->add(new DateInterval(strtoupper($event['DURATION']['value'])))->startOfDay()];
            } catch (Throwable) {
                $end = null;
            }
        }

        $first = $start['date'];
        $after = $end['date'] ?? $first->addDay();
        // An event that ends the day it starts still blocks that night.
        if ($after->lte($first)) {
            $after = $first->addDay();
        }

        return [$first, $after];
    }

    /** @return array{date: CarbonImmutable, at: CarbonImmutable}|null */
    private static function moment(array $property, DateTimeZone $zone): ?array
    {
        $value = $property['value'];
        try {
            if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $day = CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, $zone);

                return ['date' => $day, 'at' => $day];
            }
            if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/i', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $from = strtoupper($m[7]) === 'Z' ? new DateTimeZone('UTC') : self::zone($property['params']['TZID'] ?? null, $zone);
                $at = CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6], $from)->setTimezone($zone);

                return ['date' => $at->startOfDay(), 'at' => $at];
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    private static function zone(?string $name, DateTimeZone $fallback): DateTimeZone
    {
        if ($name === null || $name === '') {
            return $fallback;
        }
        try {
            return new DateTimeZone($name);
        } catch (Throwable) {
            // Names such as "E. Africa Standard Time" are not real zone names; the calendar is read in Tanzania time.
            return $fallback;
        }
    }

    /** @return array<string, string> */
    private static function params(string $raw): array
    {
        $params = [];
        foreach (array_filter(explode(';', $raw)) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $params[strtoupper(trim($key))] = trim($value, " \t\"");
        }

        return $params;
    }
}
