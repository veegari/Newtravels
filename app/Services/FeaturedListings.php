<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Featured listings for the module pages (Houses, Hotels, Vacation Rentals, Tours).
 *
 * Every method returns plain "cards" (title, place, photo, facts, price, link) so one card
 * layout serves every module. Houses, hotels and vacation rentals are grouped by city, in
 * the order of CITIES; featured listings in any other city come last, under "More destinations".
 * "Featured" is the Featured switch set to Yes in the admin (stored as 1).
 */
class FeaturedListings
{
    public const CITIES = ['Arusha', 'Dar es Salaam', 'Mwanza', 'Dodoma', 'Tanga'];

    public const OTHER = 'More destinations';

    private const PER_CITY = 12;

    /** @return array<string, Collection<int, object>> city => cards (empty cities are left out) */
    public static function houses(): array
    {
        if (! HouseCatalogue::ready()) {
            return [];
        }

        $rows = DB::table('houses')->where('status', 'published')->where('featured', true)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();

        return self::group($rows, 'city', function (object $house): object {
            $rooms = (int) $house->bedrooms;
            $facts = [$rooms === 0 ? 'Studio' : $rooms.($rooms === 1 ? ' bedroom' : ' bedrooms'), (int) $house->bathrooms.((int) $house->bathrooms === 1 ? ' bath' : ' baths')];
            if ((float) $house->floor_area_sqm > 0) {
                $facts[] = number_format((float) $house->floor_area_sqm).' m²';
            }

            return self::card([
                'url' => route('travel.detail', ['houses', $house->id]),
                'image' => HouseCatalogue::imageUrl($house->cover_image),
                'badge' => $house->purpose === 'sale' ? 'For sale' : 'For rent',
                'badge_tone' => $house->purpose === 'sale' ? 'sale' : 'rent',
                'kind' => $house->property_type,
                'title' => $house->title,
                'place' => implode(', ', array_filter([$house->area, $house->city])),
                'facts' => $facts,
                'price' => HouseCatalogue::money($house->price, $house->currency),
                'price_note' => $house->purpose === 'rent' ? 'per month' : null,
                'link_label' => 'View house',
            ]);
        });
    }

    /** @return array<string, Collection<int, object>> */
    public static function hotels(): array
    {
        if (! Schema::hasTable('hotels')) {
            return [];
        }

        $rows = VacationRentalCatalogue::withoutRentals(DB::table('hotels')->where('hotels.status', '1')->where('hotels.featured', '1'))
            ->select('hotels.id', 'hotels.name', 'hotels.img', 'hotels.stars', 'hotels.location',
                self::country())
            ->orderBy('hotels.hotel_order')->orderBy('hotels.id')->limit(200)->get();

        return self::group($rows, 'location', function (object $hotel): object {
            $stars = min(5, max(0, (int) $hotel->stars));

            return self::card([
                'url' => route('travel.detail', ['hotels', $hotel->id]),
                'image' => VacationRentalCatalogue::imageUrl($hotel->img) ?? asset('assets/img/hotel.jpg'),
                'kind' => 'Hotel',
                'title' => $hotel->name,
                'place' => implode(', ', array_filter([$hotel->location, $hotel->country_name])),
                'rating' => $stars,
                'link_label' => 'View rooms',
            ]);
        });
    }

