<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Houses for rent and for sale. Everything here tolerates the houses tables not
 * existing yet, so the site keeps working until the migration has been run.
 */
class HouseCatalogue
{
    public const PURPOSES = ['rent' => 'For rent', 'sale' => 'For sale'];

    public const KINDS = ['House', 'Apartment', 'Townhouse', 'Villa', 'Bungalow', 'Duplex', 'Studio', 'Other'];

    public const FURNISHING = ['unfurnished' => 'Unfurnished', 'semi' => 'Semi-furnished', 'furnished' => 'Furnished'];

    public const STATUSES = ['draft' => 'Draft (not shown)', 'published' => 'Published', 'closed' => 'Rented or sold (not shown)'];

    public const FEATURES = [
        'Air conditioning', 'Parking', 'Garden', 'Fenced compound', 'Gated community', 'Security guard', 'CCTV',
        'Swimming pool', 'Generator or solar backup', 'Borehole or water tank', 'Fitted kitchen', 'Balcony',
        'Servant quarters', 'Internet ready', 'Pets allowed',
    ];

    private const READY_KEY = 'houses.ready';

    /**
     * Whether the houses tables exist in the connected database. The answer is kept on
     * the application container, so it is looked up once per request and never carried
     * over to the next request or test.
     */
    public static function ready(): bool
    {
        $app = app();
        if (! $app->bound(self::READY_KEY)) {
            $app->instance(self::READY_KEY, Schema::hasTable('houses') && Schema::hasTable('house_images'));
        }

        return (bool) $app->make(self::READY_KEY);
    }

    /** Forget the remembered table check (used when the tables are created while the application runs). */
    public static function forget(): void
    {
        app()->forgetInstance(self::READY_KEY);
    }

    /** Public contact details for enquiries (configured in config/umepata.php). */
    public static function contact(): array
    {
        return [
            'phone' => trim((string) config('umepata.contact.phone')),
            'email' => trim((string) config('umepata.contact.email')),
        ];
    }

    /** "TZS 1,500,000", with cents only when the price has them. */
    public static function money(float|int|string $amount, string $currency): string
    {
        $amount = (float) $amount;

        return trim($currency).' '.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    }

    /** Validation rules for the admin house form. */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'purpose' => ['required', Rule::in(array_keys(self::PURPOSES))],
            'property_type' => ['required', Rule::in(self::KINDS)],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999999999'],
            'currency' => ['required', 'in:TZS,USD'],
            'bedrooms' => ['required', 'integer', 'between:0,50'],
            'bathrooms' => ['required', 'integer', 'between:0,50'],
            'parking_spaces' => ['nullable', 'integer', 'between:0,100'],
            'floor_area_sqm' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'plot_area_sqm' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'furnishing' => ['nullable', Rule::in(array_keys(self::FURNISHING))],
            'title_status' => ['nullable', 'string', 'max:80'],
            'available_from' => ['nullable', 'date_format:Y-m-d'],
            'city' => ['required', 'string', 'max:100'],
            'area' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', Rule::in(self::FEATURES)],
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'featured' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array', 'max:12'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /** Columns of a house row built from validated admin input. */
    public static function row(array $data): array
    {
        return [
            'title' => trim($data['title']),
            'purpose' => $data['purpose'],
            'property_type' => $data['property_type'],
            'price' => $data['price'],
            'currency' => $data['currency'],
            'bedrooms' => $data['bedrooms'],
            'bathrooms' => $data['bathrooms'],
            'parking_spaces' => $data['parking_spaces'] ?? 0,
            'floor_area_sqm' => $data['floor_area_sqm'] ?? null,
            'plot_area_sqm' => $data['plot_area_sqm'] ?? null,
            'furnishing' => $data['purpose'] === 'rent' ? ($data['furnishing'] ?? null) : null,
            'title_status' => $data['purpose'] === 'sale' ? ($data['title_status'] ?? null) : null,
            'available_from' => $data['available_from'] ?? null,
            'city' => trim($data['city']),
            'area' => $data['area'] ?? null,
            'address' => $data['address'] ?? null,
            'description' => $data['description'] ?? null,
            'features' => json_encode(array_values($data['features'] ?? []), JSON_UNESCAPED_UNICODE),
            'status' => $data['status'],
            'featured' => (bool) ($data['featured'] ?? false),
        ];
    }

    /** @return list<string> */
    public static function featureList(?string $json): array
    {
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /**
     * Published houses that match the search. Every filter is optional except the purpose.
     *
     * @return Collection<int, object>
     */
    public static function search(array $criteria): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        $term = trim((string) ($criteria['destination'] ?? ''));
        $bedrooms = (int) ($criteria['bedrooms'] ?? 0);

        return DB::table('houses')
            ->where('status', 'published')
            ->where('purpose', $criteria['purpose'])
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.$term.'%';
                $query->where(function (Builder $match) use ($like): void {
                    $match->where('city', 'like', $like)->orWhere('area', 'like', $like)
                        ->orWhere('address', 'like', $like)->orWhere('title', 'like', $like);
                });
            })
            ->when(filled($criteria['property_type'] ?? null), fn (Builder $query) => $query->where('property_type', $criteria['property_type']))
            ->when($bedrooms > 0, fn (Builder $query) => $query->where('bedrooms', '>=', $bedrooms))
            ->when(filled($criteria['min_price'] ?? null), fn (Builder $query) => $query->where('price', '>=', $criteria['min_price']))
            ->when(filled($criteria['max_price'] ?? null), fn (Builder $query) => $query->where('price', '<=', $criteria['max_price']))
            ->orderByDesc('featured')->orderByDesc('created_at')->orderByDesc('id')
            ->limit(100)->get();
    }

    /** One published house with its photos, or null. */
    public static function find(int $id): ?object
    {
        if (! self::ready()) {
            return null;
        }

        $house = DB::table('houses')->where('id', $id)->where('status', 'published')->first();
        if (! $house) {
            return null;
        }
        $house->feature_names = self::featureList($house->features);
        $house->photos = DB::table('house_images')->where('house_id', $id)->orderBy('sort_order')->orderBy('id')->pluck('path');

        return $house;
    }

    /** A few other published houses with the same purpose, preferring the same city. */
    public static function similar(object $house, int $limit = 3): Collection
    {
        return DB::table('houses')->where('status', 'published')->where('purpose', $house->purpose)->where('id', '!=', $house->id)
            ->orderByRaw('case when city = ? then 0 else 1 end', [$house->city])
            ->orderByDesc('featured')->orderByDesc('id')->limit($limit)->get();
    }

    /** Public address of a stored photo, or null when there is none. */
    public static function imageUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        return preg_match('#^https?://#i', $path) ? $path : \Illuminate\Support\Facades\Storage::disk('public')->url(ltrim($path, '/'));
    }
}
