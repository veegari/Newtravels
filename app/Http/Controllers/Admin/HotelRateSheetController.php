<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUserRole;
use App\Services\HotelRateImport;
use App\Services\HotelRoomCategories;
use App\Support\RateSheetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff fill the rates of a hotel from a spreadsheet: upload it, see every price that would be saved, then
 * confirm. Rack rates become the rooms of the hotel page; STO rates are kept for staff only (see HotelRateImport).
 * An uploaded sheet is kept in the staff member's session between "check" and "confirm" and nowhere else.
 */
class HotelRateSheetController extends Controller
{
    private const SESSION_KEY = 'rate_sheets';

    private const KEEP_SHEETS = 3;

    /** Reads the uploaded sheet and shows what would change. Nothing is saved here. */
    public function preview(Request $request, int $hotelId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        $this->hotel($hotelId);

        $type = $request->input('rate_type') === HotelRateImport::STO ? HotelRateImport::STO : HotelRateImport::RACK;
        $currency = strtoupper(trim((string) $request->input('currency', 'USD')));
        $file = $request->file('sheet');
        if ($type === HotelRateImport::STO && ! HotelRateImport::stoReady()) {
            $this->fail($hotelId, 'STO rates cannot be saved yet: the table for them has not been created on this site.');
        }
        if ($file === null || ! $file->isValid()) {
            $this->fail($hotelId, 'Choose the rate sheet to upload (a CSV or Excel .xlsx file).');
        }
        if ($file->getSize() > 2 * 1024 * 1024) {
            $this->fail($hotelId, 'The file is larger than 2 MB. A rate sheet is much smaller: check that it is the right file.');
        }
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            $this->fail($hotelId, 'The currency must be three letters, for example USD.');
        }

        try {
            $rows = RateSheetReader::read($file->getRealPath(), $file->getClientOriginalName());
        } catch (RuntimeException $e) {
            $this->fail($hotelId, $e->getMessage());
        }

        $token = Str::random(32);
        $sheets = array_slice((array) session(self::SESSION_KEY, []), -(self::KEEP_SHEETS - 1), null, true);
        $sheets[$token] = [
            'hotel_id' => $hotelId, 'user_id' => (string) Auth::id(), 'type' => $type, 'currency' => $currency,
            'file' => Str::limit(preg_replace('/[^\p{L}\p{N} ._-]/u', '', $file->getClientOriginalName()) ?: 'rate sheet', 80, ''),
            'rows' => $rows,
        ];
        session([self::SESSION_KEY => $sheets]);

