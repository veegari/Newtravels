<?php

namespace App\Services;

use App\Support\SeasonDates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fills the rates of a hotel from a rate sheet that staff upload (rows read by App\Support\RateSheetReader).
 *
 * One sheet is one hotel. Its first row holds the column names: Room, Units, Season, Season dates, Meal plan,
 * and then one column per guest count (Single, Double, Triple (3 adults) and so on). Every other row is one
 * room in one season with one meal plan, and its prices sit under the guest counts; an empty cell means that
 * guest count is not offered.
 *
 * - Rack rates are saved as the rooms of the hotel (the same rooms staff edit by hand, so the hotel page shows them).
 *   A room that is not on the hotel yet is added; a room that is, gets its rates replaced. Photos, the room
 *   description and the guest note are never touched.
 * - STO rates are saved in their own table, for rooms that already exist, and are never read by any public page.
 *
 * Nothing is saved while checking: plan() only reads and works out what would change, so staff can see every
 * price first. apply() then saves a plan that has no errors.
 */
class HotelRateImport
{
    public const RACK = 'rack';

    public const STO = 'sto';

    public const STO_TABLE = 'hotel_room_sto_rates';

    /** The guest counts a new hotel's template starts with. */
    public const STANDARD_OCCUPANCIES = [
        'Single', 'Double', 'Triple (3 adults)', 'Triple (2 adults + 1 child 5-11 yrs)', 'Triple (1 adult + 2 children 5-11 yrs)',
        'Quad (4 adults)', 'Quad (3 adults + 1 child 5-11 yrs)', 'Quad (2 adults + 2 children 5-11 yrs)',
    ];

    private const FIXED_COLUMNS = [
        'room' => ['room', 'roomname', 'roomtype'],
        'pricing_basis' => ['pricingbasis', 'ratebasis', 'pricebasis'],
        'units' => ['units', 'rooms', 'numberofrooms', 'noofrooms', 'roomcount'],
        'season' => ['season'],
        'dates' => ['seasondates', 'dates', 'period', 'seasonperiod'],
        'board' => ['mealplan', 'board', 'boardplan', 'meal'],
    ];

    private const EXCEL_ERRORS = ['#REF!', '#VALUE!', '#N/A', '#DIV/0!', '#NAME?', '#NULL!', '#NUM!'];

    /** Whether the table for STO rates exists. Everything about STO stays off until it does. */
    public static function stoReady(): bool
    {
        return Schema::hasTable(self::STO_TABLE);
    }

    /**
     * Reads the rows and works out what saving them would do, without saving anything.
     *
     * @param  array<int, array<int, string>>  $rows
     * @return array{type: string, currency: string, errors: array<int, string>, warnings: array<int, string>, rooms: array<int, array<string, mixed>>, untouched: array<int, string>, totals: array<string, int>}
     */
    public static function plan(array $rows, int $hotelId, string $type, string $currency, bool $canAddRooms = true): array
    {
        $type = $type === self::STO ? self::STO : self::RACK;
        $currency = strtoupper(trim($currency));
        $plan = ['type' => $type, 'currency' => preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'USD', 'errors' => [], 'warnings' => [], 'rooms' => [], 'untouched' => [], 'totals' => ['new' => 0, 'changed' => 0, 'same' => 0, 'removed' => 0]];
        if ($plan['currency'] !== $currency) {
            $plan['errors'][] = 'The currency must be three letters, for example USD.';
        }
        if ($type === self::STO && ! self::stoReady()) {
            $plan['errors'][] = 'STO rates cannot be saved yet: the table for them has not been created on this site.';

            return $plan;
        }

        $sheet = self::readSheet($rows, $plan);
        if ($sheet === null) {
            return $plan;
        }

        $existing = DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('id')->get();
        $hasImportName = Schema::hasColumn('hotel_room_categories', 'rack_rate_import_name');
        $hasImportFlag = Schema::hasColumn('hotel_room_categories', 'imported_from_rack_rates');
        $seen = [];
        foreach ($sheet['rooms'] as $key => $room) {
            $found = $existing->first(function (object $row) use ($key, $hasImportName, $hasImportFlag): bool {
                if (mb_strtolower((string) $row->name) === $key) return true;
                return $hasImportName && $hasImportFlag
                    && (bool) ($row->imported_from_rack_rates ?? false)
                    && mb_strtolower((string) ($row->rack_rate_import_name ?? '')) === $key;
            });
            if ($found !== null) {
                $seen[] = (int) $found->id;
            }
            $entry = self::planRoom($room, $found, $hotelId, $type, $plan['currency'], $canAddRooms, $plan);
            if ($entry !== null) {
                $plan['rooms'][] = $entry;
            }
        }

        foreach ($plan['rooms'] as $entry) {
            foreach ($entry['counts'] as $state => $count) {
                $plan['totals'][$state] += $count;
            }
        }
        $plan['untouched'] = $existing->reject(fn (object $row): bool => in_array((int) $row->id, $seen, true))->pluck('name')->map(fn ($name): string => (string) $name)->values()->all();
        if ($plan['rooms'] === [] && $plan['errors'] === []) {
            $plan['errors'][] = 'No rooms were found in the file.';
        }
        if ($plan['totals']['removed'] > 0 && $type === self::RACK) {
            $plan['warnings'][] = $plan['totals']['removed'].' saved '.($plan['totals']['removed'] === 1 ? 'price is' : 'prices are').' not in this file and will be removed. '.($plan['totals']['removed'] === 1 ? 'It is' : 'They are').' marked "removed" below.';
        }

        return $plan;
    }

