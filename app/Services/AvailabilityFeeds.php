<?php

namespace App\Services;

use App\Support\ICalParser;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

/**
 * iCal calendar links that tell the site which nights a hotel, a hotel room category or a
 * vacation rental is already taken. They are used only to CHECK availability: prices, bookings
 * and confirmation all stay on Umepata, and the team still confirms every request.
 *
 * Rules:
 *  - A calendar for the whole property (room_category_id 0): any event on a night makes the
 *    whole property unavailable for that night.
 *  - A calendar for a room category: each event counts as one room taken. The category is
 *    unavailable on a night when no rooms are left (its number of rooms, 1 when not set).
 *  - A calendar that could not be read for more than MAX_AGE_HOURS is not trusted. Then the
 *    answer is "unknown", which never blocks a guest: the team confirms by hand as before.
 *
 * Everything tolerates the availability_feeds table not existing yet.
 */
class AvailabilityFeeds
{
    public const AVAILABLE = 'available';

    public const UNAVAILABLE = 'unavailable';

    public const UNKNOWN = 'unknown';

    /** A calendar last read successfully longer ago than this is not trusted. */
    public const MAX_AGE_HOURS = 24;

    /** A page that needs a calendar older than this reads it again first. */
    public const PAGE_REFRESH_MINUTES = 10;

    private const READY_KEY = 'availability-feeds.ready';

    private const MAX_BYTES = 2_000_000;

    /**
     * Looks up the addresses a host name points to. Tests replace it so no real DNS is needed.
     *
     * @var (Closure(string): list<string>)|null
     */
    public static ?Closure $hostResolver = null;

    public static function ready(): bool
    {
        $app = app();
        if (! $app->bound(self::READY_KEY)) {
            $app->instance(self::READY_KEY, Schema::hasTable('availability_feeds'));
        }

        return (bool) $app->make(self::READY_KEY);
    }

    /** Forget the remembered table check (used when the table is created while the application runs). */
    public static function forget(): void
    {
        app()->forgetInstance(self::READY_KEY);
    }

    // ---------------------------------------------------------------- checking a stay

    /**
     * Whether the calendar(s) of a property, and of one room category when given, say the stay is free.
     *
     * @param  bool  $refreshStale  read calendars not read in the last few minutes again first (one guest, one property)
     * @return string AVAILABLE, UNAVAILABLE or UNKNOWN
     */
    public static function check(int $hotelId, string $checkin, string $checkout, ?int $categoryId = null, int $rooms = 1, bool $refreshStale = false): string
    {
        if (! self::ready()) {
            return self::UNKNOWN;
        }

        $ids = [0];
        if ($categoryId !== null && $categoryId > 0) {
            $ids[] = $categoryId;
        }
        $feeds = DB::table('availability_feeds')->where('hotel_id', $hotelId)->where('enabled', true)
            ->whereIn('room_category_id', $ids)->get();

        $units = null;
        $trusted = 0;
        foreach ($feeds as $feed) {
            if ($refreshStale && self::olderThan($feed->last_checked_at, self::PAGE_REFRESH_MINUTES)) {
                self::refresh($feed);
                $feed = DB::table('availability_feeds')->where('id', $feed->id)->first() ?? $feed;
            }
            if (! self::isFresh($feed)) {
                continue;
            }
            $trusted++;
            $ranges = self::ranges($feed);

            if ((int) $feed->room_category_id === 0) {
                if (self::overlapping($ranges, $checkin, $checkout) !== []) {
                    return self::UNAVAILABLE;
                }

                continue;
            }

            $units ??= max(1, (int) (DB::table('hotel_room_categories')->where('id', $feed->room_category_id)->value('units') ?: 1));
            $busiest = max(self::nightCounts($ranges, $checkin, $checkout) ?: [0]);
            if ($units - $busiest < max(1, $rooms)) {
                return self::UNAVAILABLE;
            }
        }

        return $trusted > 0 ? self::AVAILABLE : self::UNKNOWN;
    }

    /**
     * For a search: the answer of each property's whole-property calendar, for the properties that have a
     * trusted one. Properties without a trusted calendar are left out (their availability is unknown).
     *
     * @param  list<int>  $hotelIds
     * @return array<int, string> hotel id => AVAILABLE or UNAVAILABLE
     */
    public static function propertyStatuses(array $hotelIds, string $checkin, string $checkout): array
    {
        if ($hotelIds === [] || ! self::ready()) {
            return [];
        }

        $statuses = [];
        $feeds = DB::table('availability_feeds')->whereIn('hotel_id', $hotelIds)
            ->where('room_category_id', 0)->where('enabled', true)->get();
        foreach ($feeds as $feed) {
            if (self::isFresh($feed)) {
                $statuses[(int) $feed->hotel_id] = self::overlapping(self::ranges($feed), $checkin, $checkout) === []
                    ? self::AVAILABLE : self::UNAVAILABLE;
            }
        }

        return $statuses;
    }