    /** @return array<string, Collection<int, object>> */
    public static function vacationRentals(): array
    {
        if (! Schema::hasTable('hotels') || ! VacationRentalCatalogue::ready()) {
            return [];
        }

        $fallback = VacationRentalCatalogue::defaultCurrency();
        $rows = DB::table('hotels')
            ->join('vacation_rental_details as rental', 'rental.hotel_id', '=', 'hotels.id')
            ->where('hotels.status', '1')->where('hotels.featured', '1')
            ->select('hotels.id', 'hotels.name', 'hotels.img', 'hotels.location', 'hotels.currency',
                'rental.property_kind', 'rental.nightly_rate', 'rental.bedrooms', 'rental.max_guests',
                self::country())
            ->orderBy('hotels.hotel_order')->orderBy('hotels.id')->limit(200)->get();

        return self::group($rows, 'location', function (object $rental) use ($fallback): object {
            $currency = trim((string) $rental->currency) !== '' ? trim((string) $rental->currency) : $fallback;
            $rooms = (int) $rental->bedrooms;

            return self::card([
                'url' => route('travel.detail', ['vacation-rentals', $rental->id]),
                'image' => VacationRentalCatalogue::imageUrl($rental->img),
                'kind' => $rental->property_kind,
                'title' => $rental->name,
                'place' => implode(', ', array_filter([$rental->location, $rental->country_name])),
                'facts' => [$rooms === 0 ? 'Studio' : $rooms.($rooms === 1 ? ' bedroom' : ' bedrooms'), 'Up to '.(int) $rental->max_guests.' guests'],
                'price' => 'From '.HouseCatalogue::money($rental->nightly_rate, $currency),
                'price_note' => 'per night',
                'link_label' => 'View rental',
            ]);
        });
    }

    /** @return Collection<int, object> All featured tours, one list (tours are not grouped by city). */
    public static function tours(): Collection
    {
        if (! Schema::hasTable('tours')) {
            return collect();
        }

        $fallback = VacationRentalCatalogue::defaultCurrency();

        return DB::table('tours')->where('status', '1')->where('tour_status', 'Yes')->where('featured', '1')
            ->select('id', 'name', 'img', 'location', 'tour_days', 'tour_adult_price', 'currency')
            ->orderBy('tour_order')->orderBy('id')->limit(48)->get()
            ->map(function (object $tour) use ($fallback): object {
                $days = (int) $tour->tour_days;
                $currency = trim((string) $tour->currency) !== '' ? trim((string) $tour->currency) : $fallback;

                return self::card([
                    'url' => route('travel.detail', ['tours', $tour->id]),
                    'image' => VacationRentalCatalogue::imageUrl($tour->img) ?? asset('assets/img/hotel.jpg'),
                    'kind' => 'Tour',
                    'title' => $tour->name,
                    'place' => $tour->location ?: 'Explore Tanzania',
                    'facts' => $days > 0 ? [$days.($days === 1 ? ' day' : ' days')] : [],
                    'price' => (float) $tour->tour_adult_price > 0 ? 'From '.HouseCatalogue::money($tour->tour_adult_price, $currency) : null,
                    'price_note' => (float) $tour->tour_adult_price > 0 ? 'per adult' : null,
                    'link_label' => 'View tour',
                ]);
            })->values();
    }

    /**
     * Group rows into the five cities (case-insensitive), keeping the order of CITIES.
     * Anything in another city goes in a last group, so a featured listing is never lost.
     *
     * @param  Collection<int, object>  $rows
     * @return array<string, Collection<int, object>>
     */
    private static function group(Collection $rows, string $cityField, callable $toCard): array
    {
        $byCity = [];
        foreach (self::CITIES as $city) {
            $byCity[$city] = collect();
        }
        $byCity[self::OTHER] = collect();

        foreach ($rows as $row) {
            $key = self::OTHER;
            foreach (self::CITIES as $city) {
                if (mb_strtolower(trim((string) $row->{$cityField})) === mb_strtolower($city)) {
                    $key = $city;
                    break;
                }
            }
            if ($byCity[$key]->count() < self::PER_CITY) {
                $byCity[$key]->push($toCard($row));
            }
        }

        return array_filter($byCity, fn (Collection $cards): bool => $cards->isNotEmpty());
    }

    /** The country of a listing's city, or an empty value when the locations table is missing. */
    private static function country(): \Illuminate\Contracts\Database\Query\Expression
    {
        return Schema::hasTable('locations')
            ? DB::raw('(select country from locations where locations.city = hotels.location limit 1) as country_name')
            : DB::raw('null as country_name');
    }

    private static function card(array $values): object
    {
        return (object) ($values + [
            'image' => null, 'badge' => null, 'badge_tone' => null, 'kind' => '', 'title' => '', 'place' => '', 'facts' => [],
            'price' => null, 'price_note' => null, 'rating' => 0, 'link_label' => 'View',
        ]);
    }
}