    /**
     * Saves a plan that has no errors. Returns a sentence for staff saying what was done.
     *
     * @param  array<string, mixed>  $plan
     */
    public static function apply(array $plan, int $hotelId): string
    {
        if ($plan['errors'] !== []) {
            throw new \LogicException('A plan with errors cannot be saved.');
        }

        $created = 0;
        $updated = 0;
        DB::transaction(function () use ($plan, $hotelId, &$created, &$updated): void {
            foreach ($plan['rooms'] as $room) {
                if ($plan['type'] === self::RACK) {
                    if ($room['category_id'] === null) {
                        $categoryId = HotelRoomEditor::create($hotelId, $room['parsed']);
                        $created++;
                    } else {
                        $categoryId = (int) $room['category_id'];
                        HotelRoomEditor::update($categoryId, $room['parsed']);
                        $updated++;
                    }

                    // Rack-rate imports create/update the same room records used by manual room entry.
                    // Keep a source flag only for the admin meal-plan indicators; public room cards are identical.
                    $importMarkers = [];
                    if (Schema::hasColumn('hotel_room_categories', 'imported_from_rack_rates')) {
                        $importMarkers['imported_from_rack_rates'] = true;
                    }
                    if (Schema::hasColumn('hotel_room_categories', 'rack_rate_import_name')) {
                        $importMarkers['rack_rate_import_name'] = $room['source_name'];
                    }
                    if ($importMarkers !== []) {
                        DB::table('hotel_room_categories')->where('id', $categoryId)->update($importMarkers);
                    }

                    continue;
                }
                DB::table(self::STO_TABLE)->where('category_id', $room['category_id'])->delete();
                foreach (array_chunk(array_map(fn (array $rate): array => ['category_id' => $room['category_id']] + $rate, $room['parsed']['rates']), 100) as $chunk) {
                    DB::table(self::STO_TABLE)->insert($chunk);
                }
                $updated++;
            }
        });

        if ($plan['type'] === self::STO) {
            return 'STO rates saved for '.$updated.($updated === 1 ? ' room' : ' rooms').'. They are for staff only and are not shown on the website.';
        }
        $parts = [];
        if ($created > 0) {
            $parts[] = $created.($created === 1 ? ' room added' : ' rooms added');
        }
        if ($updated > 0) {
            $parts[] = $updated.($updated === 1 ? ' room updated' : ' rooms updated');
        }

        return 'Rack rates saved: '.implode(', ', $parts).'. The hotel page now shows them.';
    }

