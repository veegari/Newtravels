<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Services\AvailabilityFeeds;
use App\Services\HotelRoomCategories;
use App\Services\HotelRoomCategoryBookingService;
use App\Services\VacationRentalCatalogue;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * iCal availability calendars of rentals, hotels and hotel room categories. The tables come from the real
 * migration files, so the files themselves are tested. Calendars are only ever used to CHECK availability.
 */
class AvailabilityCalendarsTest extends TestCase
{
    use Concerns\BuildsHotelTables;

    private const MIGRATION = 'database/migrations/2027_01_02_000001_create_availability_feeds_table.php';

    private const FEED = 'https://calendar.example.test/ical/secret-token-123/villa.ics';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->buildStubTables();
        $this->createTables();

        // Hotel 1 (ordinary hotel, created by the stub tables) gets room categories; hotels 2 and 3 become rentals.
        DB::table('hotels')->insert([
            ['id' => 2, 'name' => 'Njiro Garden Villa', 'status' => '1', 'location' => 'Arusha', 'currency' => 'TZS', 'img' => 'blank.jpg', 'hotel_phone' => '+255 700 111 222'],
            ['id' => 3, 'name' => 'Kijenge Apartment', 'status' => '1', 'location' => 'Arusha', 'currency' => 'TZS', 'img' => 'blank.jpg', 'hotel_phone' => null],
        ]);
        (require base_path('database/migrations/2026_12_15_000001_create_vacation_rental_details_table.php'))->up();
        VacationRentalCatalogue::forget();
        VacationRentalCatalogue::save(2, ['property_kind' => 'Villa', 'nightly_rate' => 350000, 'cleaning_fee' => 0, 'bedrooms' => 3, 'beds' => 3, 'bathrooms' => 2, 'max_guests' => 6, 'min_nights' => 1]);
        VacationRentalCatalogue::save(3, ['property_kind' => 'Apartment', 'nightly_rate' => 120000, 'cleaning_fee' => 0, 'bedrooms' => 1, 'beds' => 1, 'bathrooms' => 1, 'max_guests' => 4, 'min_nights' => 1]);

