<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class InventoryContentController extends \Illuminate\Routing\Controller
{
    public function updateHotelAmenities(Request $request, int $hotelId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'edit');
        abort_unless(DB::table('hotels')->where('id', $hotelId)->exists(), 404);
        $data = $request->validate(['amenities' => ['nullable', 'array'], 'amenities.*' => ['integer', 'distinct', 'exists:hotels_settings,id']]);
        $ids = collect($data['amenities'] ?? [])->map(fn ($id) => (int) $id)->all();
        abort_unless(! DB::table('hotels_settings')->whereIn('id', $ids)->where('setting_type', '!=', 'hotel_amenities')->exists(), 422);
        DB::transaction(function () use ($hotelId, $ids): void {
            DB::table('hotels_amenties_fk')->where('hotel_id', $hotelId)->delete();
            if ($ids) DB::table('hotels_amenties_fk')->insert(array_map(fn ($id) => ['hotel_id' => $hotelId, 'amenity_id' => $id], $ids));
        });
        return back()->with('status', 'Hotel amenities updated.');
    }

    public function updateTourLists(Request $request, int $tourId): RedirectResponse
    {
        $this->authorizeModule('tours', 'edit');
        abort_unless(DB::table('tours')->where('id', $tourId)->exists(), 404);
        $data = $request->validate([
            'inclusions' => ['nullable', 'array'], 'inclusions.*' => ['integer', 'distinct', 'exists:tours_inclusions,inclusions_id'],
            'exclusions' => ['nullable', 'array'], 'exclusions.*' => ['integer', 'distinct', 'exists:tours_exclusions,exclusions_id'],
            'new_inclusion' => ['nullable', 'string', 'max:255'],
            'new_exclusion' => ['nullable', 'string', 'max:255'],
        ]);
        DB::transaction(function () use ($data, $tourId): void {
            $inclusions = collect($data['inclusions'] ?? []);
            $exclusions = collect($data['exclusions'] ?? []);
            if (filled($data['new_inclusion'] ?? null)) $inclusions->push($this->findOrCreateLookup('tours_inclusions', 'inclusions_id', trim($data['new_inclusion'])));
            if (filled($data['new_exclusion'] ?? null)) $exclusions->push($this->findOrCreateLookup('tours_exclusions', 'exclusions_id', trim($data['new_exclusion'])));
            DB::table('tours_inclusions_rel')->where('tour_id', $tourId)->delete();
            DB::table('tours_exclusions_rel')->where('tour_id', $tourId)->delete();
            $inclusions = $inclusions->unique()->values()->all();
            $exclusions = $exclusions->unique()->values()->all();
            if ($inclusions) DB::table('tours_inclusions_rel')->insert(array_map(fn ($id) => ['tour_id' => $tourId, 'inclusions_id' => $id], $inclusions));
            if ($exclusions) DB::table('tours_exclusions_rel')->insert(array_map(fn ($id) => ['tour_id' => $tourId, 'exclusions_id' => $id], $exclusions));
        });
        return back()->with('status', 'Tour inclusions and exclusions updated.');
    }

    public function uploadGallery(Request $request, string $module, int $id): RedirectResponse
    {
        $this->authorizeModule($module, 'edit');
        abort_unless(in_array($module, ['hotels', 'tours', 'cars'], true), 404);
        abort_unless(DB::table($module)->where('id', $id)->exists(), 404);
        $data = $request->validate(['images' => ['required', 'array', 'min:1', 'max:12'], 'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        foreach ($data['images'] as $image) {
            $path = $image->storePublicly('inventory/'.$module.'/'.$id.'/gallery', 'public');
            if ($module === 'hotels') {
                $this->insertLegacyRow('hotels_images', [
                    'img' => $path, 'hotel_id' => (string) $id,
                    'image_created_at' => now(), 'order' => (string) (DB::table('hotels_images')->where('hotel_id', $id)->count()),
                ]);
            } elseif ($module === 'tours') {
                $this->insertLegacyRow('tours_images', [
                    'img' => $path, 'tour_id' => (string) $id,
                    'image_created_at' => now(), 'order' => (string) (DB::table('tours_images')->where('tour_id', $id)->count()),
                ]);
            } else {
                DB::table('car_images')->insert([
                    'car_id' => $id, 'img' => $path,
                    'sort_order' => DB::table('car_images')->where('car_id', $id)->count(),
                ]);
            }
        }
        return back()->with('status', 'Gallery images uploaded.');
    }

    public function deleteGalleryImage(Request $request, string $module, int $id, int $imageId): RedirectResponse
    {
        $this->authorizeModule($module, 'edit');
        $table = match ($module) { 'hotels' => 'hotels_images', 'tours' => 'tours_images', 'cars' => 'car_images', default => abort(404) };
        $owner = match ($module) { 'hotels' => 'hotel_id', 'tours' => 'tour_id', 'cars' => 'car_id' };
        $image = DB::table($table)->where('id', $imageId)->where($owner, (string) $id)->first();
        abort_unless($image, 404);
        if (str_starts_with((string) $image->img, 'inventory/')) Storage::disk('public')->delete($image->img);
        abort_unless(str_starts_with((string) $image->img, 'inventory/'), 403, 'Legacy gallery files are read-only in this manager.');
        DB::table($table)->where('id', $imageId)->delete();
        return back()->with('status', 'Gallery image removed.');
    }

    public function saveTranslation(Request $request, string $module, int $id): RedirectResponse
    {
        $this->authorizeModule($module, 'edit');
        abort_unless(in_array($module, ['hotels', 'tours', 'cars'], true), 404);
        abort_unless(DB::table($module)->where('id', $id)->exists(), 404);
        $data = $request->validate([
            'language_id' => ['required', 'integer', 'exists:languages,id'],
            'name' => ['nullable', 'string', 'max:255'],
            'desc' => ['nullable', 'string', 'max:20000'],
            'policy' => ['nullable', 'string', 'max:20000'],
        ]);
        abort_unless(DB::table('languages')->where('id', $data['language_id'])->where('status', '1')->exists(), 422);
        $table = $module.'_translations';
        $foreign = match ($module) { 'hotels' => 'hotel_id', 'tours' => 'tour_id', 'cars' => 'car_id' };
        $existing = DB::table($table)->where($foreign, $id)->where('language_id', $data['language_id'])->first();
        if ($existing) {
            DB::table($table)->where('id', $existing->id)->update(collect($data)->except('language_id')->all());
        } else {
            $row = [$foreign => $id, 'language_id' => $data['language_id'], 'name' => $data['name'] ?? null, 'desc' => $data['desc'] ?? null, 'policy' => $data['policy'] ?? null];
            if ($module !== 'cars') $this->insertLegacyRow($table, $row);
            else DB::table($table)->insert($row);
        }
        return back()->with('status', 'Translation saved.');
    }

    public function uploadManagedRoomImages(Request $request, int $hotelId, int $roomId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'edit');
        $room = DB::table('hotels_rooms')->where('id', $roomId)->where('hotel_id', $hotelId)
            ->where('room_desc', 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.')
            ->first();
        abort_unless($room, 404);
        $data = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:12'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        foreach ($data['images'] as $image) {
            $path = $image->store('inventory/hotels/'.$hotelId.'/managed-rooms/'.$roomId, 'public');
            DB::table('hotel_managed_room_images')->insert([
                'room_id' => $roomId, 'img' => $path,
                'sort_order' => DB::table('hotel_managed_room_images')->where('room_id', $roomId)->count(),
                'created_at' => now(),
            ]);
        }
        return back()->with('status', 'Managed room photos uploaded.');
    }

    public function deleteManagedRoomImage(int $hotelId, int $roomId, int $imageId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'edit');
        $room = DB::table('hotels_rooms')->where('id', $roomId)->where('hotel_id', $hotelId)
            ->where('room_desc', 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms.')
            ->first();
        abort_unless($room, 404);
        $photo = DB::table('hotel_managed_room_images')->where('id', $imageId)->where('room_id', $roomId)->first();
        abort_unless($photo, 404);
        if (str_starts_with((string) $photo->img, 'inventory/')) Storage::disk('public')->delete($photo->img);
        DB::table('hotel_managed_room_images')->where('id', $imageId)->where('room_id', $roomId)->delete();
        return back()->with('status', 'Managed room photo removed.');
    }

    public function blockRoomDates(Request $request, int $hotelId, int $roomId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'edit');
        $room = DB::table('hotels_rooms')->where('id', $roomId)->where('hotel_id', $hotelId)
            ->where('room_desc', 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.')->first();
        abort_unless($room, 404);
        $data = $request->validate([
            'from_date' => ['required', 'date', 'after_or_equal:today'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $from = \Illuminate\Support\Carbon::parse($data['from_date']);
        $to = \Illuminate\Support\Carbon::parse($data['to_date']);
        abort_if($from->diffInDays($to) > 730, 422, 'A blocked period cannot exceed two years.');
        $rows = [];
        for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
            $rows[] = ['hotel_id' => $hotelId, 'room_id' => $roomId, 'blocked_date' => $date->toDateString(),
                'reason' => $data['reason'] ?? null, 'created_by' => Auth::id(), 'created_at' => now()];
        }
        DB::transaction(function () use ($hotelId, $roomId, $rows): void {
            DB::table('hotels_rooms')->where('id', $roomId)->where('hotel_id', $hotelId)->lockForUpdate()->first();
            DB::table('hotel_room_blocked_dates')->insertOrIgnore($rows);
        });
        return back()->with('status', 'Room blocked dates saved.');
    }

    public function unblockRoomDate(int $hotelId, int $roomId, int $blockedDateId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'edit');
        DB::table('hotel_room_blocked_dates')->where('id', $blockedDateId)->where('hotel_id', $hotelId)->where('room_id', $roomId)->delete();
        return back()->with('status', 'Blocked date removed.');
    }

    private function findOrCreateLookup(string $table, string $key, string $name): int
    {
        $lock = 'inventory-content-'.substr(sha1($table), 0, 20);
        $mysql = DB::connection()->getDriverName() === 'mysql';
        if ($mysql) {
            $result = DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lock]);
            abort_unless((int) ($result->acquired ?? 0) === 1, 503, 'Lookup creation is busy. Try again.');
        }
        try {
            $existing = DB::table($table)->where('name', $name)->value($key);
            if ($existing) return (int) $existing;
            $id = ((int) DB::table($table)->max($key)) + 1;
            DB::table($table)->insert([$key => $id, 'name' => $name]);
            return $id;
        } finally {
            if ($mysql) DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
        }
    }

    private function insertLegacyRow(string $table, array $row): void
    {
        $lock = 'inventory-content-'.substr(sha1($table), 0, 20);
        $mysql = DB::connection()->getDriverName() === 'mysql';
        if ($mysql) {
            $result = DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lock]);
            abort_unless((int) ($result->acquired ?? 0) === 1, 503, 'Inventory content creation is busy. Try again.');
        }
        try {
            $row['id'] = ((int) DB::table($table)->max('id')) + 1;
            DB::table($table)->insert($row);
        } finally {
            if ($mysql) DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
        }
    }

    private function authorizeModule(string $module, string $permission): void
    {
        abort_unless(in_array($module, ['hotels', 'tours', 'cars'], true), 404);
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer' && (string) Auth::user()->status === '1', 403);
        $raw = LegacyUserRole::query()->where('type_name', Auth::user()->user_type)->value('permissions');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $permissions = is_array($decoded) ? ($decoded[$module] ?? []) : [];
        abort_unless(is_array($permissions) && array_key_exists($permission, $permissions) && $permissions[$permission] !== false && $permissions[$permission] !== null, 403);
    }
}
