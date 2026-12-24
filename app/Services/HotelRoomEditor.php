<?php

namespace App\Services;

use App\Support\SeasonDates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * What staff enter when they add or change a room of a hotel in admin, and how it is saved.
 *
 * A room has a name (Garden View Rooms), the number of rooms of that kind, a short description and a guest
 * note. Inside it staff add as many categories as they need (a guest count such as Single, Double or
 * Triple (2 adults + 1 child 5-11 yrs)) and give each one a price for every meal plan in every season. It is
 * saved in the same tables the hotel page reads (hotel_room_categories and hotel_room_rates), so the page shows
 * exactly what was entered. Photos are managed separately and are never touched here.
 *
 * The form works on one "state": seasons (name and dates), meal plans, and categories with a price for each
 * season and meal plan: ['seasons' => [['name', 'dates']], 'boards' => [name], 'categories' => [['label',
 * 'prices' => [season][board] => text]]].
 */
class HotelRoomEditor
{
    public const BED_AND_BREAKFAST = 'Bed & Breakfast';

    public const HALF_BOARD = 'Half Board (B&B and dinner)';

    /** What a new room starts with: one season that applies all year and the two usual meal plans. */
    public static function blankState(): array
    {
        return [
            'seasons' => [['name' => 'All year', 'dates' => '']],
            'boards' => [self::BED_AND_BREAKFAST, self::HALF_BOARD],
            'categories' => [['label' => 'Single', 'prices' => [['', '']]], ['label' => 'Double', 'prices' => [['', '']]]],
        ];
    }

    /** The state of a room already saved, read back from its rate lines. */
    public static function stateFor(int $categoryId): array
    {
        $lines = DB::table('hotel_room_rates')->where('category_id', $categoryId)->orderBy('season_order')->orderBy('id')->get();
        if ($lines->isEmpty()) {
            return self::blankState();
        }

        $seasons = [];
        foreach ($lines->sortBy('season_order')->unique('season') as $line) {
            // The stored ranges are what the page uses, so they (not the text printed on a rate sheet) fill the form.
            $seasons[] = ['name' => (string) $line->season, 'dates' => SeasonDates::format($line->season_ranges ?? null)];
        }

        $boards = $lines->pluck('board')->unique()->map(fn ($board): string => (string) $board)->all();
        sort($boards, SORT_STRING);
        $boards = array_values($boards);

        $categories = [];
        foreach ($lines->sortBy('occupancy_order')->unique('occupancy') as $line) {
            $prices = [];
            foreach ($seasons as $seasonIndex => $season) {
                foreach ($boards as $boardIndex => $board) {
                    $match = $lines->first(fn (object $row): bool => $row->occupancy === $line->occupancy && $row->season === $season['name'] && $row->board === $board);
                    $prices[$seasonIndex][$boardIndex] = $match ? self::amountText((float) $match->amount) : '';
                }
            }
            $categories[] = ['label' => (string) $line->occupancy, 'prices' => $prices];
        }

        return ['seasons' => $seasons, 'boards' => $boards, 'categories' => $categories];
    }

    /** The state of a form that was sent and sent back with messages, so staff keep what they typed. */
    public static function stateFromInput(array $input): array
    {
        $seasons = [];
        foreach (self::list($input['seasons'] ?? []) as $season) {
            $seasons[] = ['name' => self::text($season['name'] ?? ''), 'dates' => self::text($season['dates'] ?? '')];
        }
        $boards = array_map(fn ($board): string => self::text($board), array_values(self::list($input['boards'] ?? [])));
        if ($seasons === [] || $boards === []) {
            return self::blankState();
        }

        $categories = [];
        foreach (self::list($input['categories'] ?? []) as $category) {
            $given = self::list($category['prices'] ?? []);
            $prices = [];
            foreach ($seasons as $seasonIndex => $_) {
                $row = array_values(self::list(array_values($given)[$seasonIndex] ?? []));
                foreach ($boards as $boardIndex => $__) {
                    $prices[$seasonIndex][$boardIndex] = self::text($row[$boardIndex] ?? '');
                }
            }
            $categories[] = ['label' => self::text($category['label'] ?? ''), 'prices' => $prices];
        }

        return ['seasons' => $seasons, 'boards' => $boards, 'categories' => $categories];
    }

