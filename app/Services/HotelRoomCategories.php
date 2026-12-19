<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Room categories of hotels that publish a rate sheet: each category has photos and rack rates by
 * season, board plan and number of guests (tables hotel_room_categories, hotel_room_rates and
 * hotel_room_category_images). The rates are shown on the hotel page; they are not used to book.
 */
class HotelRoomCategories
{
    private const READY_KEY = 'umepata.hotel-room-categories.ready';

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
        return preg_match('#^https?://#i', $path) ? $path : asset('storage/'.ltrim($path, '/'));
    }

    /**
     * The categories of one hotel, ready to show.
     *
     * Each category has: id, name, units, summary, guest_note, photos (urls), currency, and boards:
     * a list of board plans, each with its seasons (name and dates) and one row per guest count
     * holding the price for every season ("amounts" is null where that season has no price).
     *
     * @return Collection<int, object>
     */
    public static function forHotel(int $hotelId): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        $categories = DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('id')->get();
        if ($categories->isEmpty()) {
            return collect();
        }

        $ids = $categories->pluck('id');
        $rates = DB::table('hotel_room_rates')->whereIn('category_id', $ids)->get()->groupBy('category_id');
        $photos = DB::table('hotel_room_category_images')->whereIn('category_id', $ids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('category_id');

        return $categories->map(function (object $category) use ($rates, $photos): object {
            $lines = $rates->get($category->id, collect());

            return (object) [
                'id' => (int) $category->id,
                'name' => $category->name,
                'units' => $category->units !== null ? (int) $category->units : null,
                'summary' => $category->summary,
                'guest_note' => $category->guest_note,
                'photos' => $photos->get($category->id, collect())->map(fn (object $photo): string => self::imageUrl($photo->img))->all(),
                'currency' => (string) ($lines->first()->currency ?? 'USD'),
                'boards' => self::boards($lines),
            ];
        })->values();
    }

    /**
     * The categories of one hotel with their photo records (id and stored path), for the admin photo manager.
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

        return $categories->map(function (object $category) use ($photos): object {
            $category->photos = $photos->get($category->id, collect());

            return $category;
        })->values();
    }

    /**
     * The lowest Bed & Breakfast rate of each hotel that has a rate sheet, for "from" prices.
     *
     * @param  array<int, int>  $hotelIds
     * @return array<int, array{amount: float, currency: string}> hotel id => cheapest rate
     */
    public static function fromPrices(array $hotelIds): array
    {
        if ($hotelIds === [] || ! self::ready()) {
            return [];
        }

        $prices = [];
        $rows = DB::table('hotel_room_rates')
            ->join('hotel_room_categories', 'hotel_room_categories.id', '=', 'hotel_room_rates.category_id')
            ->whereIn('hotel_room_categories.hotel_id', $hotelIds)
            ->where('hotel_room_rates.board', 'like', 'Bed & Breakfast%')
            ->groupBy('hotel_room_categories.hotel_id', 'hotel_room_rates.currency')
            ->select('hotel_room_categories.hotel_id', 'hotel_room_rates.currency', DB::raw('min(hotel_room_rates.amount) as lowest'))
            ->get();

        foreach ($rows as $row) {
            $id = (int) $row->hotel_id;
            if (! isset($prices[$id]) || (float) $row->lowest < $prices[$id]['amount']) {
                $prices[$id] = ['amount' => (float) $row->lowest, 'currency' => (string) $row->currency];
            }
        }

        return $prices;
    }

    /**
     * Turn the rate lines of one category into tables: board plan, then one row per guest count with a
     * price for each season (in the order the seasons are listed on the rate sheet).
     *
     * @param  Collection<int, object>  $lines
     * @return array<int, array{name: string, seasons: array<int, array{name: string, dates: ?string}>, rows: array<int, array{label: string, amounts: array<int, ?float>}>}>
     */
    private static function boards(Collection $lines): array
    {
        $boards = [];
        foreach ($lines->groupBy('board') as $board => $boardLines) {
            $seasons = $boardLines->sortBy('season_order')->unique('season')
                ->map(fn (object $line): array => ['name' => $line->season, 'dates' => $line->season_dates])->values()->all();

            $rows = [];
            foreach ($boardLines->sortBy('occupancy_order')->groupBy('occupancy') as $occupancy => $occupancyLines) {
                $amounts = [];
                foreach ($seasons as $season) {
                    $line = $occupancyLines->firstWhere('season', $season['name']);
                    $amounts[] = $line ? (float) $line->amount : null;
                }
                $rows[] = ['label' => (string) $occupancy, 'amounts' => $amounts];
            }

            $boards[] = ['name' => (string) $board, 'seasons' => $seasons, 'rows' => $rows];
        }

        // Bed & Breakfast first, then Half Board, whatever order the rows were stored in.
        usort($boards, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $boards;
    }

    /** "USD 263" or "USD 263.50": whole amounts without decimals. */
    public static function money(float $amount, string $currency): string
    {
        return HouseCatalogue::money($amount, $currency);
    }
}
