<?php

namespace App\Support;

/**
 * Reads guest numbers out of a room occupancy label so every hotel page can
 * show booking.com-style icons from the same text, for example:
 *   "Triple (3 adults)"
 *   "Triple (2 adults + 1 child 5-11 yrs)"
 */
class RoomOccupancy
{
    /** Used only when a label has no adult count, e.g. a plain "Double". */
    private const DEFAULT_ADULTS = [
        'single' => 1,
        'double' => 2,
        'twin' => 2,
        'triple' => 3,
        'quad' => 4,
        'quadruple' => 4,
    ];

    /**
     * @return array{adults:int, children:int, ages:string}
     */
    public static function parse(?string $label): array
    {
        $label = (string) $label;
        $adults = 0;
        $children = 0;
        $ages = [];

        if (preg_match_all('/(\d+)\s*adults?/i', $label, $matches)) {
            $adults = array_sum(array_map('intval', $matches[1]));
        }

        if (preg_match_all('/(\d+)\s*child(?:ren)?(?:\s*(\d{1,2})\s*[-–]\s*(\d{1,2})\s*(?:yrs?|years?)?)?/iu', $label, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $children += (int) $match[1];
                $ages[] = (isset($match[2], $match[3]) && $match[2] !== '' && $match[3] !== '')
                    ? $match[2].'–'.$match[3].' yrs'
                    : 'age to be confirmed';
            }
        }

        if ($adults === 0 && $children === 0
            && preg_match('/^\s*(single|double|twin|triple|quad(?:ruple)?)\b/i', $label, $match)) {
            $adults = self::DEFAULT_ADULTS[strtolower($match[1])] ?? 0;
        }

        return [
            'adults' => $adults,
            'children' => $children,
            'ages' => implode(', ', array_unique($ages)),
        ];
    }
}