    /**
     * Checks what was sent and turns it into the room and its rate lines. Every problem is reported in plain
     * words at once, so staff can correct the whole form in one go.
     *
     * @return array{room: array<string, mixed>, rates: array<int, array<string, mixed>>}
     *
     * @throws ValidationException
     */
    public static function parse(array $input, int $hotelId, ?int $categoryId = null): array
    {
        $errors = [];

        $name = self::text($input['name'] ?? '');
        if ($name === '') {
            $errors[] = 'Give the room a name, for example Garden View Rooms.';
        } elseif (mb_strlen($name) > 150) {
            $errors[] = 'The room name can have at most 150 characters.';
        } elseif (DB::table('hotel_room_categories')->where('hotel_id', $hotelId)
            ->when($categoryId, fn ($query) => $query->where('id', '!=', $categoryId))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            $errors[] = 'This hotel already has a room called "'.$name.'". Use another name, or change that room.';
        }

        $units = self::text($input['units'] ?? '');
        if ($units !== '' && (! ctype_digit($units) || (int) $units < 1 || (int) $units > 999)) {
            $errors[] = 'The number of rooms must be a whole number from 1 to 999, or left empty.';
            $units = '';
        }
        $summary = self::text($input['summary'] ?? '');
        if (mb_strlen($summary) > 2000) {
            $errors[] = 'The room description can have at most 2000 characters.';
        }
        $guestNote = self::text($input['guest_note'] ?? '');
        if (mb_strlen($guestNote) > 255) {
            $errors[] = 'The guest note can have at most 255 characters.';
        }
        $currency = strtoupper(self::text($input['currency'] ?? ''));
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            $currency = 'USD';
        }

        $pricingBasis = self::text($input['pricing_basis'] ?? 'per_room');
        if (! in_array($pricingBasis, ['per_room', 'per_person'], true)) {
            $errors[] = 'Choose whether this room is priced per room or per person, per night.';
            $pricingBasis = 'per_room';
        }

        // Seasons: a row with neither a name nor dates is an empty row and is ignored.
        $seasons = [];
        foreach (array_values(self::list($input['seasons'] ?? [])) as $position => $season) {
            $season = self::list($season);
            $seasonName = self::text($season['name'] ?? '');
            $dates = self::text($season['dates'] ?? '');
            if ($seasonName === '' && $dates === '') {
                continue;
            }
            if ($seasonName === '') {
                $errors[] = 'A season has dates ('.$dates.') but no name.';

                continue;
            }
            if (mb_strlen($seasonName) > 40) {
                $errors[] = 'The season name "'.$seasonName.'" can have at most 40 characters.';
            }
            if (collect($seasons)->contains(fn (array $other): bool => mb_strtolower($other['name']) === mb_strtolower($seasonName))) {
                $errors[] = 'Two seasons are called "'.$seasonName.'". Give each season its own name.';
            }
            $parsed = SeasonDates::parse($dates);
            if ($parsed['error'] !== null) {
                $errors[] = 'Season "'.$seasonName.'": '.$parsed['error'];
            }
            $seasons[] = ['name' => $seasonName, 'dates' => $dates, 'ranges' => $parsed['ranges'], 'text' => $parsed['ranges'] !== null ? SeasonDates::format($parsed['ranges']) : null, 'src' => $position];
        }
        if ($seasons === []) {
            $errors[] = 'Add at least one season. A season with no dates applies all year.';
        }

        $boards = [];
        foreach (array_values(self::list($input['boards'] ?? [])) as $position => $board) {
            $boardName = self::text($board);
            if ($boardName === '') {
                continue;
            }
            if (mb_strlen($boardName) > 60) {
                $errors[] = 'The meal plan "'.$boardName.'" can have at most 60 characters.';
            }
            if (in_array(mb_strtolower($boardName), array_map('mb_strtolower', array_column($boards, 'name')), true)) {
                $errors[] = 'Two meal plans are called "'.$boardName.'".';
            }
            $boards[] = ['name' => $boardName, 'src' => $position];
        }
        if ($boards === []) {
            $errors[] = 'Add at least one meal plan, for example Bed & Breakfast.';
        }

        // Categories: each needs a guest count and at least one price, or it would not show on the hotel page.
        $rates = [];
        $categoryCount = 0;
        $labels = [];
        foreach (array_values(self::list($input['categories'] ?? [])) as $category) {
            $category = self::list($category);
            $label = self::text($category['label'] ?? '');
            $given = array_values(self::list($category['prices'] ?? []));
            $typed = collect($given)->flatMap(fn ($row) => array_values(self::list($row)))->contains(fn ($value): bool => self::text($value) !== '');
            if ($label === '' && ! $typed) {
                continue;
            }
            if ($label === '') {
                $errors[] = 'A category has prices but no guest count. Name it, for example Double.';

                continue;
            }
            if (mb_strlen($label) > 80) {
                $errors[] = 'The category "'.$label.'" can have at most 80 characters.';
            }
            if (in_array(mb_strtolower($label), $labels, true)) {
                $errors[] = 'Two categories are called "'.$label.'" in this room.';
            }
            $labels[] = mb_strtolower($label);

            $rowCount = 0;
            foreach ($seasons as $seasonIndex => $season) {
                // The prices are read by the place the season and the meal plan had in the form, empty rows included.
                $row = array_values(self::list($given[$season['src']] ?? []));
                foreach ($boards as $board) {
                    $value = self::text($row[$board['src']] ?? '');
                    if ($value === '') {
                        continue;
                    }
                    $value = str_replace([',', ' '], '', $value);
                    if (! is_numeric($value) || (float) $value <= 0 || (float) $value > 99999999.99) {
                        $errors[] = 'The price for '.$label.' ('.$season['name'].', '.$board['name'].') must be a number above 0.';

                        continue;
                    }
                    $rowCount++;
                    $rates[] = [
                        'season' => $season['name'], 'season_order' => $seasonIndex, 'season_dates' => $season['text'], 'season_ranges' => $season['ranges'],
                        'board' => $board['name'], 'occupancy' => $label, 'occupancy_order' => $categoryCount,
                        'amount' => round((float) $value, 2), 'currency' => $currency,
                    ];
                }
            }
            if ($rowCount === 0 && ! collect($errors)->contains(fn (string $error): bool => str_starts_with($error, 'The price for '.$label))) {
                $errors[] = 'Add at least one price for "'.$label.'", or remove that category.';
            }
            $categoryCount++;
        }
        if ($categoryCount === 0) {
            $errors[] = 'Add at least one category (a guest count such as Double) with its prices.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['room' => array_values(array_unique($errors))]);
        }

