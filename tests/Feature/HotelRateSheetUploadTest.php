<?php

namespace Tests\Feature;

use App\Services\HotelRateImport;
use App\Support\RateSheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * Staff fill the rack and STO rates of a hotel from a spreadsheet in admin: upload, see every price, confirm.
 * Rack rates become the rooms of the hotel page; STO rates go in a table of their own and are never public.
 * The tables and the Pongwe Beach Hotel listing come from the real migration files.
 */
class HotelRateSheetUploadTest extends TestCase
{
    use Concerns\BuildsHotelTables;

    private const STO_MIGRATION = 'database/migrations/2026_12_22_000001_create_hotel_room_sto_rates_table.php';

    private const HEADER = ['Room', 'Units', 'Season', 'Season dates', 'Meal plan', 'Single', 'Double', 'Triple (3 adults)'];

    /** @var array<int, string> files made by a test, removed afterwards */
    private array $temporary = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->buildStubTables();
        // Staff 9 may edit hotels but not add; 10 can only open hotel pages.
        DB::table('users')->insert([
            ['id' => 9, 'user_id' => 'legacy-editor-9', 'user_type' => 'Editor', 'status' => '1', 'first_name' => 'Ed', 'last_name' => 'Itor', 'email' => 'editor@example.test'],
            ['id' => 10, 'user_id' => 'legacy-viewer-10', 'user_type' => 'Viewer', 'status' => '1', 'first_name' => 'View', 'last_name' => 'Er', 'email' => 'viewer@example.test'],
        ]);
        DB::table('users_roles')->insert([
            ['type_name' => 'Editor', 'permissions' => json_encode(['hotels' => ['page_access' => '', 'edit' => '']])],
            ['type_name' => 'Viewer', 'permissions' => json_encode(['hotels' => ['page_access' => '']])],
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporary as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    // ----- helpers -----

    private function installSto(): void
    {
        (require base_path(self::STO_MIGRATION))->up();
    }

    /** @param  array<int, array<int, string|int|float>>  $rows */
    private function csv(array $rows, string $name = 'rates.csv'): UploadedFile
    {
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '');
        }
        rewind($out);

        return UploadedFile::fake()->createWithContent($name, (string) stream_get_contents($out));
    }

    /** @param  array<int, array<int, string|int|float>>  $rows */
    private function upload(int $hotelId, array $rows, string $type = 'rack', string $currency = 'USD'): TestResponse
    {
        return $this->post(route('admin.inventory.rate-sheets.preview', $hotelId), ['rate_type' => $type, 'currency' => $currency, 'sheet' => $this->csv($rows)]);
    }

    /** Uploads and opens the preview page the upload leads to. */
    private function preview(int $hotelId, array $rows, string $type = 'rack'): array
    {
        $response = $this->upload($hotelId, $rows, $type);
        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertMatchesRegularExpression('#/rate-sheets/[A-Za-z0-9]{32}$#', $location);

        return [$location, $this->get($location)];
    }

    private function rack(int $hotelId): array
    {
        return HotelRateImport::sheetFor($hotelId, 'rack');
    }

    private function row(array $rows, string $room, string $season, string $board): int
    {
        [$roomColumn, $seasonColumn, $planColumn] = [$this->column($rows, 'Room'), $this->column($rows, 'Season'), $this->column($rows, 'Meal plan')];
        foreach ($rows as $index => $row) {
            if ($index > 0 && $row[$roomColumn] === $room && $row[$seasonColumn] === $season && str_starts_with((string) $row[$planColumn], $board)) {
                return $index;
            }
        }
        $this->fail('Row not found: '.$room.' / '.$season.' / '.$board);
    }

    private function column(array $rows, string $label): int
    {
        $index = array_search($label, $rows[0], true);
        $this->assertNotFalse($index, 'Column not found: '.$label);

        return (int) $index;
    }

    private function roomId(int $hotelId, string $name): int
    {
        return (int) DB::table('hotel_room_categories')->where('hotel_id', $hotelId)->where('name', $name)->value('id');
    }

    private function amount(int $categoryId, string $season, string $board, string $guests, string $table = 'hotel_room_rates'): ?float
    {
        $value = DB::table($table)->where('category_id', $categoryId)->where('season', $season)->where('board', 'like', $board.'%')->where('occupancy', $guests)->value('amount');

        return $value === null ? null : (float) $value;
    }

