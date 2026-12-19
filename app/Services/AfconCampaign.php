<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * The Pamoja AFCON 2027 section on the homepage: whether it shows, and where the countdown stands.
 * Days are counted in Tanzania time (Africa/Dar_es_Salaam), by calendar day.
 */
class AfconCampaign
{
    public const TIMEZONE = 'Africa/Dar_es_Salaam';

    /**
     * @return array{phase: string, days: int, start: Carbon, end: Carbon}|null
     *         "upcoming" with the days left, "live" from the opening match to the final (days = 0),
     *         or null when the section is switched off or the tournament is over.
     */
    public static function current(): ?array
    {
        if (! config('umepata.afcon.enabled')) {
            return null;
        }

        $start = Carbon::parse(config('umepata.afcon.start'), self::TIMEZONE)->startOfDay();
        $end = Carbon::parse(config('umepata.afcon.end'), self::TIMEZONE)->startOfDay();
        $today = now(self::TIMEZONE)->startOfDay();

        if ($today->gt($end)) {
            return null;
        }

        if ($today->gte($start)) {
            return ['phase' => 'live', 'days' => 0, 'start' => $start, 'end' => $end];
        }

        // Tanzania has no daylight saving time, so a day is always 86,400 seconds.
        $days = intdiv($start->getTimestamp() - $today->getTimestamp(), 86400);

        return ['phase' => 'upcoming', 'days' => $days, 'start' => $start, 'end' => $end];
    }
}