    // ---------------------------------------------------------------- saving and reading calendars

    /**
     * Check an address (by reading it) and save it for a property or one of its room categories.
     * Nothing is saved when the address cannot be read as an iCal calendar.
     *
     * @throws InvalidArgumentException with a message that is safe to show to staff
     */
    public static function save(int $hotelId, int $categoryId, string $url): void
    {
        if (! self::ready()) {
            throw new InvalidArgumentException('Availability calendars are not set up on this site yet.');
        }
        if (! DB::table('hotels')->where('id', $hotelId)->exists()) {
            throw new InvalidArgumentException('This listing does not exist.');
        }
        if ($categoryId > 0 && ! DB::table('hotel_room_categories')->where('id', $categoryId)->where('hotel_id', $hotelId)->exists()) {
            throw new InvalidArgumentException('This room category does not belong to this hotel.');
        }

        $url = self::normalizeUrl($url);
        $parsed = ICalParser::nights(self::fetch($url));
        $now = now();
        $values = [
            'url' => Crypt::encryptString($url),
            'enabled' => true,
            'ranges' => json_encode($parsed['ranges']),
            'events_count' => $parsed['events'],
            'last_checked_at' => $now,
            'last_success_at' => $now,
            'last_error' => null,
            'notice' => $parsed['notice'],
            'updated_at' => $now,
        ];

        $existing = DB::table('availability_feeds')->where('hotel_id', $hotelId)->where('room_category_id', $categoryId);
        if ($existing->exists()) {
            $existing->update($values);
        } else {
            DB::table('availability_feeds')->insert($values + ['hotel_id' => $hotelId, 'room_category_id' => $categoryId, 'created_at' => $now]);
        }
    }

    /** Read one saved calendar again. Returns the problem in words, or null when it worked. */
    public static function refresh(object $feed): ?string
    {
        $now = now();
        try {
            $url = Crypt::decryptString((string) $feed->url);
            $parsed = ICalParser::nights(self::fetch(self::normalizeUrl($url)));
            DB::table('availability_feeds')->where('id', $feed->id)->update([
                'ranges' => json_encode($parsed['ranges']),
                'events_count' => $parsed['events'],
                'last_checked_at' => $now,
                'last_success_at' => $now,
                'last_error' => null,
                'notice' => $parsed['notice'],
                'updated_at' => $now,
            ]);

            return null;
        } catch (InvalidArgumentException|DecryptException $exception) {
            $problem = $exception instanceof DecryptException
                ? 'The saved calendar address can no longer be read. Paste it again.'
                : $exception->getMessage();
        } catch (Throwable $exception) {
            // The message of a network error contains the calendar address, which may hold a secret: log only the kind.
            Log::warning('Availability calendar could not be read.', ['feed_id' => $feed->id, 'kind' => $exception::class]);
            $problem = 'Something went wrong while reading the calendar.';
        }

        DB::table('availability_feeds')->where('id', $feed->id)->update([
            'last_checked_at' => $now,
            'last_error' => mb_substr($problem, 0, 250),
            'updated_at' => $now,
        ]);

        return $problem;
    }

    /**
     * Read again every enabled calendar that was last read more than $minutes ago, oldest first.
     *
     * @return array{checked: int, updated: int, failed: int}
     */
    public static function refreshStale(int $minutes = 10, int $limit = 50): array
    {
        $result = ['checked' => 0, 'updated' => 0, 'failed' => 0];
        if (! self::ready()) {
            return $result;
        }

        $feeds = DB::table('availability_feeds')->where('enabled', true)
            ->where(function ($query) use ($minutes): void {
                $query->whereNull('last_checked_at')->orWhere('last_checked_at', '<', now()->subMinutes($minutes));
            })
            ->orderByRaw('last_checked_at is not null')->orderBy('last_checked_at')->limit(max(1, $limit))->get();

        foreach ($feeds as $feed) {
            $result['checked']++;
            self::refresh($feed) === null ? $result['updated']++ : $result['failed']++;
        }

        return $result;
    }

    public static function remove(int $hotelId, int $feedId): void
    {
        if (self::ready()) {
            DB::table('availability_feeds')->where('hotel_id', $hotelId)->where('id', $feedId)->delete();
        }
    }

