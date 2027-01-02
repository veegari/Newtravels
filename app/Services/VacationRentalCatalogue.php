<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Vacation rentals (bnb) are hotel records with a row in vacation_rental_details.
 * Everything here tolerates that table not existing yet, so the site keeps working
 * until the migration has been run.
 */
class VacationRentalCatalogue
{
    public const KINDS = ['Apartment', 'House', 'Villa', 'Cottage', 'Cabin', 'Studio', 'Room in a home', 'Other'];

    private const READY_KEY = 'vacation-rentals.ready';

    /**
     * Whether the details table exists in the connected database. The answer is kept on
     * the application container, so it is looked up once per request and never carried
     * over to the next request or test.
     */
    public static function ready(): bool
    {
        $app = app();
        if (! $app->bound(self::READY_KEY)) {
            $app->instance(self::READY_KEY, Schema::hasTable('vacation_rental_details'));
        }

        return (bool) $app->make(self::READY_KEY);
    }

    /** Forget the remembered table check (used when the table is created while the application runs). */
    public static function forget(): void
    {
        app()->forgetInstance(self::READY_KEY);
    }

    /** Currency name shown for a listing that has none of its own. */
    public static function defaultCurrency(): string
    {
        return Schema::hasTable('currencies')
            ? (string) (DB::table('currencies')->where('status', '1')->where('default', '1')->value('name') ?: 'USD')
            : 'USD';
    }

    /**
     * Price of a stay in the listing's own currency, and the reasons it cannot be booked
     * as asked (guests over the limit, stay shorter or longer than allowed).
     *
     * @return array{nights:int, subtotal:float, cleaning_fee:float, total:float, problems:list<string>}
     */
    public static function quote(object $rental, string $checkin, string $checkout, int $guests): array
    {
        $nights = max(1, (int) CarbonImmutable::parse($checkin)->diffInDays(CarbonImmutable::parse($checkout)));
        $problems = [];
        if ($guests > (int) $rental->max_guests) {
            $problems[] = 'This rental sleeps up to '.(int) $rental->max_guests.' guests.';
        }
        if ($nights < (int) $rental->min_nights) {
            $problems[] = 'The minimum stay is '.(int) $rental->min_nights.' '.((int) $rental->min_nights === 1 ? 'night' : 'nights').'.';
        }
        if ($rental->max_nights !== null && $nights > (int) $rental->max_nights) {
            $problems[] = 'The maximum stay is '.(int) $rental->max_nights.' nights.';
        }
        $subtotal = round((float) $rental->nightly_rate * $nights, 2);

        return [
            'nights' => $nights,
            'subtotal' => $subtotal,
            'cleaning_fee' => (float) $rental->cleaning_fee,
            'total' => round($subtotal + (float) $rental->cleaning_fee, 2),
            'problems' => $problems,
        ];
    }

    /** Hide vacation rentals from a query on the hotels table. */
    public static function withoutRentals(Builder $query): Builder
    {
        if (! self::ready()) {
            return $query;
        }

        return $query->whereNotExists(function (Builder $rental): void {
            $rental->select(DB::raw(1))->from('vacation_rental_details')
                ->whereColumn('vacation_rental_details.hotel_id', 'hotels.id');
        });
    }

    /** Keep only vacation rentals in a query on the hotels table. */
    public static function onlyRentals(Builder $query): Builder
    {
        return $query->whereExists(function (Builder $rental): void {
            $rental->select(DB::raw(1))->from('vacation_rental_details')
                ->whereColumn('vacation_rental_details.hotel_id', 'hotels.id');
        });
    }