    /**
     * The rates of a hotel as a sheet in the upload layout (a header row, then one row per room, season and
     * meal plan), so a download can be edited and uploaded again. STO rates that are not saved yet start from
     * the rack sheet's layout with empty prices.
     *
     * @return array<int, array<int, string|int|float>>
     */
    public static function sheetFor(int $hotelId, string $type): array
    {
        $categories = DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('id')->get();
        $table = $type === self::STO && self::stoReady() ? self::STO_TABLE : 'hotel_room_rates';
        $blank = false;
        $linesFor = [];
        foreach ($categories as $category) {
            $lines = DB::table($table)->where('category_id', $category->id)->orderBy('season_order')->orderBy('occupancy_order')->orderBy('id')->get();
            $linesFor[$category->id] = $lines;
        }
        if ($type === self::STO && collect($linesFor)->every(fn ($lines): bool => $lines->isEmpty())) {
            $blank = true;
            foreach ($categories as $category) {
                $linesFor[$category->id] = DB::table('hotel_room_rates')->where('category_id', $category->id)->orderBy('season_order')->orderBy('occupancy_order')->orderBy('id')->get();
            }
        }

        $occupancies = [];
        foreach ($linesFor as $lines) {
            foreach ($lines->sortBy('occupancy_order')->pluck('occupancy') as $label) {
                if (! in_array((string) $label, $occupancies, true)) {
                    $occupancies[] = (string) $label;
                }
            }
        }
        if ($occupancies === []) {
            $occupancies = self::STANDARD_OCCUPANCIES;
        }

        $sheet = [array_merge(['Room', 'Pricing basis', 'Units', 'Season', 'Season dates', 'Meal plan'], $occupancies)];
        foreach ($categories as $category) {
            $lines = $linesFor[$category->id];
            $boards = $lines->pluck('board')->unique()->map(fn ($board): string => (string) $board)->sort(SORT_STRING)->values();
            foreach ($lines->sortBy('season_order')->unique('season') as $season) {
                foreach ($boards as $board) {
                    $basis = ($category->pricing_basis ?? 'per_room') === 'per_person' ? 'Per person, per night' : 'Per room, per night';
                    $row = [(string) $category->name, $basis, $category->units ?? '', (string) $season->season, SeasonDates::format($season->season_ranges ?? null), $board];
                    $any = false;
                    foreach ($occupancies as $label) {
                        $line = $lines->first(fn (object $item): bool => $item->season === $season->season && $item->board === $board && $item->occupancy === $label);
                        $row[] = $line !== null && ! $blank ? self::amountText((float) $line->amount) : '';
                        $any = $any || $line !== null;
                    }
                    if ($any) {
                        $sheet[] = $row;
                    }
                }
            }
        }

        return $sheet;
    }

    /** A file name for a download, for example "pongwe-beach-hotel-rack-rates.csv". */
    public static function fileName(string $hotelName, string $type, bool $blankSto = false): string
    {
        $slug = Str::slug($hotelName) ?: 'hotel';

        return $slug.'-'.($type === self::STO ? ($blankSto ? 'sto-rates-to-fill' : 'sto-rates') : 'rack-rates').'.csv';
    }

    /** Whether any STO rate is saved for the hotel's rooms. */
    public static function hasSto(int $hotelId): bool
    {
        return self::stoReady() && DB::table(self::STO_TABLE)
            ->whereIn('category_id', DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->select('id'))->exists();
    }

    /**
     * The saved STO rates of each room of a hotel, for the staff-only table: one entry per room that has
     * some, with its grid (see grid()).
     *
     * @return array<int, array{name: string, grid: array<string, mixed>}>
     */
    public static function stoOverview(int $hotelId): array
    {
        if (! self::stoReady()) {
            return [];
        }
        $overview = [];
        foreach (DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('id')->get() as $category) {
            $lines = DB::table(self::STO_TABLE)->where('category_id', $category->id)->orderBy('season_order')->orderBy('occupancy_order')->orderBy('id')->get()
                ->map(fn (object $line): array => (array) $line)->all();
            if ($lines !== []) {
                $overview[] = ['name' => (string) $category->name, 'grid' => self::grid($lines, $lines)];
            }
        }

        return $overview;
    }

