<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUserRole;
use App\Services\VacationRentalCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Vacation rental (bnb) details of a hotel record. Uses the same "hotels" staff
 * permissions as the rest of hotel administration: a vacation rental is a hotel record.
 */
class VacationRentalAdminController extends \Illuminate\Routing\Controller
{
    public function update(Request $request, int $hotelId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        abort_unless(VacationRentalCatalogue::ready() && DB::table('hotels')->where('id', $hotelId)->exists(), 404);

        $data = $request->validate(VacationRentalCatalogue::rules(true));
        $wasRental = VacationRentalCatalogue::details($hotelId) !== null;
        VacationRentalCatalogue::save($hotelId, $data);

        return redirect()->route('admin.inventory.edit', ['hotels', $hotelId])
            ->with('status', $wasRental ? 'Vacation rental details saved.' : 'This listing is now a vacation rental (bnb) and is no longer shown under Hotels.');
    }

    public function destroy(int $hotelId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        abort_unless(VacationRentalCatalogue::ready() && DB::table('hotels')->where('id', $hotelId)->exists(), 404);

        VacationRentalCatalogue::remove($hotelId);

        return redirect()->route('admin.inventory.edit', ['hotels', $hotelId])
            ->with('status', 'This listing is a regular hotel again. Its vacation rental details were removed.');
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
