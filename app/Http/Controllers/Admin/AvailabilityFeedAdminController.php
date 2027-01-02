<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUserRole;
use App\Services\AvailabilityFeeds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * iCal availability calendars of a hotel record: one for the whole property and, for hotels with room
 * categories, one per room category. They are only used to check availability. Uses the same "hotels"
 * staff permission as the rest of hotel administration (a vacation rental is a hotel record).
 */
class AvailabilityFeedAdminController extends Controller
{
    /** Check the pasted address by reading it, then save it. */
    public function store(Request $request, int $hotelId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        abort_unless(AvailabilityFeeds::ready() && DB::table('hotels')->where('id', $hotelId)->exists(), 404);

        $data = $request->validate([
            'room_category_id' => ['required', 'integer', 'min:0'],
            'url' => ['required', 'string', 'max:2000'],
        ], ['url.required' => 'Paste the iCal link first.']);

        try {
            AvailabilityFeeds::save($hotelId, (int) $data['room_category_id'], $data['url']);
        } catch (InvalidArgumentException $exception) {
            return $this->back($hotelId)->with('availability_error', $exception->getMessage());
        }

        return $this->back($hotelId)->with('availability_status', 'Calendar saved. It was read successfully and will be checked again automatically.');
    }

    public function refresh(int $hotelId, int $feedId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        $feed = AvailabilityFeeds::find($hotelId, $feedId);
        abort_unless($feed, 404);

        $problem = AvailabilityFeeds::refresh($feed);

        return $problem === null
            ? $this->back($hotelId)->with('availability_status', 'Calendar read again just now.')
            : $this->back($hotelId)->with('availability_error', $problem);
    }

    public function destroy(int $hotelId, int $feedId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        abort_unless(AvailabilityFeeds::find($hotelId, $feedId), 404);

        AvailabilityFeeds::remove($hotelId, $feedId);

        return $this->back($hotelId)->with('availability_status', 'Calendar removed. Dates for this listing are confirmed by hand again.');
    }

    private function back(int $hotelId): RedirectResponse
    {
        return redirect()->to(route('admin.inventory.edit', ['hotels', $hotelId]).'#availability-calendars');
    }

    private function authorizeHotels(string $permission): void
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer' && (string) Auth::user()->status === '1', 403);
        $raw = LegacyUserRole::query()->where('type_name', Auth::user()->user_type)->value('permissions');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $permissions = is_array($decoded) ? ($decoded['hotels'] ?? []) : [];
        abort_unless(is_array($permissions) && array_key_exists($permission, $permissions)
            && $permissions[$permission] !== false && $permissions[$permission] !== null, 403);
    }
}
