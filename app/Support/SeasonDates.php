<?php

namespace App\Support;

/**
 * Season dates as staff type them ("1 Jan - 28 Feb, 1 Jul - 31 Aug, 14 - 31 Dec") and as the hotel page
 * reads them ("01-01/02-28,07-01/08-31,12-14/12-31": month-day to month-day, separated by commas).
 *
 * The page compares a day with these ranges, so a range that runs over New Year (14 Dec - 10 Jan) is
 * stored as two ranges, and a day that no season covers is a day the hotel is closed.
 */
final class SeasonDates
{
    private const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    private const MONTH_NAMES = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

    /** The most days each month can have (29 for February, so a leap day is never left out). */
    private const DAYS = [31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

    /**
     * Turns typed dates into the stored form.
     *
     * @return array{ranges: ?string, error: ?string} ranges is null when nothing was typed (the season then
     *                                                 applies all year); error says what could not be read.
     */
    public static function parse(?string $text): array
    {
        $text = trim((string) $text);
        if ($text === '') {
            return ['ranges' => null, 'error' => null];
        }

        $ranges = [];
        foreach (preg_split('/\s*(?:,|;|\band\b|&)\s*/i', $text) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            // "1 Jan - 28 Feb", or "14 - 31 Dec" when both ends fall in the same month.
            if (! preg_match('/^(\d{1,2})\s*([A-Za-z]+)?\s*(?:-|–|—|to)\s*(\d{1,2})\s*([A-Za-z]+)$/u', $part, $m)) {
                return ['ranges' => null, 'error' => '"'.$part.'" is not a date range. Write it like 1 Jan - 28 Feb.'];
            }
            $endMonth = self::month($m[4]);
            $startMonth = $m[2] !== '' ? self::month($m[2]) : $endMonth;
            if ($startMonth === null || $endMonth === null) {
                return ['ranges' => null, 'error' => '"'.$part.'" has a month that is not recognised. Use names such as Jan, Feb or March.'];
            }
            $startDay = (int) $m[1];
            $endDay = (int) $m[3];
            foreach ([[$startDay, $startMonth], [$endDay, $endMonth]] as [$day, $month]) {
                if ($day < 1 || $day > self::DAYS[$month - 1]) {
                    return ['ranges' => null, 'error' => '"'.$part.'" has a day that does not exist in that month.'];
                }
            }

            $from = $startMonth * 100 + $startDay;
            $to = $endMonth * 100 + $endDay;
            if ($from <= $to) {
                $ranges[] = self::pair($startMonth, $startDay, $endMonth, $endDay);
            } else {
                // Over New Year: the end of the year and then the start of the next.
                $ranges[] = self::pair($startMonth, $startDay, 12, 31);
                $ranges[] = self::pair(1, 1, $endMonth, $endDay);
            }
        }

        return ['ranges' => $ranges === [] ? null : implode(',', $ranges), 'error' => null];
    }

    /**
     * The stored ranges written the way staff type them: "01-01/02-29,07-01/08-31" becomes
     * "1 Jan - 29 Feb, 1 Jul - 31 Aug". Nothing stored gives an empty text.
     */
    public static function format(?string $ranges): string
    {
        $parts = [];
        foreach (explode(',', (string) $ranges) as $range) {
            if (preg_match('#^\s*(\d{2})-(\d{2})/(\d{2})-(\d{2})\s*$#', $range, $m)) {
                $parts[] = (int) $m[2].' '.ucfirst(self::MONTHS[max(0, min(11, (int) $m[1] - 1))])
                    .' - '.(int) $m[4].' '.ucfirst(self::MONTHS[max(0, min(11, (int) $m[3] - 1))]);
            }
        }

        return implode(', ', $parts);
    }

    /** Month number (1 to 12) of a typed month name ("Jan", "sept", "March"), or null. */
    private static function month(string $name): ?int
    {
        $name = strtolower($name);
        if (strlen($name) < 3) {
            return null;
        }
        foreach (self::MONTH_NAMES as $index => $full) {
            if (str_starts_with($full, $name)) {
                return $index + 1;
            }
        }

        return null;
    }

    private static function pair(int $fromMonth, int $fromDay, int $toMonth, int $toDay): string
    {
        return sprintf('%02d-%02d/%02d-%02d', $fromMonth, $fromDay, $toMonth, $toDay);
    }
}