        return redirect()->route('admin.inventory.rate-sheets.review', [$hotelId, $token]);
    }

    /** The preview: every room and price of the sheet, what is new, what changes and what is removed. */
    public function review(int $hotelId, string $token): View|RedirectResponse
    {
        $this->authorizeHotels('edit');
        $hotel = $this->hotel($hotelId);
        $sheet = $this->sheet($hotelId, $token);
        if ($sheet === null) {
            return $this->expired($hotelId);
        }

        $plan = HotelRateImport::plan($sheet['rows'], $hotelId, $sheet['type'], $sheet['currency'], $this->permits('add'));

        return view('admin.inventory.rate-sheet-review', [
            'item' => $hotel, 'plan' => $plan, 'token' => $token, 'file' => $sheet['file'], 'module' => 'hotels',
        ]);
    }

    /** Saves the sheet. It is checked again first, in case the hotel changed since the preview. */
    public function confirm(int $hotelId, string $token): RedirectResponse
    {
        $this->authorizeHotels('edit');
        $this->hotel($hotelId);
        $sheet = $this->sheet($hotelId, $token);
        if ($sheet === null) {
            return $this->expired($hotelId);
        }

        $plan = HotelRateImport::plan($sheet['rows'], $hotelId, $sheet['type'], $sheet['currency'], $this->permits('add'));
        if ($plan['errors'] !== []) {
            return redirect()->route('admin.inventory.rate-sheets.review', [$hotelId, $token]);
        }

        $message = HotelRateImport::apply($plan, $hotelId);
        $sheets = (array) session(self::SESSION_KEY, []);
        unset($sheets[$token]);
        session([self::SESSION_KEY => $sheets]);

        return redirect()->to(route('admin.inventory.edit', ['hotels', $hotelId]).'#rate-sheets')->with('status', $message);
    }

    /** A CSV of the rates saved now (or an empty template), in the layout that can be uploaded again. */
    public function template(Request $request, int $hotelId): StreamedResponse|RedirectResponse
    {
        $this->authorizeHotels('edit');
        $hotel = $this->hotel($hotelId);
        $type = $request->query('type') === HotelRateImport::STO ? HotelRateImport::STO : HotelRateImport::RACK;
        if ($type === HotelRateImport::STO && ! HotelRateImport::stoReady()) {
            $this->fail($hotelId, 'STO rates cannot be saved yet: the table for them has not been created on this site.');
        }

        $sheet = HotelRateImport::sheetFor($hotelId, $type);
        $blankSto = $type === HotelRateImport::STO && ! HotelRateImport::hasSto($hotelId);

        return response()->streamDownload(function () use ($sheet): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($sheet as $row) {
                fwrite($out, implode(',', array_map(fn ($cell): string => self::csvCell(self::safeCell((string) $cell)), $row))."\n");
            }
            fclose($out);
        }, HotelRateImport::fileName((string) $hotel->name, $type, $blankSto), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** One CSV field: in quotes only when it has to be (a comma, a quote or a line break in it). */
    private static function csvCell(string $cell): string
    {
        return preg_match('/[",\r\n]/', $cell) || $cell !== trim($cell) ? '"'.str_replace('"', '""', $cell).'"' : $cell;
    }

    /** A text cell that Excel would read as a formula gets a leading apostrophe so it stays text. */
    private static function safeCell(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], ['=', '+', '@'], true) ? "'".$cell : $cell;
    }

    /** @return array<string, mixed>|null */
    private function sheet(int $hotelId, string $token): ?array
    {
        $sheet = ((array) session(self::SESSION_KEY, []))[$token] ?? null;
        if (! is_array($sheet) || (int) $sheet['hotel_id'] !== $hotelId || (string) $sheet['user_id'] !== (string) Auth::id()) {
            return null;
        }

        return $sheet;
    }

    private function expired(int $hotelId): RedirectResponse
    {
        return redirect()->to(route('admin.inventory.edit', ['hotels', $hotelId]).'#rate-sheets')
            ->withErrors(['rate_sheet' => 'That upload is no longer available (it expires when you sign out or after a while). Upload the file again.']);
    }

    private function fail(int $hotelId, string $message): never
    {
        throw ValidationException::withMessages(['rate_sheet' => $message])
            ->redirectTo(route('admin.inventory.edit', ['hotels', $hotelId]).'#rate-sheets');
    }

    private function hotel(int $hotelId): object
    {
        abort_unless(HotelRoomCategories::ready(), 404);
        $hotel = DB::table('hotels')->where('id', $hotelId)->first();
        abort_unless($hotel, 404);

        return $hotel;
    }

    private function authorizeHotels(string $permission): void
    {
        abort_unless($this->permits($permission), 403);
    }

    private function permits(string $permission): bool
    {
        if (! Auth::check() || Auth::user()->user_type === 'Customer' || (string) Auth::user()->status !== '1') {
            return false;
        }
        $raw = LegacyUserRole::query()->where('type_name', Auth::user()->user_type)->value('permissions');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $modulePermissions = is_array($decoded) ? ($decoded['hotels'] ?? []) : [];

        return is_array($modulePermissions) && array_key_exists($permission, $modulePermissions)
            && $modulePermissions[$permission] !== false && $modulePermissions[$permission] !== null;
    }
}