    /**
     * A table of prices for one room: a row for each season and meal plan, a column for each guest count.
     * Every cell has the new price, the old one and what happened to it: same, changed, new, removed or none.
     *
     * @param  array<int, array<string, mixed>>  $old  rate lines saved now
     * @param  array<int, array<string, mixed>>  $new  rate lines that would be saved
     * @return array{occupancies: array<int, string>, rows: array<int, array<string, mixed>>, counts: array<string, int>}
     */
    public static function grid(array $old, array $new): array
    {
        $key = fn (array $line): string => mb_strtolower((string) $line['season']).'|'.mb_strtolower((string) $line['board']);
        $cell = fn (array $line): string => $key($line).'|'.mb_strtolower((string) $line['occupancy']);

        $oldAmounts = [];
        foreach ($old as $line) {
            $oldAmounts[$cell($line)] = round((float) $line['amount'], 2);
        }
        $newAmounts = [];
        foreach ($new as $line) {
            $newAmounts[$cell($line)] = round((float) $line['amount'], 2);
        }

        $occupancies = [];
        foreach ([$new, $old] as $lines) {
            $ordered = $lines;
            usort($ordered, fn (array $a, array $b): int => (int) $a['occupancy_order'] <=> (int) $b['occupancy_order']);
            foreach ($ordered as $line) {
                if (! in_array((string) $line['occupancy'], $occupancies, true)) {
                    $occupancies[] = (string) $line['occupancy'];
                }
            }
        }

        // One row for each season and meal plan: seasons in their order, meal plans A to Z (as the room editor lists
        // them); a season and meal plan that is only saved now (and not in the file) comes last.
        $rowKeys = [];
        foreach ([[$new, 0], [$old, 1000]] as [$lines, $offset]) {
            foreach ($lines as $line) {
                $rowKeys[$key($line)] ??= ['season' => (string) $line['season'], 'board' => (string) $line['board'], 'dates' => (string) ($line['season_dates'] ?? ''), 'old_dates' => null, 'order' => $offset + (int) $line['season_order']];
            }
        }
        uasort($rowKeys, fn (array $a, array $b): int => [$a['order'], mb_strtolower($a['board'])] <=> [$b['order'], mb_strtolower($b['board'])]);
        $oldDates = [];
        foreach ($old as $line) {
            $oldDates[$key($line)] = SeasonDates::format($line['season_ranges'] ?? null);
        }
        $newDates = [];
        foreach ($new as $line) {
            $newDates[$key($line)] = SeasonDates::format($line['season_ranges'] ?? null);
        }

        $counts = ['new' => 0, 'changed' => 0, 'same' => 0, 'removed' => 0];
        $rows = [];
        foreach ($rowKeys as $rowKey => $row) {
            $cells = [];
            foreach ($occupancies as $label) {
                $id = $rowKey.'|'.mb_strtolower($label);
                $was = $oldAmounts[$id] ?? null;
                $now = $newAmounts[$id] ?? null;
                $state = match (true) {
                    $was === null && $now === null => 'none',
                    $was === null => 'new',
                    $now === null => 'removed',
                    abs($was - $now) < 0.005 => 'same',
                    default => 'changed',
                };
                if ($state !== 'none') {
                    $counts[$state]++;
                }
                $cells[] = ['now' => $now, 'was' => $was, 'state' => $state];
            }
            $row['dates'] = $newDates[$rowKey] ?? $oldDates[$rowKey] ?? '';
            $row['old_dates'] = isset($newDates[$rowKey], $oldDates[$rowKey]) && $newDates[$rowKey] !== $oldDates[$rowKey] ? $oldDates[$rowKey] : null;
            $row['cells'] = $cells;
            unset($row['order']);
            $rows[] = $row;
        }

        return ['occupancies' => $occupancies, 'rows' => $rows, 'counts' => $counts];
    }

