<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Room categories of hotels that publish a rate sheet: each category has photos and rack rates by
 * season, board plan and number of guests (tables hotel_room_categories, hotel_room_rates and
 * hotel_room_category_images). The hotel page shows only the prices of the season that applies today
 * (Tanzania time); the rates are shown for information and are not used to book.
 */
class HotelRoomCategories
{
    private const READY_KEY = 'umepata.hotel-room-categories.ready';

    private const TIMEZONE = 'Africa/Dar_es_Salaam';

    /**
     * Whether the three tables exist. Pages must keep working on a database that does not have them yet.
     * The answer is kept in the application container, so it lasts for one request (or one test) only.
     */
    public static function ready(): bool
    {
        $app = app();
        if (! $app->bound(self::READY_KEY)) {
            $app->instance(self::READY_KEY, Schema::hasTable('hotel_room_categories')
                && Schema::hasTable('hotel_room_rates')
                && Schema::hasTable('hotel_room_category_images'));
        }

        return (bool) $app->make(self::READY_KEY);
    }

    /** Forget the remembered table check (used when the tables are created while the application runs). */
    public static function forget(): void
    {
        app()->forgetInstance(self::READY_KEY);
    }

    /** Public address of a category photo. */
    public static function imageUrl(string $path): string
    {
        return VacationRentalCatalogue::imageUrl($path) ?? '';
    }

    /**
     * The categories of one hotel, ready to show, with the prices of the season that applies on $day
     * (today in Tanzania when not given).
     *
     * Each category has: id, name, units, summary, guest_note, photos (urls), currency, boards (the meal
     * plans, in column order), rows (one per guest count: label, and one price per board, null where that
     * meal plan is not offered for it) and opens (for example "1 June" when the hotel is closed on $day:
     * the prices are then those of the season that starts on that date; null while it is open).
     *
     * @return Collection<int, object>
     */
    public static function forHotel(int $hotelId, ?Carbon $day = null): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        $categories = DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('id')->get();
        if ($categories->isEmpty()) {
            return collect();
        }

        $day = self::day($day);
        $ids = $categories->pluck('id');
        $rates = DB::table('hotel_room_rates')->whereIn('category_id', $ids)->get()->groupBy('category_id');
        $photos = DB::table('hotel_room_category_images')->whereIn('category_id', $ids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('category_id');
        $amenities = Schema::hasTable('hotel_room_category_amenities')
            ? DB::table('hotel_room_category_amenities')
                ->join('hotels_settings', 'hotels_settings.id', '=', 'hotel_room_category_amenities.amenity_id')
                ->whereIn('hotel_room_category_amenities.category_id', $ids)
                ->where('hotels_settings.setting_type', 'room_amenities')
                ->orderBy('hotels_settings.name')->get(['hotel_room_category_amenities.category_id', 'hotels_settings.name'])->groupBy('category_id')
            : collect();

        return $categories->map(function (object $category) use ($rates, $photos, $amenities, $day): object {
            $lines = self::sellingLines((int) $category->id, $rates->get($category->id, collect()));
            $season = self::seasonOn($lines, $day);
            $current = $lines->where('season', $season['name']);

            return (object) [
                'id' => (int) $category->id,
                'name' => $category->name,
                'pricing_basis' => in_array((string) ($category->pricing_basis ?? 'per_room'), ['per_room', 'per_person'], true) ? (string) $category->pricing_basis : 'per_room',
                'units' => $category->units !== null ? (int) $category->units : null,
                'summary' => $category->summary,
                'guest_note' => $category->guest_note,
                'main_photos' => $photos->get($category->id, collect())->whereNotNull('occupancy')
                    ->keyBy('occupancy')->map(fn (object $photo): string => self::imageUrl($photo->img))->all(),
                'photos' => $photos->get($category->id, collect())->map(fn (object $photo): string => self::imageUrl($photo->img))->all(),
                'amenities' => $amenities->get($category->id, collect())->pluck('name')->values(),
                'currency' => (string) ($lines->first()->currency ?? 'USD'),
                'boards' => self::boardNames($current),
                'rows' => self::rows($current),
                'opens' => $season['opens']?->format('j F'),
            ];
        })->values();
    }

