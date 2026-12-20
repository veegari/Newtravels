<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Adds Pongwe Beach Hotel (Zanzibar) with its six room categories and its 2027 public rack rates,
 * taken from the hotel's "2027 Rack Rates" sheet. Only the rack rates are stored here. The hotel's
 * separate trade (STO) rates are deliberately not part of this migration.
 *
 * Careful with the live database:
 *  - it only adds rows, it never changes or deletes existing ones;
 *  - it does nothing when a hotel called "Pongwe Beach Hotel" already exists, so running it twice
 *    (or after the hotel was added by hand) changes nothing;
 *  - it never stops a deploy: if anything is missing or goes wrong it writes a warning to the log
 *    and leaves the database as it was.
 * Photos are not included. Staff add the main photo, the gallery and each room category's photos
 * in the admin afterwards.
 */
return new class extends Migration
{
    private const NAME = 'Pongwe Beach Hotel';

    /** The order of the guest-count columns on the rate sheet. */
    private const OCCUPANCY = [
        'Single',
        'Double',
        'Triple (3 adults)',
        'Triple (2 adults + 1 child 5-11 yrs)',
        'Triple (1 adult + 2 children 5-11 yrs)',
        'Quad (4 adults)',
        'Quad (3 adults + 1 child 5-11 yrs)',
        'Quad (2 adults + 2 children 5-11 yrs)',
    ];

    private const BB = 'Bed & Breakfast';

    private const HB = 'Half Board (B&B and dinner)';

    /** Season names with the dates they cover, as printed on the sheet. */
    private const SEASONS = [
        'Peak' => '1 Jan - 28 Feb, 1 Jul - 31 Aug and 14 - 31 Dec',
        'Low' => '1 Mar - 10 Apr',
        'High' => '1 - 30 Jun and 1 Sep - 13 Dec',
        'All year' => '1 Jan - 31 Dec (closed 11 Apr - 31 May)',
    ];

    /**
     * The same seasons as dates the site can read (month-day to month-day). The hotel is closed from 11 April
     * to 31 May, so no season covers those days. Peak runs to 29 February so a leap day is not left out.
     */
    private const SEASON_RANGES = [
        'Peak' => '01-01/02-29,07-01/08-31,12-14/12-31',
        'Low' => '03-01/04-10',
        'High' => '06-01/06-30,09-01/12-13',
        'All year' => '01-01/04-10,06-01/12-31',
    ];

    private const POLICY = <<<'TEXT'
Meal plans: Bed & Breakfast, or Half Board (breakfast and dinner). Full board and all-inclusive are not offered.
Taxes: Rates do not include the infrastructure tax of USD 4 per person per night.
Closed: 11 April to 31 May, in the rainy season.
Festive season: From 14 December to 10 January the minimum stay is 5 nights. There are no departures on 24 and 25 December or on 31 December and 1 January.
Festive supplements: Christmas (24 and 25 December) is USD 80 per adult and USD 40 per child. New Year's Eve (31 December) is USD 70 per adult and USD 35 per child.
Peak and festive bookings: These bookings are non-refundable and cannot be changed. Payment is required in advance.
Children: Children aged 4 and under stay free. From age 5 in their own room they pay the full room price. Children aged 5 to 11 sharing a room pay the child rates shown. From age 12 they count as adults. There are no children under 12 in the Sea View and Cliff suites. Please tell us the children's ages, the sleeping arrangements and any baby cot request when you book.
Groups: A group booking is for up to 10 guests.
Payment: A non-refundable deposit of 25% confirms the booking. The full amount is due at least 30 days before arrival. Bookings that are not paid by then are released.
Extras: Transfers, spa treatments and activities cost extra.
TEXT;

    private const CANCELLATION = <<<'TEXT'
31 days or more before arrival: 25% of the booking is charged.
30 to 15 days before arrival: 50% of the booking is charged.
14 days or less before arrival: 100% of the booking is charged.
TEXT;

    private const DESCRIPTION = 'Pongwe Beach Hotel is a beach hotel in Zanzibar, Tanzania. Choose from beachfront rooms, garden view rooms and suites with private pools: sea view suites, ocean cliff suites and two-bedroom beachfront family suites. The hotel has a main pool, a bar and a restaurant. Rates are for Bed & Breakfast or Half Board.';

    public function up(): void
    {
        try {
            if (! Schema::hasTable('hotels') || ! Schema::hasTable('users')
                || ! Schema::hasTable('hotel_room_categories') || ! Schema::hasTable('hotel_room_rates')) {
                Log::warning('Pongwe Beach Hotel was not added: a table it needs is missing.');

                return;
            }

            DB::transaction(function (): void {
                if (DB::table('hotels')->where('name', self::NAME)->exists()) {
                    return; // Already there: leave it exactly as staff have it.
                }

                // The hotel belongs to a staff account, as it does when it is created in the admin.
                $owner = DB::table('users')->where('user_type', '!=', 'Customer')->where('status', '1')->orderBy('id')->value('user_id');
                if ($owner === null || $owner === '') {
                    Log::warning('Pongwe Beach Hotel was not added: no active staff account was found to own it.');

                    return;
                }

                $hotelId = ((int) DB::table('hotels')->max('id')) + 1;
                DB::table('hotels')->insert([
                    'id' => $hotelId,
                    'name' => self::NAME,
                    'status' => '1',
                    'img' => 'blank.jpg',
                    'hotel_type_id' => 1,
                    'desc' => self::DESCRIPTION,
                    'stars' => null,
                    'featured' => '1',
                    'user_id' => (string) $owner,
                    'location' => 'Zanzibar',
                    'amenities' => '',
                    'policy' => self::POLICY,
                    'hotel_email' => null,
                    'hotel_phone' => null,
                    'hotel_website' => null,
                    'refundable' => '0',
                    'currency' => $this->currency(),
                    'address' => 'Pongwe, Zanzibar, Tanzania',
                    'checkin' => null,
                    'checkout' => null,
                    'cancellation' => self::CANCELLATION,
                    'booking_age_requirement' => 0,
                ]);

                $now = now();
                foreach ($this->categories() as $order => $category) {
                    $categoryId = DB::table('hotel_room_categories')->insertGetId([
                        'hotel_id' => $hotelId,
                        'name' => $category['name'],
                        'units' => $category['units'],
                        'summary' => $category['summary'],
                        'guest_note' => $category['guest_note'],
                        'sort_order' => $order,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $rows = [];
                    $seasonOrder = 0;
                    foreach ($category['rates'] as $season => $boards) {
                        foreach ([self::BB => $boards[0], self::HB => $boards[1]] as $board => $amounts) {
                            foreach (self::OCCUPANCY as $position => $occupancy) {
                                if (($amounts[$position] ?? null) === null) {
                                    continue; // "NA" on the sheet: that guest count is not offered.
                                }
                                $rows[] = [
                                    'category_id' => $categoryId,
                                    'season' => $season,
                                    'season_order' => $seasonOrder,
                                    'season_dates' => self::SEASONS[$season],
                                    'season_ranges' => self::SEASON_RANGES[$season],
                                    'board' => $board,
                                    'occupancy' => $occupancy,
                                    'occupancy_order' => $position,
                                    'amount' => $amounts[$position],
                                    'currency' => 'USD',
                                ];
                            }
                        }
                        $seasonOrder++;
                    }
                    DB::table('hotel_room_rates')->insert($rows);
                }
            });
        } catch (Throwable $exception) {
            // A deploy must never fail because of this listing; say what happened and carry on.
            Log::warning('Pongwe Beach Hotel was not added: '.$exception->getMessage());
        }
    }

    public function down(): void
    {
        // Nothing to undo on purpose: the hotel may have been edited since, and rolling back a
        // deploy must never delete a live listing. The tables are dropped by the earlier migration.
    }

    /** USD when the site has it, otherwise the site's default currency. */
    private function currency(): string
    {
        if (! Schema::hasTable('currencies')) {
            return 'USD';
        }
        if (DB::table('currencies')->where('name', 'USD')->exists()) {
            return 'USD';
        }

        return (string) (DB::table('currencies')->where('status', '1')->where('default', '1')->value('name') ?: 'USD');
    }

    /**
     * The six categories of the 2027 rack rate sheet. Each season lists [Bed & Breakfast, Half Board]
     * amounts in the order of OCCUPANCY; null is a guest count the sheet marks NA or leaves out.
     *
     * @return array<int, array<string, mixed>>
     */
    private function categories(): array
    {
        return [
            [
                'name' => 'Beachfront Rooms',
                'units' => 13,
                'summary' => 'Rooms on the beach front.',
                'guest_note' => null,
                'rates' => [
                    'Peak' => [[368, 368, 485, 426, 426, 602, 583, 506], [406, 447, 592, 516, 516, 737, 701, 596]],
                    'Low' => [[286, 286, 371, 327, 327, 456, 452, 407], [326, 368, 493, 419, 419, 618, 584, 499]],
                    'High' => [[327, 327, 422, 373, 373, 517, 508, 453], [366, 407, 535, 466, 466, 663, 634, 546]],
                ],
            ],
            [
                'name' => 'Garden View Rooms',
                'units' => 3,
                'summary' => 'Rooms with a garden view.',
                'guest_note' => null,
                'rates' => [
                    'Peak' => [[333, 333, 450, 379, 379], [372, 414, 559, 475, 475]],
                    'Low' => [[263, 263, 353, 298, 298], [302, 344, 469, 400, 400]],
                    'High' => [[292, 292, 387, 337, 337], [343, 384, 512, 441, 441]],
                ],
            ],
            [
                'name' => 'Sea View Suites with Private Pool',
                'units' => 4,
                'summary' => 'Suites with a private pool and a sea view.',
                'guest_note' => 'No children under 12 in these suites.',
                'rates' => [
                    'Peak' => [[454, 454], [492, 534]],
                    'Low' => [[355, 355], [395, 437]],
                    'High' => [[407, 407], [446, 488]],
                ],
            ],
            [
                'name' => 'Ocean Cliff Suite with Private Pool',
                'units' => 2,
                'summary' => 'Suites on the ocean cliff, each with a private pool.',
                'guest_note' => 'No children under 12 in these suites.',
                'rates' => [
                    // The sheet prints the Low season of this suite as ending on 23 April. Every other
                    // category, the trade sheet and the closing date say 10 April, so 10 April is used.
                    'Peak' => [[653, 653], [688, 723]],
                    'Low' => [[428, 428], [463, 498]],
                    'High' => [[565, 565], [600, 635]],
                ],
            ],
            [
                'name' => 'Ocean Cliff Superior Suite with Private Pool',
                'units' => 1,
                'summary' => 'A superior suite on the ocean cliff with a private pool.',
                'guest_note' => 'No children under 12 in this suite.',
                'rates' => [
                    'Peak' => [[726, 726, 819, null, null, 929], [761, 796, 924, null, null, 1069]],
                    'Low' => [[475, 475, 550, null, null, 700], [510, 545, 655, null, null, 840]],
                    'High' => [[628, 628, 720, null, null, 812], [663, 698, 825, null, null, 952]],
                ],
            ],
            [
                'name' => '2 Bedroom Beach Front Family Suites with Private Pool',
                'units' => 2,
                'summary' => 'Two-bedroom family suites on the beach front, each with a private pool.',
                'guest_note' => null,
                'rates' => [
                    'All year' => [[553, 553, 645, 643, 643, 737, 703, 661], [591, 631, 786, 768, 735, 941, 855, 750]],
                ],
            ],
        ];
    }
};