        DB::table('hotel_room_categories')->insert([
            ['id' => 11, 'hotel_id' => 1, 'name' => 'Garden Room', 'units' => 2, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 12, 'hotel_id' => 1, 'name' => 'Family Suite', 'units' => null, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        HotelRoomCategories::forget();

        (require base_path(self::MIGRATION))->up();
        AvailabilityFeeds::forget();

        AvailabilityFeeds::$hostResolver = static fn (string $host): array => ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        AvailabilityFeeds::$hostResolver = null;
        AvailabilityFeeds::forget();
        parent::tearDown();
    }

    // ------------------------------------------------------------------ helpers

    /** The day, in Tanzania, $days from now. */
    private function day(int $days): string
    {
        return now('Africa/Dar_es_Salaam')->addDays($days)->toDateString();
    }

    /** An iCal file with one all-day event per [first night, day the guest leaves] given as day offsets. */
    private function ics(array $stays): string
    {
        $events = '';
        foreach ($stays as $i => [$from, $to]) {
            $events .= "BEGIN:VEVENT\r\nUID:stay-{$i}@example.test\r\nDTSTART;VALUE=DATE:".str_replace('-', '', $this->day($from))."\r\nDTEND;VALUE=DATE:".str_replace('-', '', $this->day($to))."\r\nSUMMARY:Reserved\r\nEND:VEVENT\r\n";
        }

        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Test//EN\r\n{$events}END:VCALENDAR\r\n";
    }

    /** Replace every earlier fake: stubs added by Http::fake() pile up and the first one that matches would win. */
    private function fakeHttp(array $stubs = []): void
    {
        Http::swap(new HttpFactory);
        Http::fake($stubs);
    }

    private function fakeCalendar(array $stays): void
    {
        $this->fakeHttp(['calendar.example.test/*' => Http::response($this->ics($stays), 200, ['Content-Type' => 'text/calendar'])]);
    }

    private function connect(int $hotelId, array $stays, int $categoryId = 0): void
    {
        $this->fakeCalendar($stays);
        AvailabilityFeeds::save($hotelId, $categoryId, self::FEED);
    }

    private function feedRow(int $hotelId, int $categoryId = 0): ?object
    {
        return DB::table('availability_feeds')->where('hotel_id', $hotelId)->where('room_category_id', $categoryId)->first();
    }

    private function searchUrl(): string
    {
        return route('travel.search', 'vacation-rentals', false).'?'.http_build_query([
            'destination' => 'Arusha', 'checkin' => $this->day(10), 'checkout' => $this->day(13), 'adults' => 2, 'children' => 0, 'bedrooms' => 0,
        ]);
    }

    // ------------------------------------------------------------------ the table

    public function test_the_migration_creates_the_table_and_running_it_again_changes_nothing(): void
    {
        $this->assertTrue(Schema::hasTable('availability_feeds'));
        $columns = Schema::getColumnListing('availability_feeds');
        foreach (['hotel_id', 'room_category_id', 'url', 'enabled', 'ranges', 'last_success_at', 'last_error'] as $column) {
            $this->assertContains($column, $columns);
        }

        (require base_path(self::MIGRATION))->up();

        $this->assertSame($columns, Schema::getColumnListing('availability_feeds'));
    }

    // ------------------------------------------------------------------ saving a calendar

    public function test_staff_save_a_calendar_after_it_was_read_and_only_the_site_name_is_shown(): void
    {
        $this->fakeCalendar([[10, 13]]);
        $this->actingAs($this->staff());

        $this->post(route('admin.inventory.availability-feeds.store', 2), ['room_category_id' => 0, 'url' => 'webcal://calendar.example.test/ical/secret-token-123/villa.ics'])
            ->assertRedirect()->assertSessionHas('availability_status');

        $row = $this->feedRow(2);
        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->events_count);
        $this->assertSame([[$this->day(10), $this->day(13)]], json_decode($row->ranges, true));
        // Saved encrypted, and webcal:// was turned into https://.
        $this->assertStringNotContainsString('secret-token-123', $row->url);
        $this->assertSame(self::FEED, Crypt::decryptString($row->url));

        $page = $this->get('/admin/inventory/hotels/2')->assertOk();
        $page->assertSee('Availability calendars (iCal)')->assertSee('calendar.example.test')->assertSee('Calendar connected');
        $page->assertDontSee('secret-token-123')->assertDontSee('villa.ics');
        $page->assertSee($this->day(10) ? Carbon::parse($this->day(10))->format('j M Y') : '');
    }

    public function test_a_hotel_can_have_a_calendar_for_each_room_category_and_a_rental_only_for_the_whole_place(): void
    {
        $this->fakeCalendar([]);
        $this->actingAs($this->staff());

        $hotel = $this->get('/admin/inventory/hotels/1')->assertOk();
        $hotel->assertSee('Availability calendars (iCal)')->assertSee('Whole property')->assertSee('Garden Room')->assertSee('Family Suite');

        $rental = $this->get('/admin/inventory/hotels/2')->assertOk();
        $rental->assertSee('Whole vacation rental')->assertDontSee('Garden Room');

        $this->post(route('admin.inventory.availability-feeds.store', 1), ['room_category_id' => 11, 'url' => self::FEED])->assertSessionHas('availability_status');
        $this->assertNotNull($this->feedRow(1, 11));
        $this->assertNull($this->feedRow(1, 0));
    }

    public function test_a_calendar_that_cannot_be_read_is_not_saved_and_an_old_one_is_kept(): void
    {
        $this->actingAs($this->staff());
        $this->connect(2, [[10, 13]]);
        $before = $this->feedRow(2);

        foreach ([
            Http::response('<html>Please sign in</html>', 200),
            Http::response('Not found', 404),
            Http::response(str_repeat('x', 2_100_000), 200),
        ] as $reply) {
            $this->fakeHttp(['calendar.example.test/*' => $reply]);
            $this->post(route('admin.inventory.availability-feeds.store', 2), ['room_category_id' => 0, 'url' => 'https://calendar.example.test/other.ics'])
                ->assertRedirect()->assertSessionHas('availability_error')->assertSessionMissing('availability_status');
        }

        $this->assertEquals($before, $this->feedRow(2));
    }

    public function test_an_unreachable_site_gives_a_message_that_never_contains_the_calendar_address(): void
    {
        $this->fakeHttp(['calendar.example.test/*' => fn () => throw new ConnectionException('cURL error 28: timed out for '.self::FEED)]);
        $this->actingAs($this->staff());

        $response = $this->post(route('admin.inventory.availability-feeds.store', 2), ['room_category_id' => 0, 'url' => self::FEED])->assertRedirect();

        $response->assertSessionHas('availability_error');
        $this->assertStringNotContainsString('secret-token-123', (string) session('availability_error'));
        $this->assertNull($this->feedRow(2));
    }

    #[DataProvider('unsafeAddresses')]
    public function test_unsafe_or_wrong_addresses_are_refused_without_a_web_request(string $address, ?array $resolvesTo = null): void
    {
        $this->fakeHttp();
        if ($resolvesTo !== null) {
            AvailabilityFeeds::$hostResolver = static fn (string $host): array => $resolvesTo;
        }
        $this->actingAs($this->staff());

        $this->post(route('admin.inventory.availability-feeds.store', 2), ['room_category_id' => 0, 'url' => $address])
            ->assertRedirect()->assertSessionHas('availability_error');

        Http::assertNothingSent();
        $this->assertNull($this->feedRow(2));
    }

    public static function unsafeAddresses(): array
    {
        return [
            'plain http' => ['http://calendar.example.test/a.ics'],
            'not an address' => ['calendar.example.test/a.ics'],
            'a login in the address' => ['https://user:pass@calendar.example.test/a.ics'],
            'another port' => ['https://calendar.example.test:8443/a.ics'],
            'this machine by number' => ['https://127.0.0.1/a.ics'],
            'a private network number' => ['https://10.0.0.5/a.ics'],
            'a name pointing at a private network' => ['https://internal.example.test/a.ics', ['192.168.1.20']],
            'a name pointing at this machine' => ['https://sneaky.example.test/a.ics', ['93.184.216.34', '127.0.0.1']],
            'a name that does not exist' => ['https://nothing.example.test/a.ics', []],
            'a file address' => ['file:///etc/passwd'],
        ];
    }

    public function test_a_room_category_of_another_hotel_or_a_missing_hotel_is_refused(): void
    {
        $this->fakeCalendar([]);
        $this->actingAs($this->staff());

        $this->post(route('admin.inventory.availability-feeds.store', 3), ['room_category_id' => 11, 'url' => self::FEED])->assertSessionHas('availability_error');
        $this->assertNull($this->feedRow(3, 11));
        $this->post(route('admin.inventory.availability-feeds.store', 99), ['room_category_id' => 0, 'url' => self::FEED])->assertNotFound();
    }

    public function test_only_staff_with_hotel_permission_can_change_calendars(): void
    {
        $this->connect(2, [[10, 13]]);
        $id = $this->feedRow(2)->id;

        $this->post(route('admin.inventory.availability-feeds.store', 2), ['room_category_id' => 0, 'url' => self::FEED])->assertRedirect();
        $this->actingAs($this->staff(8));
        $this->post(route('admin.inventory.availability-feeds.store', 2), ['room_category_id' => 0, 'url' => self::FEED])->assertForbidden();
        $this->post(route('admin.inventory.availability-feeds.refresh', [2, $id]))->assertForbidden();
        $this->delete(route('admin.inventory.availability-feeds.destroy', [2, $id]))->assertForbidden();
        $this->assertNotNull($this->feedRow(2));
    }

    public function test_staff_can_check_again_and_remove_a_calendar_but_only_through_the_right_hotel(): void
    {
        $this->connect(2, [[10, 13]]);
        $id = $this->feedRow(2)->id;
        $this->actingAs($this->staff());

        $this->fakeCalendar([[20, 22]]);
        $this->post(route('admin.inventory.availability-feeds.refresh', [2, $id]))->assertSessionHas('availability_status');
        $this->assertSame([[$this->day(20), $this->day(22)]], json_decode($this->feedRow(2)->ranges, true));

        $this->post(route('admin.inventory.availability-feeds.refresh', [3, $id]))->assertNotFound();
        $this->delete(route('admin.inventory.availability-feeds.destroy', [3, $id]))->assertNotFound();
        $this->assertNotNull($this->feedRow(2));

        $this->delete(route('admin.inventory.availability-feeds.destroy', [2, $id]))->assertSessionHas('availability_status');
        $this->assertNull($this->feedRow(2));
    }

    // ------------------------------------------------------------------ vacation rentals

    public function test_the_rental_search_leaves_out_rentals_that_are_booked_and_labels_the_free_ones(): void
    {
        $this->connect(2, [[11, 15]]);     // the villa is taken over part of the search dates
        $this->connect(3, [[13, 16]]);     // the apartment is taken from the day the guest leaves: free
        $this->actingAs($this->staff());

        $page = $this->get($this->searchUrl())->assertOk();

        $page->assertDontSee('Njiro Garden Villa');
        $page->assertSee('Kijenge Apartment');
        $page->assertSee("Dates free on the host's calendar", false);
    }

    public function test_a_rental_without_a_calendar_or_with_an_old_one_is_still_listed_without_the_label(): void
    {
        $this->connect(2, [[10, 13]]);
        DB::table('availability_feeds')->where('hotel_id', 2)->update(['last_success_at' => now()->subHours(30)]);

        $page = $this->get($this->searchUrl())->assertOk();

        $page->assertSee('Njiro Garden Villa')->assertSee('Kijenge Apartment');
        $page->assertDontSee("Dates free on the host's calendar", false);
    }

    public function test_the_rental_page_says_when_the_dates_are_taken_or_look_free(): void
    {
        $this->connect(2, [[11, 15]]);
        $taken = http_build_query(['checkin' => $this->day(10), 'checkout' => $this->day(13), 'guests' => 2]);
        $free = http_build_query(['checkin' => $this->day(20), 'checkout' => $this->day(22), 'guests' => 2]);

        $this->get('/details/vacation-rentals/2?'.$taken)->assertOk()->assertSee('already booked for some of those dates');
        $this->get('/details/vacation-rentals/2?'.$free)->assertOk()->assertSee('look free on the host')->assertDontSee('already booked');
        // No dates chosen: no claim either way. No calendar: no claim either way.
        $this->get('/details/vacation-rentals/2')->assertOk()->assertDontSee('already booked')->assertDontSee('look free');
        $this->get('/details/vacation-rentals/3?'.$taken)->assertOk()->assertDontSee('already booked')->assertDontSee('look free');
    }

    public function test_the_rental_page_reads_an_older_calendar_again_before_answering(): void
    {
        $this->connect(2, []);
        DB::table('availability_feeds')->where('hotel_id', 2)->update(['last_checked_at' => now()->subMinutes(30)]);
        $this->fakeCalendar([[10, 13]]);   // a booking was made since the last reading

        $this->get('/details/vacation-rentals/2?'.http_build_query(['checkin' => $this->day(10), 'checkout' => $this->day(13), 'guests' => 2]))
            ->assertOk()->assertSee('already booked for some of those dates');

        Http::assertSentCount(1);
    }

    public function test_a_recently_read_calendar_is_not_read_again_on_every_visit(): void
    {
        $this->connect(2, []);
        $this->fakeHttp();

        $this->get('/details/vacation-rentals/2?'.http_build_query(['checkin' => $this->day(10), 'checkout' => $this->day(13), 'guests' => 2]))->assertOk();

        Http::assertNothingSent();
    }

    public function test_rental_pages_keep_working_before_the_calendar_table_exists(): void
    {
        Schema::drop('availability_feeds');
        AvailabilityFeeds::forget();

        $this->get($this->searchUrl())->assertOk()->assertSee('Njiro Garden Villa');
        $this->get('/details/vacation-rentals/2?'.http_build_query(['checkin' => $this->day(10), 'checkout' => $this->day(13), 'guests' => 2]))->assertOk();
        $this->actingAs($this->staff());
        $this->get('/admin/inventory/hotels/2')->assertOk()->assertDontSee('Availability calendars (iCal)');
    }

    // ------------------------------------------------------------------ hotels and room categories

    public function test_a_room_category_is_unavailable_when_every_room_is_taken_on_some_night(): void
    {
        // Garden Room has two rooms. One booking on 10-13, a second on 12-14.
        $this->connect(1, [[10, 13], [12, 14]], 11);

        $this->assertSame(AvailabilityFeeds::AVAILABLE, AvailabilityFeeds::check(1, $this->day(10), $this->day(12), 11, 1));
        $this->assertSame(AvailabilityFeeds::AVAILABLE, AvailabilityFeeds::check(1, $this->day(13), $this->day(14), 11, 1));
        $this->assertSame(AvailabilityFeeds::UNAVAILABLE, AvailabilityFeeds::check(1, $this->day(10), $this->day(14), 11, 1));
        // One room is left on the nights of 10 and 11; two are not.
        $this->assertSame(AvailabilityFeeds::AVAILABLE, AvailabilityFeeds::check(1, $this->day(10), $this->day(12), 11, 1));
        $this->assertSame(AvailabilityFeeds::UNAVAILABLE, AvailabilityFeeds::check(1, $this->day(10), $this->day(12), 11, 2));
        // The departure day is free, and another category has no calendar of its own.
        $this->assertSame(AvailabilityFeeds::UNKNOWN, AvailabilityFeeds::check(1, $this->day(10), $this->day(14), 12, 1));
    }

    public function test_a_category_with_no_room_count_counts_as_one_room(): void
    {
        $this->connect(1, [[10, 12]], 12);

        $this->assertSame(AvailabilityFeeds::UNAVAILABLE, AvailabilityFeeds::check(1, $this->day(11), $this->day(13), 12, 1));
        $this->assertSame(AvailabilityFeeds::AVAILABLE, AvailabilityFeeds::check(1, $this->day(12), $this->day(14), 12, 1));
    }

    public function test_a_whole_property_calendar_blocks_every_category_of_the_hotel(): void
    {
        $this->connect(1, [[10, 13]]);

        $this->assertSame(AvailabilityFeeds::UNAVAILABLE, AvailabilityFeeds::check(1, $this->day(12), $this->day(14), 11, 1));
        $this->assertSame(AvailabilityFeeds::UNAVAILABLE, AvailabilityFeeds::check(1, $this->day(12), $this->day(14)));
        $this->assertSame(AvailabilityFeeds::AVAILABLE, AvailabilityFeeds::check(1, $this->day(13), $this->day(15), 11, 1));
        $this->assertSame([1 => AvailabilityFeeds::UNAVAILABLE], AvailabilityFeeds::propertyStatuses([1, 2, 3], $this->day(12), $this->day(14)));
        $this->assertSame([1 => AvailabilityFeeds::AVAILABLE], AvailabilityFeeds::propertyStatuses([1, 2, 3], $this->day(20), $this->day(22)));
    }

    public function test_a_room_request_for_taken_dates_is_refused_in_plain_words(): void
    {
        $this->connect(1, [[10, 13], [10, 13]], 11);   // two bookings of the same nights: both Garden Rooms are gone
        $customer = (new LegacyUser)->forceFill(['status' => '1', 'user_type' => 'Customer', 'user_id' => 'customer-1']);
        $input = ['hotel_id' => 1, 'category_id' => 11, 'quantity' => 1, 'board' => 'Bed & Breakfast', 'occupancy' => 'Double', 'checkin' => $this->day(11), 'checkout' => $this->day(12)];
        $guests = [['first_name' => 'Asha', 'last_name' => 'Mushi'], ['first_name' => 'Juma', 'last_name' => 'Mushi']];

        try {
            app(HotelRoomCategoryBookingService::class)->create($input, $customer, ['email' => 'a@example.test', 'phone' => '+255700000000'], $guests);
            $this->fail('The request should have been refused.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Sorry, Garden Room is not available for those dates. Please choose different dates or contact us.', $exception->getMessage());
        }
    }

    public function test_a_room_request_for_free_dates_goes_on_past_the_calendar_check(): void
    {
        $this->connect(1, [[10, 13]], 11);
        $customer = (new LegacyUser)->forceFill(['status' => '1', 'user_type' => 'Customer', 'user_id' => 'customer-1']);
        $input = ['hotel_id' => 1, 'category_id' => 11, 'quantity' => 1, 'board' => 'Bed & Breakfast', 'occupancy' => 'Double', 'checkin' => $this->day(11), 'checkout' => $this->day(12)];
        $guests = [['first_name' => 'Asha', 'last_name' => 'Mushi'], ['first_name' => 'Juma', 'last_name' => 'Mushi']];

        // One Garden Room of two is free, so the request is not stopped by the calendar. (This test hotel has no
        // rates, so it stops later, for a different reason.)
        try {
            app(HotelRoomCategoryBookingService::class)->create($input, $customer, ['email' => 'a@example.test', 'phone' => '+255700000000'], $guests);
            $this->fail('The test hotel has no rates, so the request cannot be completed.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringNotContainsString('not available for those dates', $exception->getMessage());
        }
    }

    // ------------------------------------------------------------------ keeping calendars current

    public function test_a_calendar_that_stops_working_keeps_its_last_reading_until_it_is_a_day_old(): void
    {
        $this->connect(2, [[10, 13]]);
        $feed = $this->feedRow(2);

        $this->fakeHttp(['calendar.example.test/*' => Http::response('Server error', 500)]);
        $problem = AvailabilityFeeds::refresh($feed);

        $this->assertNotNull($problem);
        $this->assertStringNotContainsString('secret-token-123', $problem);
        $row = $this->feedRow(2);
        $this->assertSame($problem, $row->last_error);
        $this->assertSame([[$this->day(10), $this->day(13)]], json_decode($row->ranges, true));
        // Still trusted: the last good reading is under a day old.
        $this->assertSame(AvailabilityFeeds::UNAVAILABLE, AvailabilityFeeds::check(2, $this->day(10), $this->day(12)));

        DB::table('availability_feeds')->where('id', $row->id)->update(['last_success_at' => now()->subHours(25)]);
        $this->assertSame(AvailabilityFeeds::UNKNOWN, AvailabilityFeeds::check(2, $this->day(10), $this->day(12)));
    }

    public function test_the_scheduled_command_reads_only_calendars_that_are_due_and_reports_what_happened(): void
    {
        $this->connect(2, [[10, 13]]);
        $this->connect(3, [[10, 13]]);
        $this->connect(1, [[10, 13]], 11);
        DB::table('availability_feeds')->where('hotel_id', 2)->update(['last_checked_at' => now()->subMinutes(20)]);
        DB::table('availability_feeds')->where('hotel_id', 3)->update(['last_checked_at' => now()->subMinutes(2)]);
        DB::table('availability_feeds')->where('hotel_id', 1)->update(['last_checked_at' => now()->subMinutes(45), 'enabled' => false]);
        $this->fakeCalendar([[30, 32]]);

        $this->artisan('availability:refresh')->expectsOutputToContain('Availability calendars read: 1; updated: 1; with a problem: 0.')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame([[$this->day(30), $this->day(32)]], json_decode($this->feedRow(2)->ranges, true));
        $this->assertSame([[$this->day(10), $this->day(13)]], json_decode($this->feedRow(3)->ranges, true));
    }

    public function test_the_scheduled_command_counts_calendars_with_a_problem_and_carries_on(): void
    {
        $this->connect(2, [[10, 13]]);
        $this->connect(3, [[10, 13]]);
        DB::table('availability_feeds')->update(['last_checked_at' => now()->subMinutes(30)]);
        $this->fakeHttp(['calendar.example.test/*' => Http::sequence()->push('Server error', 500)->push($this->ics([[40, 42]]), 200)]);

        $this->artisan('availability:refresh')->expectsOutputToContain('with a problem: 1.')->assertSuccessful();

        $this->assertSame(1, DB::table('availability_feeds')->whereNotNull('last_error')->count());
    }

    public function test_the_scheduled_command_does_nothing_when_the_table_does_not_exist(): void
    {
        Schema::drop('availability_feeds');
        AvailabilityFeeds::forget();

        $this->artisan('availability:refresh')->assertSuccessful();
    }

    public function test_the_command_is_scheduled_every_fifteen_minutes_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'availability:refresh'));

        $this->assertNotNull($event);
        $this->assertSame('*/15 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
