<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUserRole;
use App\Services\HotelRoomCategories;
use App\Services\HotelRoomEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;

/**
 * Staff add, change and remove the rooms of a hotel that publishes room rates (a room name with its guest-count
 * categories and their prices), and add and remove the photos of each room.
 */
class HotelRoomCategoryAdminController extends \Illuminate\Routing\Controller
{
    public function store(Request $request, int $hotelId): RedirectResponse
    {
        $this->authorizeHotels('add');
        $this->hotel($hotelId);
        $data = $request->validate([
            'occupancy_images' => ['nullable', 'array', 'max:20'], 'occupancy_images.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'room_images' => ['nullable', 'array', 'max:12'], 'room_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'amenities' => ['nullable', 'array'], 'amenities.*' => ['integer', 'distinct', 'exists:hotels_settings,id'],
            'new_amenities' => ['nullable', 'array'], 'new_amenities.*' => ['nullable', 'string', 'max:100'],
        ]);
        $id = HotelRoomEditor::create($hotelId, HotelRoomEditor::parse($request->all(), $hotelId));
        $this->syncCategoryAmenities($id, $data['amenities'] ?? [], $data['new_amenities'] ?? []);
        $this->saveRoomImages($request, $hotelId, $id, $data['room_images'] ?? [], $request->file('occupancy_images', []));

        return redirect()->to(route('admin.inventory.edit', ['hotels', $hotelId]).'#room-'.$id)
            ->with('status', 'Room added with its details and photos.');
    }

    public function update(Request $request, int $hotelId, int $categoryId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        $this->category($hotelId, $categoryId);
        $data = $request->validate([
            'occupancy_images' => ['nullable', 'array', 'max:20'], 'occupancy_images.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'room_images' => ['nullable', 'array', 'max:12'], 'room_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'amenities' => ['nullable', 'array'], 'amenities.*' => ['integer', 'distinct', 'exists:hotels_settings,id'],
            'new_amenities' => ['nullable', 'array'], 'new_amenities.*' => ['nullable', 'string', 'max:100'],
        ]);
        HotelRoomEditor::update($categoryId, HotelRoomEditor::parse($request->all(), $hotelId, $categoryId));
        $this->syncCategoryAmenities($categoryId, $data['amenities'] ?? [], $data['new_amenities'] ?? []);
        $this->saveRoomImages($request, $hotelId, $categoryId, $data['room_images'] ?? [], $request->file('occupancy_images', []));

        return redirect()->to(route('admin.inventory.edit', ['hotels', $hotelId]).'#room-'.$categoryId)
            ->with('status', 'Room details, amenities, rates and any new photos saved.');
    }

    public function destroy(int $hotelId, int $categoryId): RedirectResponse
    {
        $this->authorizeHotels('delete');
        $category = $this->category($hotelId, $categoryId);
        HotelRoomEditor::delete($categoryId);

        return redirect()->to(route('admin.inventory.edit', ['hotels', $hotelId]).'#managed-rooms')
            ->with('status', $category->name.' was removed with its rates and photos.');
    }

    public function storeImages(Request $request, int $hotelId, int $categoryId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        $category = $this->category($hotelId, $categoryId);
        $data = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:12'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $this->saveRoomImages($request, $hotelId, $categoryId, $data['images']);

        return back()->with('status', 'Photos added to '.$category->name.'.');
    }

    public function destroyImage(int $hotelId, int $categoryId, int $imageId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        $this->category($hotelId, $categoryId);
        $image = DB::table('hotel_room_category_images')->where('id', $imageId)->where('category_id', $categoryId)->first();
        abort_unless($image, 404);

        if (str_starts_with((string) $image->img, 'inventory/')) {
            Storage::disk('public')->delete($image->img);
        }
        DB::table('hotel_room_category_images')->where('id', $imageId)->delete();

        return back()->with('status', 'Photo removed.');
    }