    /** Validation rules for the bnb details form. */
    public static function rules(bool $required): array
    {
        $must = $required ? 'required' : 'nullable';

        return [
            'property_kind' => [$must, 'in:'.implode(',', self::KINDS)],
            'nightly_rate' => [$must, 'numeric', 'min:0', 'max:99999999'],
            'cleaning_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'bedrooms' => [$must, 'integer', 'between:0,50'],
            'beds' => ['nullable', 'integer', 'between:0,100'],
            'bathrooms' => [$must, 'integer', 'between:0,50'],
            'max_guests' => [$must, 'integer', 'between:1,100'],
            'min_nights' => [$must, 'integer', 'between:1,365'],
            'max_nights' => ['nullable', 'integer', 'between:1,365', 'gte:min_nights'],
            'house_rules' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public static function details(int $hotelId): ?object
    {
        return self::ready() ? DB::table('vacation_rental_details')->where('hotel_id', $hotelId)->first() : null;
    }

    /** Make a hotel record a vacation rental, or update its rental details. */
    public static function save(int $hotelId, array $data): void
    {
        $now = now();
        $values = [
            'property_kind' => $data['property_kind'],
            'nightly_rate' => $data['nightly_rate'],
            'cleaning_fee' => $data['cleaning_fee'] ?? 0,
            'bedrooms' => $data['bedrooms'],
            'beds' => $data['beds'] ?? max(1, (int) $data['bedrooms']),
            'bathrooms' => $data['bathrooms'],
            'max_guests' => $data['max_guests'],
            'min_nights' => $data['min_nights'] ?? 1,
            'max_nights' => $data['max_nights'] ?? null,
            'house_rules' => $data['house_rules'] ?? null,
            'updated_at' => $now,
        ];

        if (DB::table('vacation_rental_details')->where('hotel_id', $hotelId)->exists()) {
            DB::table('vacation_rental_details')->where('hotel_id', $hotelId)->update($values);
        } else {
            DB::table('vacation_rental_details')->insert($values + ['hotel_id' => $hotelId, 'created_at' => $now]);
        }
    }

    /** Turn a vacation rental back into a regular hotel. Only the details row is removed. */
    public static function remove(int $hotelId): void
    {
        if (self::ready()) {
            DB::table('vacation_rental_details')->where('hotel_id', $hotelId)->delete();
        }
    }

    /**
     * Published rentals that suit the guests, bedrooms and length of stay.
     * Dates only apply the minimum and maximum stay: there is no booking
     * calendar for rentals yet, so availability is confirmed at booking.
     *
     * @return Collection<int, object>
     */
    public static function search(array $criteria): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        $nights = max(1, (int) CarbonImmutable::parse($criteria['checkin'])->diffInDays(CarbonImmutable::parse($criteria['checkout'])));
        $fallbackCurrency = self::defaultCurrency();
        $guests = (int) $criteria['adults'] + (int) ($criteria['children'] ?? 0);
        $bedrooms = (int) ($criteria['bedrooms'] ?? 0);
        $term = '%'.trim($criteria['destination']).'%';

        $rows = DB::table('hotels')
            ->join('vacation_rental_details as rental', 'rental.hotel_id', '=', 'hotels.id')
            ->where('hotels.status', '1')
            ->where(function (Builder $query) use ($term): void {
                $query->where('hotels.location', 'like', $term)
                    ->orWhere('hotels.name', 'like', $term)
                    ->orWhere('hotels.address', 'like', $term)
                    ->orWhereExists(function (Builder $place) use ($term): void {
                        $place->select(DB::raw(1))->from('locations')
                            ->whereColumn('locations.city', 'hotels.location')
                            ->where(function (Builder $match) use ($term): void {
                                $match->where('locations.city', 'like', $term)->orWhere('locations.country', 'like', $term);
                            });
                    });
            })
            ->where('rental.max_guests', '>=', $guests)
            ->when($bedrooms > 0, fn (Builder $query) => $query->where('rental.bedrooms', '>=', $bedrooms))
            ->where('rental.min_nights', '<=', $nights)
            ->where(function (Builder $query) use ($nights): void {
                $query->whereNull('rental.max_nights')->orWhere('rental.max_nights', '>=', $nights);
            })
            ->select(
                'hotels.id', 'hotels.name', 'hotels.img', 'hotels.location', 'hotels.address', 'hotels.currency', 'hotels.featured',
                'rental.property_kind', 'rental.nightly_rate', 'rental.cleaning_fee', 'rental.bedrooms', 'rental.beds',
                'rental.bathrooms', 'rental.max_guests', 'rental.min_nights',
                DB::raw('(select country from locations where locations.city = hotels.location limit 1) as country_name'),
            )
            ->orderByDesc('hotels.featured')->orderBy('rental.nightly_rate')->orderBy('hotels.id')
            ->limit(100)->get();

        // Rentals whose iCal calendar says the dates are taken are left out. A rental without a calendar (or whose
        // calendar could not be read recently) stays in, and its dates are confirmed by hand as before.
        $calendar = AvailabilityFeeds::propertyStatuses($rows->pluck('id')->map(fn ($id): int => (int) $id)->all(), $criteria['checkin'], $criteria['checkout']);

        return $rows
            ->reject(fn (object $row): bool => ($calendar[(int) $row->id] ?? null) === AvailabilityFeeds::UNAVAILABLE)
            ->values()
            ->map(function (object $row) use ($nights, $fallbackCurrency, $calendar): object {
                $row->currency = trim((string) $row->currency) !== '' ? trim((string) $row->currency) : $fallbackCurrency;
                $row->nights = $nights;
                $row->subtotal = round((float) $row->nightly_rate * $nights, 2);
                $row->total = round($row->subtotal + (float) $row->cleaning_fee, 2);
                $row->calendar_checked = ($calendar[(int) $row->id] ?? null) === AvailabilityFeeds::AVAILABLE;

                return $row;
            });
    }

    /** One published rental with its details, amenities and photos, or null. */
    public static function find(int $id): ?object
    {
        if (! self::ready()) {
            return null;
        }

        $rental = DB::table('hotels')
            ->join('vacation_rental_details as rental', 'rental.hotel_id', '=', 'hotels.id')
            ->where('hotels.id', $id)->where('hotels.status', '1')
            ->select('hotels.*', 'rental.property_kind', 'rental.nightly_rate', 'rental.cleaning_fee', 'rental.bedrooms', 'rental.beds',
                'rental.bathrooms', 'rental.max_guests', 'rental.min_nights', 'rental.max_nights', 'rental.house_rules',
                DB::raw('(select country from locations where locations.city = hotels.location limit 1) as country_name'))
            ->first();

        if (! $rental) {
            return null;
        }

        $rental->currency = trim((string) $rental->currency) !== '' ? trim((string) $rental->currency) : self::defaultCurrency();
        $rental->amenity_names = DB::table('hotels_amenties_fk')
            ->join('hotels_settings', 'hotels_settings.id', '=', 'hotels_amenties_fk.amenity_id')
            ->where('hotels_amenties_fk.hotel_id', $id)->where('hotels_settings.setting_type', 'hotel_amenities')
            ->orderBy('hotels_settings.name')->pluck('hotels_settings.name');
        $rental->gallery = DB::table('hotels_images')->where('hotel_id', $id)->orderBy('order')->orderBy('id')->pluck('img');

        return $rental;
    }

    /** Public address of a listing photo, or null when the listing has no real photo. */
    public static function imageUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '' || $path === 'blank.jpg') {
            return null;
        }

        // Older hotel records may contain the public website URL rather than the
        // object key. Convert our own /storage/inventory/... URLs back to the bucket
        // object key so preview cards use the attached Laravel Cloud bucket.
        if (preg_match('#^https?://#i', $path)) {
            $urlHost = strtolower((string) parse_url($path, PHP_URL_HOST));
            $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
            $requestHost = function_exists('request') ? strtolower((string) request()->getHost()) : '';
            $urlPath = ltrim((string) parse_url($path, PHP_URL_PATH), '/');
            if (in_array($urlHost, array_filter([$appHost, $requestHost]), true)
                && str_starts_with($urlPath, 'storage/inventory/')) {
                $path = substr($urlPath, strlen('storage/'));
            } else {
                return $path;
            }
        }

        $path = ltrim($path, '/');
        if (str_starts_with($path, 'storage/inventory/')) {
            $path = substr($path, strlen('storage/'));
        }

        // All inventory/hotel media is served from the attached public bucket.
        return str_starts_with($path, 'inventory/')
            ? Storage::disk('public')->url($path)
            : asset('uploads/'.$path);
    }
}