    /** A small Excel workbook: shared and inline strings, numbers with a floating-point tail, an Excel error, a gap in a row and a second sheet. */
    private function xlsx(): string
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('The zip extension is not available.');
        }
        $path = tempnam(sys_get_temp_dir(), 'rates').'.xlsx';
        $this->temporary[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Rack" sheetId="1" r:id="rId5"/><sheet name="Other" sheetId="2" r:id="rId6"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId5" Type="x" Target="worksheets/sheet2.xml"/><Relationship Id="rId6" Type="x" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Room</t></si><si><t>Season</t></si><si><t>Meal plan</t></si><si><t>Double</t></si><si><t>Garden View Rooms</t></si><si><t>Peak</t></si><si><r><t>Bed &amp; </t></r><r><t>Breakfast</t></r></si><si><t>Single</t></si></sst>');
        // The first sheet in the workbook is "Rack" (sheet2.xml); "Other" must be ignored.
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>Wrong sheet</t></is></c></row></sheetData></worksheet>');
        $zip->addFromString('xl/worksheets/sheet2.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>7</v></c><c r="E1" t="s"><v>3</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>4</v></c><c r="B2" t="s"><v>5</v></c><c r="C2" t="s"><v>6</v></c><c r="D2"><v>333.00000000000006</v></c><c r="E2"><v>333.5</v></c></row>'
            .'<row r="3"><c r="A3" t="inlineStr"><is><t>Garden View Rooms</t></is></c><c r="B3" t="inlineStr"><is><t>Peak</t></is></c><c r="C3" t="inlineStr"><is><t>Half Board</t></is></c><c r="D3" t="e"><v>#REF!</v></c><c r="F3"><v>1</v></c></row>'
            .'<row r="4"></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    // ----- reading the file -----

    public function test_a_csv_is_read_with_a_byte_order_mark_semicolons_and_windows_text(): void
    {
        $bom = tempnam(sys_get_temp_dir(), 'csv');
        $this->temporary[] = $bom;
        file_put_contents($bom, "\xEF\xBB\xBFRoom,Meal plan,Double\r\n\"Garden, View\",\"B&B\",368\r\n\r\n,,\r\n");
        $this->assertSame([['Room', 'Meal plan', 'Double'], ['Garden, View', 'B&B', '368']], RateSheetReader::read($bom, 'a.csv'));

        $semi = tempnam(sys_get_temp_dir(), 'csv');
        $this->temporary[] = $semi;
        file_put_contents($semi, "Room;Meal plan;Double\nSuite caf\xE9;B&B;368\n");
        $this->assertSame([['Room', 'Meal plan', 'Double'], ['Suite café', 'B&B', '368']], RateSheetReader::read($semi, 'b.csv'));
    }

    public function test_an_excel_file_is_read_from_its_first_sheet(): void
    {
        $rows = RateSheetReader::read($this->xlsx(), 'rates.xlsx');

        $this->assertSame([
            ['Room', 'Season', 'Meal plan', 'Single', 'Double'],
            ['Garden View Rooms', 'Peak', 'Bed & Breakfast', '333', '333.5'],
            ['Garden View Rooms', 'Peak', 'Half Board', '#REF!', '', '1'],
        ], $rows);
    }

    public function test_files_that_cannot_be_read_are_refused_in_plain_words(): void
    {
        $empty = tempnam(sys_get_temp_dir(), 'csv');
        $this->temporary[] = $empty;
        file_put_contents($empty, "\n,,\n");
        $binary = tempnam(sys_get_temp_dir(), 'bin');
        $this->temporary[] = $binary;
        file_put_contents($binary, "abc\0def");

        foreach ([[$empty, 'a.csv', 'empty'], [$binary, 'b.csv', 'does not look like a CSV'], [$empty, 'rates.pdf', 'Save the sheet as CSV'], [$empty, 'old.xls', 'Save the sheet as CSV']] as [$path, $name, $message]) {
            try {
                RateSheetReader::read($path, $name);
                $this->fail('Expected '.$name.' to be refused.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    // ----- the sheet -----

    public function test_the_saved_rack_rates_download_as_a_sheet_that_reads_back_as_no_change(): void
    {
        $hotel = $this->installPongwe();

        $rows = $this->rack($hotel);
        $this->assertSame(['Room', 'Pricing basis', 'Units', 'Season', 'Season dates', 'Meal plan'], array_slice($rows[0], 0, 6));
        $this->assertCount(8 + 6, $rows[0], 'the eight guest counts of Pongwe follow the six fixed columns');
        $this->assertCount(1 + 32, $rows, 'one row for each room, season and meal plan');
        $peak = $rows[$this->row($rows, 'Beachfront Rooms', 'Peak', 'Bed')];
        $this->assertSame('1 Jan - 29 Feb, 1 Jul - 31 Aug, 14 Dec - 31 Dec', $peak[$this->column($rows, 'Season dates')]);
        $this->assertSame('Per room, per night', $peak[$this->column($rows, 'Pricing basis')]);
        $this->assertSame('368', $peak[$this->column($rows, 'Double')]);
        $garden = $rows[$this->row($rows, 'Garden View Rooms', 'Peak', 'Bed')];
        $this->assertSame('', $garden[$this->column($rows, 'Quad (4 adults)')], 'a guest count that is not offered stays empty');

        $plan = HotelRateImport::plan(array_slice($rows, 0), $hotel, 'rack', 'USD');
        $this->assertSame([], $plan['errors']);
        $this->assertSame(['new' => 0, 'changed' => 0, 'same' => 142, 'removed' => 0], $plan['totals']);
        $this->assertCount(6, $plan['rooms']);
        $this->assertSame([], $plan['untouched']);
    }

    public function test_the_download_is_a_csv_file_with_a_proper_name(): void
    {
        $hotel = $this->installPongwe();
        $this->actingAs($this->staff());

        $response = $this->get(route('admin.inventory.rate-sheets.template', [$hotel, 'type' => 'rack']));
        $response->assertOk();
        $this->assertStringContainsString('pongwe-beach-hotel-rack-rates.csv', (string) $response->headers->get('content-disposition'));
        $body = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFRoom,Pricing basis,Units,Season,Season dates,Meal plan,Single,Double", $body);
        $this->assertStringContainsString('Beachfront Rooms,"Per room, per night",13,Peak,"1 Jan - 29 Feb, 1 Jul - 31 Aug, 14 Dec - 31 Dec",Bed & Breakfast,368,368,485', $body);

        // A hotel with no rooms yet gets the empty sheet with the usual guest counts.
        $empty = $this->get(route('admin.inventory.rate-sheets.template', [1, 'type' => 'rack']))->assertOk()->streamedContent();
        $this->assertSame("\xEF\xBB\xBFRoom,Pricing basis,Units,Season,Season dates,Meal plan,Single,Double,Triple (3 adults),Triple (2 adults + 1 child 5-11 yrs),Triple (1 adult + 2 children 5-11 yrs),Quad (4 adults),Quad (3 adults + 1 child 5-11 yrs),Quad (2 adults + 2 children 5-11 yrs)\n", $empty);
    }

    // ----- rack rates -----

    public function test_staff_check_the_file_see_every_change_and_then_save_it(): void
    {
        $hotel = $this->installPongwe();
        $beach = $this->roomId($hotel, 'Beachfront Rooms');
        DB::table('hotel_room_categories')->where('id', $beach)->update(['summary' => 'Right on the sand.', 'guest_note' => 'Sleeps up to 4']);
        DB::table('hotel_room_category_images')->insert(['category_id' => $beach, 'img' => 'inventory/photo.jpg', 'sort_order' => 0]);
        $this->actingAs($this->staff());

        $rows = $this->rack($hotel);
        $peak = $this->row($rows, 'Beachfront Rooms', 'Peak', 'Bed');
        $double = $this->column($rows, 'Double');
        $rows[$peak][$double] = '400';                       // changed
        $rows[$peak][$this->column($rows, 'Single')] = '';   // removed
        $rows[] = ['Cliff House', '', '2', 'All year', '', 'Bed & Breakfast', 150, 190, ''];   // a new room (the pricing basis is left empty)

        [$location, $page] = $this->preview($hotel, $rows);
        $page->assertOk()
            ->assertSee('Nothing is saved yet')
            ->assertSee('Check the rack rates')
            ->assertSee('Cliff House')
            ->assertSee('new room')
            ->assertSee('1 room added')
            ->assertSee('1 changed')
            ->assertSee('removed')
            ->assertSee('is not in this file', false);
        // Nothing was saved by checking the file.
        $this->assertSame(368.0, $this->amount($beach, 'Peak', 'Bed', 'Double'));
        $this->assertSame(0, DB::table('hotel_room_categories')->where('name', 'Cliff House')->count());

        $this->post(route('admin.inventory.rate-sheets.confirm', [$hotel, basename($location)]))
            ->assertRedirect(route('admin.inventory.edit', ['hotels', $hotel]).'#rate-sheets')
            ->assertSessionHas('status');

        $this->assertSame(400.0, $this->amount($beach, 'Peak', 'Bed', 'Double'));
        $this->assertNull($this->amount($beach, 'Peak', 'Bed', 'Single'));
        $this->assertSame(447.0, $this->amount($beach, 'Peak', 'Half', 'Double'), 'the other prices stay');
        $kept = DB::table('hotel_room_categories')->where('id', $beach)->first();
        $this->assertSame('Right on the sand.', $kept->summary);
        $this->assertSame('Sleeps up to 4', $kept->guest_note);
        $this->assertSame(13, (int) $kept->units);
        $this->assertSame(1, DB::table('hotel_room_category_images')->where('category_id', $beach)->count(), 'photos are never touched');
        $new = $this->roomId($hotel, 'Cliff House');
        $this->assertNotSame(0, $new);
        $this->assertSame(190.0, $this->amount($new, 'All year', 'Bed', 'Double'));
        $this->assertSame(2, (int) DB::table('hotel_room_categories')->where('id', $new)->value('units'));
        $this->assertSame(0, DB::table('hotel_room_category_images')->where('category_id', $new)->count());

        // The hotel page shows the new rates.
        $this->travelTo(Carbon::parse('2026-12-20 11:00', 'Africa/Dar_es_Salaam'));
        $this->get('/details/hotels/'.$hotel)->assertOk()->assertSee('Cliff House')->assertSee('400');
    }

    public function test_the_sheet_is_checked_again_when_it_is_saved_and_can_be_used_once(): void
    {
        $hotel = $this->installPongwe();
        $this->actingAs($this->staff());
        $rows = $this->rack($hotel);
        $rows[$this->row($rows, 'Garden View Rooms', 'Low', 'Bed')][$this->column($rows, 'Double')] = '250';

        [$location] = $this->preview($hotel, $rows);
        $token = basename($location);
        $garden = $this->roomId($hotel, 'Garden View Rooms');

        // Someone renames the room in the meantime: the sheet is read against what is saved now.
        DB::table('hotel_room_categories')->where('id', $garden)->update(['name' => 'Garden View Rooms (old)']);
        $this->post(route('admin.inventory.rate-sheets.confirm', [$hotel, $token]))->assertRedirect(route('admin.inventory.edit', ['hotels', $hotel]).'#rate-sheets');
        $this->assertSame(1, DB::table('hotel_room_categories')->where('name', 'Garden View Rooms')->count(), 'it is a new room now');
        DB::table('hotel_room_categories')->where('name', 'Garden View Rooms')->delete();
        DB::table('hotel_room_categories')->where('id', $garden)->update(['name' => 'Garden View Rooms']);

        // A used sheet is gone.
        $this->get($location)->assertRedirect(route('admin.inventory.edit', ['hotels', $hotel]).'#rate-sheets');
        $this->post(route('admin.inventory.rate-sheets.confirm', [$hotel, $token]))->assertSessionHasErrors('rate_sheet');
    }

    public function test_problems_in_the_file_are_listed_in_plain_words_and_nothing_is_saved(): void
    {
        $hotel = $this->installPongwe();
        $this->actingAs($this->staff());
        $before = DB::table('hotel_room_rates')->count();

        $rows = [
            self::HEADER,
            ['Alpha', 2, 'Peak', '1 Jan - 28 Feb', 'Bed & Breakfast', 100, 'abc', ''],
            ['Alpha', 2, 'Peak', '1 Jan - 28 Feb', 'Bed & Breakfast', 100, 120, ''],     // twice
            ['Alpha', 3, 'Low', '1 Mar - 10 Foo', 'Bed & Breakfast', 90, '12,5', 0],      // units differ, bad date, decimal comma, zero
            ['Alpha', '', 'Low', '1 Mar - 10 Apr', 'Half Board', 90, 95, 99],             // season dates differ from the row above
            ['', '', 'Peak', '', 'Half Board', 10, 10, 10],                                // no room
            ['Beta', '', 'Peak', '', '', 10, 10, 10],                                      // no meal plan
        ];
        [, $page] = $this->preview($hotel, $rows);

        $page->assertOk()->assertSee('The file cannot be saved yet')->assertDontSee('Save these rack rates');
        foreach ([
            'the price "abc" for Double (Peak, Bed & Breakfast) is not a number',
            '"Peak" with "Bed & Breakfast" is in the file twice',
            'the number of rooms is 2 on one row and 3 on another',
            'the "Low" season has the dates "1 Mar - 10 Foo" on one row and "1 Mar - 10 Apr" on another',
            'the price "12,5" for Double (Low, Bed & Breakfast) is not a number',
            'A row of the "Peak" season has no room name',
            'Beta: a row of the "Peak" season has no meal plan',
        ] as $message) {
            $page->assertSee($message);
        }
        $page->assertDontSee('Add at least one price', false); // a bad price is reported once, without follow-on messages
        $this->assertSame($before, DB::table('hotel_room_rates')->count());
        $this->assertSame(6, DB::table('hotel_room_categories')->count());

        // A first row that is not the column names.
        [, $wrong] = $this->preview($hotel, [['Garden View Rooms', 'Peak', 'Double'], ['x', 'y', 'z']]);
        $wrong->assertSee('must have a column called "Room"')->assertSee('must have a column called "Meal plan"');
        [, $noGuests] = $this->preview($hotel, [['Room', 'Season', 'Meal plan'], ['x', 'y', 'z']]);
        $noGuests->assertSee('There are no guest count columns');
    }

    public function test_numbers_with_thousands_commas_currency_signs_and_excel_errors_are_handled(): void
    {
        $hotel = $this->installPongwe();
        $rows = [
            self::HEADER,
            ['Cliff House', 1, 'All year', '', 'Bed & Breakfast', '$1,250.50', 'USD 900', '#REF!'],
            ['Cliff House', 1, 'All year', '', 'Half Board', 'NA', '-', ''],
        ];

        $plan = HotelRateImport::plan($rows, $hotel, 'rack', 'usd');

        $this->assertSame([], $plan['errors']);
        $this->assertStringContainsString('1 cell holds an Excel error', $plan['warnings'][0]);
        $rates = collect($plan['rooms'][0]['parsed']['rates'])->mapWithKeys(fn (array $r): array => [$r['occupancy'].'|'.$r['board'] => $r['amount']])->all();
        $this->assertSame(['Single|Bed & Breakfast' => 1250.5, 'Double|Bed & Breakfast' => 900.0], $rates);
        $this->assertSame('USD', $plan['currency']);
    }

    public function test_a_room_name_is_matched_ignoring_capitals_and_seasons_in_any_order(): void
    {
        $hotel = $this->installPongwe();
        $rows = $this->rack($hotel);
        $rows = [$rows[0], ...array_reverse(array_slice($rows, 1))];
        foreach ($rows as $index => $row) {
            if ($index > 0) {
                $rows[$index][0] = strtoupper((string) $row[0]);
            }
        }

        $plan = HotelRateImport::plan($rows, $hotel, 'rack', 'USD');

        $this->assertSame([], $plan['errors']);
        $this->assertSame(['new' => 0, 'changed' => 0, 'same' => 142, 'removed' => 0], $plan['totals']);
        $this->assertSame(0, collect($plan['rooms'])->where('action', 'create')->count(), 'the same rooms, not new ones');
    }

    public function test_staff_who_may_not_add_rooms_can_update_rates_but_not_add_a_room(): void
    {
        $hotel = $this->installPongwe();
        $this->actingAs($this->staff(9));
        $rows = $this->rack($hotel);
        $rows[$this->row($rows, 'Garden View Rooms', 'Peak', 'Bed')][$this->column($rows, 'Double')] = '340';

        [, $page] = $this->preview($hotel, $rows);
        $page->assertOk()->assertSee('Save these rack rates');

        $rows[] = ['Cliff House', '', 2, 'All year', '', 'Bed & Breakfast', 150, 190, ''];
        [$location, $page] = $this->preview($hotel, $rows);
        $page->assertSee('is a new room and your account may not add rooms')->assertDontSee('Save these rack rates');
        $this->post(route('admin.inventory.rate-sheets.confirm', [$hotel, basename($location)]))->assertRedirect($location);
        $this->assertSame(0, DB::table('hotel_room_categories')->where('name', 'Cliff House')->count());
    }

    // ----- STO rates -----

    public function test_sto_rates_are_saved_in_their_own_table_and_the_rack_rates_do_not_change(): void
    {
        $hotel = $this->installPongwe();
        $this->installSto();
        $this->actingAs($this->staff());
        $rackBefore = DB::table('hotel_room_rates')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all();

        $rows = [
            self::HEADER,
            ['Beachfront Rooms', '', 'Peak', '1 Jan - 29 Feb, 1 Jul - 31 Aug, 14 Dec - 31 Dec', 'Bed & Breakfast', 123.45, 234.56, ''],
            ['Beachfront Rooms', '', 'Low', '1 Mar - 10 Apr', 'Bed & Breakfast', 99.99, 188.88, ''],
        ];
        [$location, $page] = $this->preview($hotel, $rows, 'sto');
        $page->assertOk()->assertSee('Check the STO rates')->assertSee('never shown on the website')->assertSee('123.45')->assertSee('Save these STO rates');
        $this->assertSame(0, DB::table('hotel_room_sto_rates')->count(), 'checking saves nothing');

        $this->post(route('admin.inventory.rate-sheets.confirm', [$hotel, basename($location)]))->assertRedirect()->assertSessionHas('status');

        $beach = $this->roomId($hotel, 'Beachfront Rooms');
        $this->assertSame(4, DB::table('hotel_room_sto_rates')->where('category_id', $beach)->count());
        $this->assertSame(123.45, $this->amount($beach, 'Peak', 'Bed', 'Single', 'hotel_room_sto_rates'));
        $this->assertSame('01-01/02-29,07-01/08-31,12-14/12-31', DB::table('hotel_room_sto_rates')->where('category_id', $beach)->where('season', 'Peak')->value('season_ranges'));
        $this->assertSame($rackBefore, DB::table('hotel_room_rates')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all(), 'rack rates are untouched');
        $this->assertSame(6, DB::table('hotel_room_categories')->where('hotel_id', $hotel)->count());

        // Uploading again replaces the room's STO rates.
        $rows = [self::HEADER, ['beachfront rooms', '', 'Peak', '1 Jan - 29 Feb, 1 Jul - 31 Aug, 14 Dec - 31 Dec', 'Bed & Breakfast', 111.11, '', '']];
        [$location] = $this->preview($hotel, $rows, 'sto');
        $this->post(route('admin.inventory.rate-sheets.confirm', [$hotel, basename($location)]))->assertRedirect();
        $this->assertSame(1, DB::table('hotel_room_sto_rates')->where('category_id', $beach)->count());
        $this->assertSame(111.11, $this->amount($beach, 'Peak', 'Bed', 'Single', 'hotel_room_sto_rates'));
    }

    public function test_sto_rates_never_appear_on_a_public_page(): void
    {
        $hotel = $this->installPongwe();
        $this->installSto();
        $this->travelTo(Carbon::parse('2026-12-20 11:00', 'Africa/Dar_es_Salaam'));
        $beach = $this->roomId($hotel, 'Beachfront Rooms');
        DB::table('hotel_room_sto_rates')->insert([
            'category_id' => $beach, 'season' => 'Peak', 'season_order' => 0, 'season_dates' => '1 Jan - 29 Feb, 1 Jul - 31 Aug, 14 Dec - 31 Dec',
            'season_ranges' => '01-01/02-29,07-01/08-31,12-14/12-31', 'board' => 'Bed & Breakfast', 'occupancy' => 'Single', 'occupancy_order' => 0, 'amount' => 271.83, 'currency' => 'USD',
        ]);

        foreach (['/details/hotels/'.$hotel, '/hotels', '/search/hotels?destination=Zanzibar&checkin=2026-12-21&checkout=2026-12-23&adults=2'] as $url) {
            $body = $this->get($url)->getContent();
            $this->assertStringNotContainsString('271.83', $body, $url);
        }
    }

    public function test_only_the_staff_rate_importer_and_the_admin_screens_touch_the_sto_table(): void
    {
        $users = fn (string $needle, array $folders): array => collect($folders)
            ->flatMap(fn (string $folder) => iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS))))
            ->filter(fn (\SplFileInfo $file): bool => $file->isFile() && str_contains((string) file_get_contents($file->getPathname()), $needle))
            ->map(fn (\SplFileInfo $file): string => str_replace(base_path().'/', '', $file->getPathname()))
            ->sort()->values()->all();

        // The table's name appears in the importer alone: no page, controller, model or other service reads it.
        $this->assertSame(['app/Services/HotelRateImport.php'], $users('hotel_room_sto_rates', ['app', 'resources', 'routes']));
        // The importer is used by the two admin controllers only, never by a public page.
        $this->assertSame([
            'app/Http/Controllers/Admin/HotelRateSheetController.php',
            'app/Http/Controllers/Admin/ManagedInventoryController.php',
            'app/Services/HotelRateImport.php',
        ], $users('HotelRateImport', ['app', 'resources', 'routes']));
    }

    public function test_sto_rates_are_shown_in_admin_only_to_staff_who_may_edit_hotels(): void
    {
        $hotel = $this->installPongwe();
        $this->installSto();
        $beach = $this->roomId($hotel, 'Beachfront Rooms');
        DB::table('hotel_room_sto_rates')->insert([
            'category_id' => $beach, 'season' => 'Peak', 'season_order' => 0, 'season_dates' => null, 'season_ranges' => null, 'board' => 'Bed & Breakfast',
            'occupancy' => 'Single', 'occupancy_order' => 0, 'amount' => 271.83, 'currency' => 'USD',
        ]);

        $this->actingAs($this->staff(9))->get('/admin/inventory/hotels/'.$hotel)->assertOk()->assertSee('STO rates saved for this hotel')->assertSee('271.83');
        $this->actingAs($this->staff(10))->get('/admin/inventory/hotels/'.$hotel)->assertOk()->assertDontSee('271.83')->assertDontSee('STO rates saved for this hotel');
    }

    public function test_sto_rates_for_a_room_the_hotel_does_not_have_are_an_error_that_names_the_rooms(): void
    {
        $hotel = $this->installPongwe();
        $this->installSto();
        $this->actingAs($this->staff());

        [, $page] = $this->preview($hotel, [self::HEADER, ['Presidential Suite', '', 'Peak', '', 'Bed & Breakfast', 100, 120, '']], 'sto');

        $page->assertSee('"Presidential Suite" is not a room of this hotel yet')->assertSee('Beachfront Rooms, Garden View Rooms');
        $this->assertSame(0, DB::table('hotel_room_sto_rates')->count());
    }

    public function test_sto_prices_above_the_rack_price_are_flagged_but_do_not_stop_the_upload(): void
    {
        $hotel = $this->installPongwe();
        $this->installSto();
        $rows = [
            self::HEADER,
            ['Beachfront Rooms', '', 'Peak', '1 Jan - 29 Feb, 1 Jul - 31 Aug, 14 Dec - 31 Dec', 'Bed & Breakfast', 900, 300, ''],
            ['Beachfront Rooms', '', 'Mid', '1 May - 15 May', 'Bed & Breakfast', 100, '', ''],
        ];

        $plan = HotelRateImport::plan($rows, $hotel, 'sto', 'USD');

        $this->assertSame([], $plan['errors']);
        $this->assertCount(2, $plan['warnings']);
        $this->assertStringContainsString('the STO price for Single (Peak, Bed & Breakfast) (900) is higher than the rack price (368)', $plan['warnings'][0]);
        $this->assertStringContainsString('the STO price for Single (Mid, Bed & Breakfast) has no rack price to compare with', $plan['warnings'][1]);
    }

    public function test_the_sto_upload_is_off_until_its_table_exists(): void
    {
        $hotel = $this->installPongwe();
        $this->actingAs($this->staff());

        $page = $this->get('/admin/inventory/hotels/'.$hotel)->assertOk();
        $page->assertSee('Fill rates from a spreadsheet')->assertSee('STO rates can be uploaded once the table for them has been added')
            ->assertDontSee('Download the STO rates');
        $this->assertMatchesRegularExpression('/id="rate-type-sto"[^>]*disabled/', $page->getContent());

        $this->upload($hotel, [self::HEADER, ['Beachfront Rooms', '', 'Peak', '', 'Bed & Breakfast', 100, 120, '']], 'sto')->assertSessionHasErrors('rate_sheet');
        $this->get(route('admin.inventory.rate-sheets.template', [$hotel, 'type' => 'sto']))->assertSessionHasErrors('rate_sheet');
        $this->assertFalse(Schema::hasTable('hotel_room_sto_rates'));
        // Rack rates still work without it.
        $this->upload($hotel, $this->rack($hotel))->assertRedirect();
    }

    public function test_the_sto_download_starts_from_the_rack_layout_with_empty_prices(): void
    {
        $hotel = $this->installPongwe();
        $this->installSto();
        $this->actingAs($this->staff());

        $response = $this->get(route('admin.inventory.rate-sheets.template', [$hotel, 'type' => 'sto']))->assertOk();
        $this->assertStringContainsString('pongwe-beach-hotel-sto-rates-to-fill.csv', (string) $response->headers->get('content-disposition'));
        $body = $response->streamedContent();
        $this->assertStringContainsString('Beachfront Rooms,"Per room, per night",13,Peak,"1 Jan - 29 Feb, 1 Jul - 31 Aug, 14 Dec - 31 Dec",Bed & Breakfast,,,,,,,,', $body);
        $this->assertStringNotContainsString('368', $body, 'rack prices are not copied into the STO sheet');
    }

    // ----- access and the page -----

    public function test_only_staff_with_hotel_permission_can_use_the_upload_and_a_sheet_belongs_to_who_uploaded_it(): void
    {
        $hotel = $this->installPongwe();
        $sheet = [self::HEADER, ['Cliff House', 1, 'All year', '', 'Bed & Breakfast', 100, 120, '']];

        $this->upload($hotel, $sheet)->assertRedirect(route('login'));
        $this->get(route('admin.inventory.rate-sheets.template', [$hotel, 'type' => 'rack']))->assertRedirect(route('login'));

        $this->actingAs($this->staff(8));
        $this->upload($hotel, $sheet)->assertForbidden();
        $this->get(route('admin.inventory.rate-sheets.template', [$hotel, 'type' => 'rack']))->assertForbidden();

        $this->actingAs($this->staff(10));
        $this->upload($hotel, $sheet)->assertForbidden();

        $this->actingAs($this->staff());
        [$location] = $this->preview($hotel, $sheet);
        $token = basename($location);

        $this->actingAs($this->staff(9));
        $this->get($location)->assertRedirect(route('admin.inventory.edit', ['hotels', $hotel]).'#rate-sheets');
        $this->post(route('admin.inventory.rate-sheets.confirm', [$hotel, $token]))->assertSessionHasErrors('rate_sheet');
        $this->assertSame(0, DB::table('hotel_room_categories')->where('name', 'Cliff House')->count());
        $this->actingAs($this->staff());
        $this->get(route('admin.inventory.rate-sheets.review', [$hotel + 1, $token]))->assertNotFound();
    }

    public function test_the_upload_is_checked_for_a_missing_file_a_wrong_type_and_a_bad_currency(): void
    {
        $hotel = $this->installPongwe();
        $this->actingAs($this->staff());

        $this->post(route('admin.inventory.rate-sheets.preview', $hotel), ['rate_type' => 'rack', 'currency' => 'USD'])->assertSessionHasErrors('rate_sheet');
        $this->post(route('admin.inventory.rate-sheets.preview', $hotel), ['rate_type' => 'rack', 'currency' => 'US', 'sheet' => $this->csv([self::HEADER])])->assertSessionHasErrors('rate_sheet');
        $this->post(route('admin.inventory.rate-sheets.preview', $hotel), ['rate_type' => 'rack', 'currency' => 'USD', 'sheet' => UploadedFile::fake()->create('rates.pdf', 10, 'application/pdf')])->assertSessionHasErrors('rate_sheet');
        $this->post(route('admin.inventory.rate-sheets.preview', $hotel + 40), ['rate_type' => 'rack', 'currency' => 'USD', 'sheet' => $this->csv([self::HEADER])])->assertNotFound();
        $this->assertSame(142, DB::table('hotel_room_rates')->count());
    }

    public function test_the_rack_rate_contracts_section_leads_with_the_upload_and_keeps_the_older_forms(): void
    {
        $hotel = $this->installPongwe();
        $this->actingAs($this->staff());

        $page = $this->get('/admin/inventory/hotels/'.$hotel)->assertOk();

        $page->assertSee('Rack-rate contracts')
            ->assertSee('Fill rates from a spreadsheet')
            ->assertSee('Check the file')
            ->assertSee('Download the rack rates now saved')
            ->assertSee('Per-person contract lines')
            ->assertSee('Create a rate contract')
            ->assertSee('Add rate line');
        $content = $page->getContent();
        $this->assertLessThan(strpos($content, 'Create a rate contract'), strpos($content, 'Fill rates from a spreadsheet'));
        $this->assertStringContainsString('value="USD"', substr($content, strpos($content, 'id="rate-sheet-currency"'), 200), 'the currency starts as the one the rates are in');
    }
}