    private function syncCategoryAmenities(int $categoryId, array $amenityIds, array $newAmenities): void
    {
        if (! Schema::hasTable('hotel_room_category_amenities')) return;
        $ids = array_map('intval', $amenityIds);
        if ($ids && DB::table('hotels_settings')->whereIn('id', $ids)->where('setting_type', '!=', 'room_amenities')->exists()) {
            abort(422, 'Choose valid room amenities.');
        }

        foreach ($newAmenities as $name) {
            $name = trim((string) $name);
            if ($name === '') continue;
            $existing = DB::table('hotels_settings')->where('setting_type', 'room_amenities')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');
            if ($existing) {
                $ids[] = (int) $existing;
                continue;
            }
            $id = ((int) DB::table('hotels_settings')->max('id')) + 1;
            DB::table('hotels_settings')->insert(['id' => $id, 'setting_type' => 'room_amenities', 'name' => $name]);
            $ids[] = $id;
        }

        DB::table('hotel_room_category_amenities')->where('category_id', $categoryId)->delete();
        $ids = array_values(array_unique($ids));
        if ($ids) {
            DB::table('hotel_room_category_amenities')->insert(array_map(
                fn (int $amenityId): array => ['category_id' => $categoryId, 'amenity_id' => $amenityId],
                $ids
            ));
        }
    }

    private function saveRoomImages(Request $request, int $hotelId, int $categoryId, array $images, array $occupancyImages = []): void
    {
        $directory = 'inventory/hotels/'.$hotelId.'/rooms/'.$categoryId;

        // Each occupancy (Single, Double, Triple, etc.) has its own main image.
        // All of these images remain in the same room-category gallery.
        foreach ($occupancyImages as $index => $image) {
            if (! $image) continue;
            $occupancy = trim((string) $request->input("categories.{$index}.label", ''));
            if ($occupancy === '') continue;

            $path = $image->store($directory, 'public');
            $existingMain = DB::table('hotel_room_category_images')
                ->where('category_id', $categoryId)->where('occupancy', $occupancy)->first();

            if ($existingMain) {
                if (str_starts_with((string) $existingMain->img, 'inventory/')) {
                    Storage::disk('public')->delete($existingMain->img);
                }
                DB::table('hotel_room_category_images')->where('id', $existingMain->id)->update([
                    'img' => $path, 'sort_order' => 0,
                ]);
            } else {
                DB::table('hotel_room_category_images')->insert([
                    'category_id' => $categoryId, 'img' => $path, 'occupancy' => $occupancy, 'sort_order' => 0,
                ]);
            }
        }

        $next = (int) (DB::table('hotel_room_category_images')->where('category_id', $categoryId)->max('sort_order') ?? -1) + 1;
        foreach ($images as $image) {
            $path = $image->store($directory, 'public');
            DB::table('hotel_room_category_images')->insert([
                'category_id' => $categoryId, 'img' => $path, 'occupancy' => null, 'sort_order' => $next++,
            ]);
        }
    }

    private function hotel(int $hotelId): void
    {
        abort_unless(HotelRoomCategories::ready(), 404);
        abort_unless(DB::table('hotels')->where('id', $hotelId)->exists(), 404);
    }

    private function category(int $hotelId, int $categoryId): object
    {
        abort_unless(HotelRoomCategories::ready(), 404);
        $category = DB::table('hotel_room_categories')->where('id', $categoryId)->where('hotel_id', $hotelId)->first();
        abort_unless($category, 404);

        return $category;
    }

    private function authorizeHotels(string $permission): void
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer' && (string) Auth::user()->status === '1', 403);
        $raw = LegacyUserRole::query()->where('type_name', Auth::user()->user_type)->value('permissions');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $modulePermissions = is_array($decoded) ? ($decoded['hotels'] ?? []) : [];
        abort_unless(is_array($modulePermissions) && array_key_exists($permission, $modulePermissions)
            && $modulePermissions[$permission] !== false && $modulePermissions[$permission] !== null, 403);
    }
}