        $order = self::text($input['sort_order'] ?? '');

        return [
            'room' => [
                'name' => $name,
                'pricing_basis' => $pricingBasis,
                'units' => $units === '' ? null : (int) $units,
                'summary' => $summary === '' ? null : $summary,
                'guest_note' => $guestNote === '' ? null : $guestNote,
                'sort_order' => ctype_digit($order) && (int) $order <= 999 ? (int) $order : null,
            ],
            'rates' => $rates,
        ];
    }

    /** Adds a room (last on the page) with its rate lines and returns its id. */
    public static function create(int $hotelId, array $parsed): int
    {
        return DB::transaction(function () use ($hotelId, $parsed): int {
            $now = now();
            $last = DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->max('sort_order');
            $id = (int) DB::table('hotel_room_categories')->insertGetId([
                'hotel_id' => $hotelId,
                'name' => $parsed['room']['name'],
                'pricing_basis' => $parsed['room']['pricing_basis'] ?? 'per_room',
                'units' => $parsed['room']['units'],
                'summary' => $parsed['room']['summary'],
                'guest_note' => $parsed['room']['guest_note'],
                'sort_order' => $parsed['room']['sort_order'] ?? ($last === null ? 0 : min(999, (int) $last + 1)),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            self::saveRates($id, $parsed['rates']);

            return $id;
        });
    }

    /** Changes a room and replaces its rate lines with the ones entered. Its photos stay as they are. */
    public static function update(int $categoryId, array $parsed): void
    {
        DB::transaction(function () use ($categoryId, $parsed): void {
            $changes = [
                'name' => $parsed['room']['name'],
                'pricing_basis' => $parsed['room']['pricing_basis'] ?? 'per_room',
                'units' => $parsed['room']['units'],
                'summary' => $parsed['room']['summary'],
                'guest_note' => $parsed['room']['guest_note'],
                'updated_at' => now(),
            ];
            if ($parsed['room']['sort_order'] !== null) {
                $changes['sort_order'] = $parsed['room']['sort_order'];
            }
            DB::table('hotel_room_categories')->where('id', $categoryId)->update($changes);
            DB::table('hotel_room_rates')->where('category_id', $categoryId)->delete();
            self::saveRates($categoryId, $parsed['rates']);
        });
    }

    /** Removes a room with its rate lines and its photos (the files too, when they were uploaded here). */
    public static function delete(int $categoryId): void
    {
        $photos = DB::table('hotel_room_category_images')->where('category_id', $categoryId)->pluck('img');
        DB::transaction(function () use ($categoryId): void {
            DB::table('hotel_room_category_images')->where('category_id', $categoryId)->delete();
            if (Schema::hasTable('hotel_room_category_amenities')) {
                DB::table('hotel_room_category_amenities')->where('category_id', $categoryId)->delete();
            }
            DB::table('hotel_room_rates')->where('category_id', $categoryId)->delete();
            if (Schema::hasTable('hotel_room_category_profit_markups')) {
                DB::table('hotel_room_category_profit_markups')->where('category_id', $categoryId)->delete();
            }
            DB::table('hotel_room_categories')->where('id', $categoryId)->delete();
        });
        foreach ($photos as $path) {
            if (str_starts_with((string) $path, 'inventory/')) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /** @param  array<int, array<string, mixed>>  $rates */
    private static function saveRates(int $categoryId, array $rates): void
    {
        foreach (array_chunk(array_map(fn (array $rate): array => ['category_id' => $categoryId] + $rate, $rates), 100) as $chunk) {
            DB::table('hotel_room_rates')->insert($chunk);
        }
    }

    /** "333" for whole amounts and "333.50" otherwise, the way a price is typed. */
    private static function amountText(float $amount): string
    {
        return fmod($amount, 1.0) === 0.0 ? (string) (int) $amount : number_format($amount, 2, '.', '');
    }

    /** A typed value as trimmed text; anything that is not a plain value (an array, for example) is empty. */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @return array<int|string, mixed> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