    /**
     * Finds the columns and groups the rows by room. Errors found while reading are added to the plan.
     *
     * @param  array<int, array<int, string>>  $rows
     * @param  array<string, mixed>  $plan
     * @return array{rooms: array<string, array<string, mixed>>}|null null when the sheet cannot be used at all
     */
    private static function readSheet(array $rows, array &$plan): ?array
    {
        $header = array_shift($rows);
        $columns = [];
        $occupancyColumns = [];
        foreach ($header as $index => $title) {
            $title = trim((string) $title);
            if ($title === '') {
                continue;
            }
            $normal = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $title));
            $fixed = null;
            foreach (self::FIXED_COLUMNS as $name => $aliases) {
                if (in_array($normal, $aliases, true)) {
                    $fixed = $name;
                }
            }
            if ($fixed !== null) {
                if (isset($columns[$fixed])) {
                    $plan['errors'][] = 'The column "'.$title.'" appears twice in the first row.';
                }
                $columns[$fixed] = $index;
            } else {
                if (in_array(mb_strtolower($title), array_map('mb_strtolower', $occupancyColumns), true)) {
                    $plan['errors'][] = 'The guest count "'.$title.'" appears twice in the first row.';
                }
                $occupancyColumns[$index] = $title;
            }
        }

        foreach (['room' => 'Room', 'board' => 'Meal plan'] as $name => $title) {
            if (! isset($columns[$name])) {
                $plan['errors'][] = 'The first row must have a column called "'.$title.'". Use the template: its first row has the column names.';
            }
        }
        if (! isset($columns['season']) && ! isset($columns['dates'])) {
            $plan['errors'][] = 'The first row must have a column called "Season" (and "Season dates").';
        }
        if ($occupancyColumns === []) {
            $plan['errors'][] = 'There are no guest count columns (Single, Double, Triple (3 adults) and so on) after the first five columns.';
        }
        if ($plan['errors'] !== []) {
            return null;
        }

        $cellAt = fn (array $row, string $name): string => isset($columns[$name]) ? trim((string) ($row[$columns[$name]] ?? '')) : '';
        $rooms = [];
        $excelErrors = 0;
        foreach ($rows as $row) {
            $roomName = $cellAt($row, 'room');
            $season = $cellAt($row, 'season');
            $dates = $cellAt($row, 'dates');
            $board = $cellAt($row, 'board');
            $units = $cellAt($row, 'units');
            $basisRaw = strtolower(trim($cellAt($row, 'pricing_basis')));
            $basisNormal = preg_replace('/[^a-z]/', '', $basisRaw);
            $pricingBasis = match ($basisNormal) {
                '', 'perroom', 'room', 'perroompernight' => '',
                'perperson', 'person', 'perpersonpernight' => 'per_person',
                default => 'invalid',
            };
            if ($pricingBasis === 'invalid') {
                $plan['errors'][] = $roomName.': pricing basis must be "Per room, per night" or "Per person, per night".';
                $pricingBasis = '';
            }

            $prices = [];
            foreach ($occupancyColumns as $index => $label) {
                $raw = trim((string) ($row[$index] ?? ''));
                if (in_array(strtoupper($raw), self::EXCEL_ERRORS, true)) {
                    $excelErrors++;
                    $raw = '';
                }
                $prices[$label] = $raw;
            }
            $hasPrice = collect($prices)->contains(fn (string $value): bool => ! in_array(strtoupper($value), ['', 'NA', 'N/A', '-', '–', '—'], true));
            if ($roomName === '' && $season === '' && $board === '' && ! $hasPrice) {
                continue;
            }
            if ($roomName === '') {
                $plan['errors'][] = 'A row'.($season !== '' ? ' of the "'.$season.'" season' : '').' has no room name.';

                continue;
            }
            if ($board === '') {
                $plan['errors'][] = $roomName.': a row'.($season !== '' ? ' of the "'.$season.'" season' : '').' has no meal plan.';

                continue;
            }
            if ($season === '') {
                if ($dates !== '') {
                    $plan['errors'][] = $roomName.': a row with the dates "'.$dates.'" has no season name.';

                    continue;
                }
                $season = 'All year';
            }

            $roomKey = mb_strtolower($roomName);
            $rooms[$roomKey] ??= ['name' => $roomName, 'pricing_basis' => '', 'units' => '', 'seasons' => [], 'boards' => [], 'cells' => [], 'occupancies' => []];
            $room = &$rooms[$roomKey];

            if ($pricingBasis !== '') {
                if ($room['pricing_basis'] !== '' && $room['pricing_basis'] !== $pricingBasis) {
                    $plan['errors'][] = $roomName.': the pricing basis differs between rows. Choose one basis for the whole room.';
                } else {
                    $room['pricing_basis'] = $pricingBasis;
                }
            }

            if ($units !== '') {
                if ($room['units'] !== '' && $room['units'] !== $units) {
                    $plan['errors'][] = $roomName.': the number of rooms is '.$room['units'].' on one row and '.$units.' on another.';
                }
                $room['units'] = $room['units'] !== '' ? $room['units'] : $units;
            }

            $seasonKey = mb_strtolower($season);
            if (! isset($room['seasons'][$seasonKey])) {
                $room['seasons'][$seasonKey] = ['name' => $season, 'dates' => $dates];
            } elseif ($dates !== '') {
                $known = $room['seasons'][$seasonKey]['dates'];
                if ($known === '') {
                    $room['seasons'][$seasonKey]['dates'] = $dates;
                } elseif (self::compact($known) !== self::compact($dates)) {
                    $plan['errors'][] = $roomName.': the "'.$season.'" season has the dates "'.$known.'" on one row and "'.$dates.'" on another. A season must have the same dates on every row.';
                }
            }
            $boardKey = mb_strtolower($board);
            $room['boards'][$boardKey] ??= $board;

            $cellKey = $seasonKey.'|'.$boardKey;
            if (isset($room['cells'][$cellKey])) {
                $plan['errors'][] = $roomName.': "'.$season.'" with "'.$board.'" is in the file twice. Each season and meal plan needs one row.';
                unset($room);

                continue;
            }
            $room['cells'][$cellKey] = $prices;
            foreach ($prices as $label => $raw) {
                // A column of only "NA" or dashes is not offered for this room; text that is not a number is kept so it is reported.
                if (self::price($raw) !== '') {
                    $room['occupancies'][$label] = true;
                }
            }
            unset($room);
        }

        if ($excelErrors > 0) {
            $plan['warnings'][] = $excelErrors.($excelErrors === 1 ? ' cell holds' : ' cells hold').' an Excel error such as #REF! and '.($excelErrors === 1 ? 'was' : 'were').' read as "not offered". Check that no price is missing.';
        }
        foreach ($rooms as &$room) {
            // The columns the room uses, in the order of the sheet.
            $room['columns'] = array_values(array_filter($occupancyColumns, fn (string $label): bool => isset($room['occupancies'][$label])));
        }
        unset($room);

        return ['rooms' => $rooms];
    }

    /**
     * Turns one room of the sheet into the room and rate lines the editor saves, and compares it with what is saved now.
     *
     * @param  array<string, mixed>  $room
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>|null null when the room has errors (they are added to the plan)
     */
    private static function planRoom(array $room, ?object $found, int $hotelId, string $type, string $currency, bool $canAddRooms, array &$plan): ?array
    {
        $name = (string) $room['name'];
        $errors = [];
        $prefix = fn (string $message): string => $name.': '.$message;

        if ($type === self::STO && $found === null) {
            $names = DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->orderBy('sort_order')->pluck('name')->all();
            $plan['errors'][] = '"'.$name.'" is not a room of this hotel yet. STO rates go with a room that already has rack rates'
                .($names !== [] ? '. The rooms are: '.implode(', ', $names).'.' : ', and this hotel has no rooms yet. Upload the rack rates first.');

            return null;
        }
        if ($type === self::RACK && $found === null && ! $canAddRooms) {
            $plan['errors'][] = '"'.$name.'" is a new room and your account may not add rooms. Ask an administrator, or use the exact name of an existing room.';

            return null;
        }

        $seasons = array_values(array_map(fn (array $season): array => ['name' => $season['name'], 'dates' => $season['dates']], $room['seasons']));
        $boards = array_values($room['boards']);
        $categories = [];
        foreach ($room['columns'] as $label) {
            $prices = [];
            foreach ($room['seasons'] as $seasonKey => $season) {
                $row = [];
                foreach ($room['boards'] as $boardKey => $board) {
                    $raw = $room['cells'][$seasonKey.'|'.$boardKey][$label] ?? '';
                    $value = self::price($raw);
                    if ($value === false) {
                        $errors[] = $prefix('the price "'.$raw.'" for '.$label.' ('.$season['name'].', '.$board.') is not a number. Write it like 368 or 368.50, without text.');
                        $value = '';
                    }
                    $row[] = $value;
                }
                $prices[] = $row;
            }
            $categories[] = ['label' => $label, 'prices' => $prices];
        }

        $units = $room['units'] !== '' ? $room['units'] : ($found?->units !== null ? (string) $found->units : '');
        $input = [
            'name' => $found !== null ? (string) $found->name : $name,
            'units' => $units,
            'summary' => $found?->summary ?? '',
            'guest_note' => $found?->guest_note ?? '',
            'currency' => $currency,
            'pricing_basis' => $type === self::STO
                ? (string) ($found?->pricing_basis ?? 'per_room')
                : (string) ($room['pricing_basis'] !== '' ? $room['pricing_basis'] : ($found?->pricing_basis ?? 'per_room')),
            'sort_order' => '',
            'seasons' => $seasons,
            'boards' => $boards,
            'categories' => $categories,
        ];

        $parsed = null;
        if ($errors === []) {
            // A price that is not a number is reported above; the rest of the checks wait until it is fixed.
            try {
                $parsed = HotelRoomEditor::parse($input, $hotelId, $found !== null ? (int) $found->id : null);
            } catch (ValidationException $e) {
                foreach ($e->errors()['room'] ?? [] as $message) {
                    $errors[] = $prefix($message);
                }
            }
        }
        if ($errors !== []) {
            array_push($plan['errors'], ...array_values(array_unique($errors)));

            return null;
        }

        $table = $type === self::STO ? self::STO_TABLE : 'hotel_room_rates';
        $old = $found === null ? [] : DB::table($table)->where('category_id', $found->id)->get()->map(fn (object $line): array => (array) $line)->all();
        $grid = self::grid($old, $parsed['rates']);

        $oldCurrencies = array_values(array_unique(array_map(fn (array $line): string => (string) $line['currency'], $old)));
        if ($oldCurrencies !== [] && $oldCurrencies !== [$currency]) {
            $plan['warnings'][] = $name.': the saved prices are in '.implode('/', $oldCurrencies).' and this file saves them in '.$currency.'. Check the currency in the upload form.';
        }
        if ($type === self::STO) {
            self::compareWithRack($name, (int) $found->id, $parsed['rates'], $plan);
        }
        if ($type === self::RACK && $found !== null && $units !== '' && (string) $found->units !== $units) {
            $plan['warnings'][] = $name.': the number of rooms changes from '.($found->units ?? 'not set').' to '.$units.'.';
        }

        return [
            'name' => $parsed['room']['name'],
            'source_name' => $name,
            'action' => $found === null ? 'create' : 'update',
            'category_id' => $found?->id !== null ? (int) $found->id : null,
            'parsed' => $parsed,
            'grid' => $grid,
            'counts' => $grid['counts'],
            'units' => $parsed['room']['units'],
        ];
    }

    /**
     * Warns when an STO price has no rack price to match, or is higher than it (a net rate is normally lower).
     *
     * @param  array<int, array<string, mixed>>  $stoRates
     * @param  array<string, mixed>  $plan
     */
    private static function compareWithRack(string $name, int $categoryId, array $stoRates, array &$plan): void
    {
        $rack = [];
        foreach (DB::table('hotel_room_rates')->where('category_id', $categoryId)->get() as $line) {
            $rack[mb_strtolower($line->season.'|'.$line->board.'|'.$line->occupancy)] = (float) $line->amount;
        }
        $messages = [];
        foreach ($stoRates as $line) {
            $id = mb_strtolower($line['season'].'|'.$line['board'].'|'.$line['occupancy']);
            $label = $line['occupancy'].' ('.$line['season'].', '.$line['board'].')';
            if (! isset($rack[$id])) {
                $messages[] = $name.': the STO price for '.$label.' has no rack price to compare with.';
            } elseif ((float) $line['amount'] > $rack[$id]) {
                $messages[] = $name.': the STO price for '.$label.' ('.self::amountText((float) $line['amount']).') is higher than the rack price ('.self::amountText($rack[$id]).').';
            }
        }
        foreach (array_slice($messages, 0, 8) as $message) {
            $plan['warnings'][] = $message;
        }
        if (count($messages) > 8) {
            $plan['warnings'][] = $name.': '.(count($messages) - 8).' more STO prices have no rack price or are above it.';
        }
    }

    /**
     * A typed price as plain digits, '' when there is none (empty, NA or a dash), or false when it is not a number.
     * Thousands commas are accepted ("1,234.50"); a decimal comma ("12,5") is not, so it is never read wrongly.
     */
    private static function price(string $raw): string|false
    {
        $text = trim(str_ireplace(['US$', 'USD', 'TZS', 'TSH', '$'], '', $raw));
        $text = str_replace(["\u{00A0}", ' '], '', $text);
        if ($text === '' || in_array(strtoupper($text), ['NA', 'N/A', '-', '–', '—'], true)) {
            return '';
        }
        if (! preg_match('/^(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?$/', $text)) {
            return false;
        }

        return str_replace(',', '', $text);
    }

    /** Text without spaces and case, to compare two ways of writing the same dates. */
    private static function compact(string $text): string
    {
        return mb_strtolower((string) preg_replace('/\s+/', '', $text));
    }

    /** "333" for whole amounts and "333.50" otherwise, the way a price is typed. */
    private static function amountText(float $amount): string
    {
        return fmod($amount, 1.0) === 0.0 ? (string) (int) $amount : number_format($amount, 2, '.', '');
    }
}