    /** The saved calendar of a property, or null. */
    public static function find(int $hotelId, int $feedId): ?object
    {
        return self::ready()
            ? DB::table('availability_feeds')->where('hotel_id', $hotelId)->where('id', $feedId)->first()
            : null;
    }

    /**
     * What the admin page shows: the calendars of one property keyed by room category id (0 = whole property).
     * The calendar address itself is never shown, only the site it lives on.
     *
     * @return Collection<int, object>
     */
    public static function forAdmin(int $hotelId): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        return DB::table('availability_feeds')->where('hotel_id', $hotelId)->get()->keyBy('room_category_id')->map(function (object $feed): object {
            try {
                $feed->host = (string) parse_url(Crypt::decryptString((string) $feed->url), PHP_URL_HOST);
            } catch (Throwable) {
                $feed->host = '';
            }
            $today = now(ICalParser::TIMEZONE)->toDateString();
            $feed->upcoming = array_slice(array_values(array_filter(self::ranges($feed), fn (array $range): bool => $range[1] > $today)), 0, 3);
            $feed->trusted = self::isFresh($feed);
            unset($feed->url, $feed->ranges);

            return $feed;
        });
    }

    // ---------------------------------------------------------------- reading a calendar safely

    /**
     * Turn what staff pasted into the address that is read: webcal:// becomes https://, and only a plain
     * https address of a public website is accepted (no logins in the address, no other ports, nothing
     * that points at this server or a private network).
     *
     * @throws InvalidArgumentException
     */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if (preg_match('#^webcal://#i', $url)) {
            $url = 'https://'.substr($url, 9);
        }
        $parts = parse_url($url);
        if (! $parts || ! filter_var($url, FILTER_VALIDATE_URL) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
            throw new InvalidArgumentException('Paste the full iCal link. It starts with https:// (or webcal://) and ends in .ics or similar.');
        }
        self::assertPublicHost((string) $parts['host']);

        return $url;
    }

    /** @throws InvalidArgumentException */
    private static function assertPublicHost(string $host): void
    {
        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if ($addresses === []) {
            throw new InvalidArgumentException('The calendar address could not be found. Check the link and try again.');
        }
        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new InvalidArgumentException('That calendar address is not allowed.');
            }
        }
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$hostResolver !== null) {
            return (self::$hostResolver)($host);
        }
        $addresses = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (! empty($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        return array_values($addresses);
    }

    /** @throws InvalidArgumentException */
    private static function fetch(string $url): string
    {
        try {
            $response = Http::timeout(6)->connectTimeout(4)
                ->withHeaders(['Accept' => 'text/calendar, text/plain, */*', 'User-Agent' => 'Umepata availability check'])
                ->withOptions(['allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['https'],
                    'on_redirect' => static function ($request, $response, $uri): void {
                        self::assertPublicHost($uri->getHost());
                    },
                ]])
                ->get($url);
        } catch (ConnectionException) {
            throw new InvalidArgumentException('The calendar could not be reached. Check the link and try again.');
        }

        if ($response->failed()) {
            throw new InvalidArgumentException('The calendar address answered with an error ('.$response->status().'). Check the link.');
        }
        $body = $response->body();
        if (strlen($body) > self::MAX_BYTES) {
            throw new InvalidArgumentException('The calendar is too large to read.');
        }

        return $body;
    }

    // ---------------------------------------------------------------- helpers

    private static function isFresh(object $feed): bool
    {
        return $feed->last_success_at !== null && ! self::olderThan($feed->last_success_at, self::MAX_AGE_HOURS * 60);
    }

    private static function olderThan(?string $time, int $minutes): bool
    {
        return $time === null || CarbonImmutable::parse($time)->lt(now()->subMinutes($minutes));
    }

    /** @return list<array{0: string, 1: string}> */
    private static function ranges(object $feed): array
    {
        $decoded = json_decode((string) ($feed->ranges ?? ''), true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $ranges
     * @return list<array{0: string, 1: string}> the ranges that cover at least one night of the stay
     */
    private static function overlapping(array $ranges, string $checkin, string $checkout): array
    {
        return array_values(array_filter($ranges, static fn (array $range): bool => $range[0] < $checkout && $range[1] > $checkin));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $ranges
     * @return array<string, int> night => number of events covering it
     */
    private static function nightCounts(array $ranges, string $checkin, string $checkout): array
    {
        $relevant = self::overlapping($ranges, $checkin, $checkout);
        $counts = [];
        for ($night = CarbonImmutable::parse($checkin); $night->toDateString() < $checkout; $night = $night->addDay()) {
            $day = $night->toDateString();
            $counts[$day] = count(array_filter($relevant, static fn (array $range): bool => $range[0] <= $day && $range[1] > $day));
        }

        return $counts;
    }
}
