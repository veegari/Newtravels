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
        $data = $request->validate(['room_images' => ['nullable', 'array', 'max:12'], 'room_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $id = HotelRoomEditor::create($hotelId, HotelRoomEditor::parse($request->all(), $hotelId));
        $this->saveRoomImages($request, $hotelId, $id, $data['room_images'] ?? []);

        return redirect()->to(route('admin.inventory.edit', ['hotels', $hotelId]).'#room-'.$id)
            ->with('status', 'Room added with its details and photos.');
    }

    public function update(Request $request, int $hotelId, int $categoryId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        $this->category($hotelId, $categoryId);
        $data = $request->validate(['room_images' => ['nullable', 'array', 'max:12'], 'room_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        HotelRoomEditor::update($categoryId, HotelRoomEditor::parse($request->all(), $hotelId, $categoryId));
        $this->saveRoomImages($request, $hotelId, $categoryId, $data['room_images'] ?? []);

        return redirect()->to(route('admin.inventory.edit', ['hotels', $hotelId]).'#room-'.$categoryId)
            ->with('status', 'Room details, rates and any new photos saved.');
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

    private function saveRoomImages(Request $request, int $hotelId, int $categoryId, array $images): void
    {
        $existing = DB::table('hotel_room_category_images')->where('category_id', $categoryId);
        $next = $existing->exists() ? ((int) $existing->max('sort_order')) + 1 : 0;
        foreach ($images as $image) {
            $path = $image->store('inventory/hotels/'.$hotelId.'/rooms/'.$categoryId, 'public');
            DB::table('hotel_room_category_images')->insert([
                'category_id' => $categoryId,
                'img' => $path,
                'sort_order' => $next++,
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