    /**
     * The categories of one hotel with their photo records (id and stored path) and the currency of their rates,
     * for the admin room editor and photo manager.
     *
     * @return Collection<int, object>
     */
    public static function forAdmin(int $hotelId): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        $categories = DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('id')->get();
        $photos = DB::table('hotel_room_category_images')->whereIn('category_id', $categories->pluck('id'))->orderBy('sort_order')->orderBy('id')->get()->groupBy('category_id');
        $currencies = DB::table('hotel_room_rates')->whereIn('category_id', $categories->pluck('id'))->orderBy('id')->pluck('currency', 'category_id');
        $boards = DB::table('hotel_room_rates')->whereIn('category_id', $categories->pluck('id'))
            ->select('category_id', 'board')->distinct()->get()->groupBy('category_id');
        $hasImportFlag = Schema::hasColumn('hotel_room_categories', 'imported_from_rack_rates');

        return $categories->map(function (object $category) use ($photos, $currencies, $boards, $hasImportFlag): object {
            $category->pricing_basis = in_array((string) ($category->pricing_basis ?? 'per_room'), ['per_room', 'per_person'], true) ? (string) $category->pricing_basis : 'per_room';
            $category->photos = $photos->get($category->id, collect());
            $category->imported_from_rack_rates = $hasImportFlag && (bool) ($category->imported_from_rack_rates ?? false);
            $category->board_plans = $category->imported_from_rack_rates
                ? self::standardBoardPlans($boards->get($category->id, collect())->pluck('board')->all())
                : [];
            $category->amenity_ids = Schema::hasTable('hotel_room_category_amenities')
                ? DB::table('hotel_room_category_amenities')->where('category_id', $category->id)->pluck('amenity_id')->map(fn ($id) => (int) $id)->all()
                : [];
            $category->currency = $currencies->get($category->id);

            return $category;
        })->values();
    }

    /**
     * Admin profit calculator: compare the current-season STO and rack rate for every
     * meal-plan/occupancy combination, with one saved markup amount per room category.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function profitCalculatorForAdmin(int $hotelId, ?Carbon $day = null): array
    {
        if (! self::ready() || ! Schema::hasTable(HotelRateImport::STO_TABLE)
            || ! Schema::hasTable('hotel_room_category_profit_markups')) {
            return [];
        }

        $day = self::day($day);
        $result = [];
        $categories = DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('id')->get();
        foreach ($categories as $category) {
            $rack = DB::table('hotel_room_rates')->where('category_id', $category->id)->orderBy('season_order')->orderBy('occupancy_order')->get();
            $sto = DB::table(HotelRateImport::STO_TABLE)->where('category_id', $category->id)->orderBy('season_order')->orderBy('occupancy_order')->get();
            $season = self::seasonOn($rack->isNotEmpty() ? $rack : $sto, $day);
            $seasonName = $season['name'];
            $rackCurrent = $rack->where('season', $seasonName);
            $stoCurrent = $sto->where('season', $seasonName);
            $keys = [];
            foreach ([$rackCurrent, $stoCurrent] as $lines) {
                foreach ($lines as $line) {
                    $key = mb_strtolower((string) $line->board).'|'.mb_strtolower((string) $line->occupancy);
                    $keys[$key] ??= ['board' => (string) $line->board, 'occupancy' => (string) $line->occupancy];
                }
            }
            $rows = [];
            foreach ($keys as $key => $labels) {
                $rackLine = $rackCurrent->first(fn (object $line): bool =>
                    mb_strtolower((string) $line->board).'|'.mb_strtolower((string) $line->occupancy) === $key);
                $stoLine = $stoCurrent->first(fn (object $line): bool =>
                    mb_strtolower((string) $line->board).'|'.mb_strtolower((string) $line->occupancy) === $key);
                $rackAmount = $rackLine ? (float) $rackLine->amount : null;
                $stoAmount = $stoLine ? (float) $stoLine->amount : null;
                $rows[] = $labels + [
                    'rack' => $rackAmount,
                    'sto' => $stoAmount,
                    'difference' => $rackAmount !== null && $stoAmount !== null ? round($rackAmount - $stoAmount, 2) : null,
                ];
            }
            $markup = (float) (DB::table('hotel_room_category_profit_markups')->where('category_id', $category->id)->value('markup_amount') ?? 0);
            $result[] = [
                'id' => (int) $category->id,
                'name' => (string) $category->name,
                'season' => $seasonName,
                'opens' => $season['opens']?->format('j F'),
                'currency' => (string) ($stoCurrent->first()->currency ?? $rackCurrent->first()->currency ?? 'USD'),
                'pricing_basis' => (string) ($category->pricing_basis ?? 'per_room'),
                'has_sto' => $stoCurrent->isNotEmpty(),
                'markup' => $markup,
                'rows' => $rows,
            ];
        }

        return $result;
    }

    /**
     * Use STO as the customer-facing base when a category has STO rates. Add the saved
     * category markup to each rate line; categories without STO retain their rack rates.
     */
    private static function sellingLines(int $categoryId, Collection $rackLines): Collection
    {
        if (! Schema::hasTable(HotelRateImport::STO_TABLE)) {
            return $rackLines;
        }
        $stoLines = DB::table(HotelRateImport::STO_TABLE)->where('category_id', $categoryId)
            ->orderBy('season_order')->orderBy('occupancy_order')->get();
        if ($stoLines->isEmpty()) {
            return $rackLines;
        }
        $markup = (float) (Schema::hasTable('hotel_room_category_profit_markups')
            ? DB::table('hotel_room_category_profit_markups')->where('category_id', $categoryId)->value('markup_amount')
            : 0);
        return $stoLines->map(function (object $line) use ($markup): object {
            $line->amount = round((float) $line->amount + $markup, 2);
            return $line;
        });
    }

    /**
     * Standard meal-plan flags derived from the actual imported rack-rate board names.
     *
     * @param array<int, string|null> $boards
     * @return array<string, bool>
     */
    public static function standardBoardPlans(array $boards): array
    {
        $normalise = static fn (string $value): string => preg_replace('/[^a-z]/', '', strtolower($value));
        $values = array_map($normalise, array_filter($boards, 'is_string'));

        return [
            'Bed and Breakfast' => (bool) array_intersect($values, ['bedandbreakfast', 'bb', 'breakfast']),
            'Half Board' => (bool) array_intersect($values, ['halfboard', 'hb']),
            'Full Board' => (bool) array_intersect($values, ['fullboard', 'fb']),
        ];
    }

    /**
     * The lowest available current-season rate of each hotel that has a rate sheet, for "from" prices:
     * the cheapest room/occupancy across its meal plans.
     *
     * @param  array<int, int>  $hotelIds
     * @return array<int, array{amount: float, currency: string}> hotel id => cheapest price
     */
    public static function fromPrices(array $hotelIds, ?Carbon $day = null): array
    {
        if ($hotelIds === [] || ! self::ready()) {
            return [];
        }

        $day = self::day($day);
        $rows = DB::table('hotel_room_rates')
            ->join('hotel_room_categories', 'hotel_room_categories.id', '=', 'hotel_room_rates.category_id')
            ->whereIn('hotel_room_categories.hotel_id', $hotelIds)
            ->select(
                'hotel_room_categories.hotel_id',
                'hotel_room_rates.category_id',
                'hotel_room_rates.season',
                'hotel_room_rates.season_order',
                'hotel_room_rates.season_ranges',
                'hotel_room_rates.amount',
                'hotel_room_rates.currency',
                'hotel_room_rates.occupancy',
                'hotel_room_categories.pricing_basis'
            )
            ->get();

        $prices = [];
        foreach ($rows->groupBy('category_id') as $lines) {
            $hotelId = (int) $lines->first()->hotel_id;
            $pricingBasis = (string) ($lines->first()->pricing_basis ?? 'per_room');
            $lines = self::sellingLines((int) $lines->first()->category_id, $lines);
            // STO rows are keyed by category, so carry the hotel and pricing basis from its rack rows.
            foreach ($lines as $line) {
                $line->hotel_id = $hotelId;
                $line->pricing_basis = $pricingBasis;
            }
            $season = self::seasonOn($lines, $day);
            foreach ($lines->where('season', $season['name']) as $line) {
                $id = (int) $line->hotel_id;
                $amount = (float) $line->amount;
                if (($line->pricing_basis ?? 'per_room') === 'per_person') {
                    $occupancy = \App\Support\RoomOccupancy::parse((string) $line->occupancy);
                    $amount *= max(1, (int) $occupancy['adults'] + (int) $occupancy['children']);
                }
                if (! isset($prices[$id]) || $amount < $prices[$id]['amount']) {
                    $prices[$id] = ['amount' => $amount, 'currency' => (string) $line->currency, 'basis' => ($line->pricing_basis ?? 'per_room') === 'per_person' ? 'per_person' : 'per_room'];
                }
            }
        }

        return $prices;
    }

    /** The day prices are looked up for: the given day, or today in Tanzania. */
    private static function day(?Carbon $day): Carbon
    {
        return ($day ?? Carbon::now(self::TIMEZONE))->copy()->startOfDay();
    }

    /**
     * The season that applies on a day, from the rate lines of one category (season, season_order, season_ranges).
     *
     * "name" is the season whose dates include the day. When the hotel is closed that day, it is the season that
     * starts next and "opens" is the date it starts. A season with no dates saved applies all year. "name" is null
     * when there are no rates at all.
     *
     * @param  Collection<int, object>  $lines
     * @return array{name: ?string, opens: ?Carbon}
     */
    private static function seasonOn(Collection $lines, Carbon $day): array
    {
        $seasons = $lines->sortBy('season_order')->unique('season');
        $key = $day->month * 100 + $day->day;

        foreach ($seasons as $line) {
            $ranges = self::ranges($line->season_ranges ?? null);
            if ($ranges === []) {
                return ['name' => $line->season, 'opens' => null];
            }
            foreach ($ranges as [$from, $to]) {
                if ($key >= $from && $key <= $to) {
                    return ['name' => $line->season, 'opens' => null];
                }
            }
        }

        // Closed today: the season that starts next, this year or the next.
        $opens = null;
        $name = null;
        foreach ($seasons as $line) {
            foreach (self::ranges($line->season_ranges ?? null) as [$from]) {
                $start = Carbon::create($day->year, intdiv($from, 100), $from % 100, 0, 0, 0, self::TIMEZONE);
                if ($start->lt($day)) {
                    $start = $start->addYear();
                }
                if ($opens === null || $start->lt($opens)) {
                    [$opens, $name] = [$start, $line->season];
                }
            }
        }

        return ['name' => $name, 'opens' => $opens];
    }

    /**
     * "01-01/02-29,07-01/08-31" as [[101, 229], [701, 831]]: month * 100 + day, so days compare as numbers.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    private static function ranges(?string $text): array
    {
        $ranges = [];
        foreach (explode(',', (string) $text) as $part) {
            if (preg_match('#^\s*(\d{2})-(\d{2})/(\d{2})-(\d{2})\s*$#', $part, $m)) {
                $ranges[] = [(int) $m[1] * 100 + (int) $m[2], (int) $m[3] * 100 + (int) $m[4]];
            }
        }

        return $ranges;
    }

    /**
     * The meal plans of the lines of one season, Bed & Breakfast first and then Half Board, whatever
     * order the rows were stored in.
     *
     * @param  Collection<int, object>  $lines
     * @return array<int, string>
     */
    private static function boardNames(Collection $lines): array
    {
        $names = $lines->pluck('board')->unique()->map(fn ($name): string => (string) $name)->all();
        sort($names, SORT_STRING);

        return array_values($names);
    }

    /**
     * One row per guest count (in the order of the rate sheet) with the price for each meal plan.
     *
     * @param  Collection<int, object>  $lines
     * @return array<int, array{label: string, amounts: array<int, ?float>}>
     */
    private static function rows(Collection $lines): array
    {
        $boards = self::boardNames($lines);
        $rows = [];
        foreach ($lines->sortBy('occupancy_order')->groupBy('occupancy') as $occupancy => $occupancyLines) {
            $amounts = [];
            foreach ($boards as $board) {
                $line = $occupancyLines->firstWhere('board', $board);
                $amounts[] = $line ? (float) $line->amount : null;
            }
            $rows[] = ['label' => (string) $occupancy, 'amounts' => $amounts];
        }

        return $rows;
    }

    /** "USD 263" or "USD 263.50": whole amounts without decimals. */
    public static function money(float $amount, string $currency): string
    {
        return HouseCatalogue::money($amount, $currency);
    }
}
