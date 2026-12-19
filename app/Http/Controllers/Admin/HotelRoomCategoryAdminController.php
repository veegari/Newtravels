<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUserRole;
use App\Services\HotelRoomCategories;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Staff add and remove the photos of a hotel's room categories (the categories and rates come from the rate sheet). */
class HotelRoomCategoryAdminController extends \Illuminate\Routing\Controller
{
    public function storeImages(Request $request, int $hotelId, int $categoryId): RedirectResponse
    {
        $this->authorizeHotels('edit');
        $category = $this->category($hotelId, $categoryId);
        $data = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:12'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $existing = DB::table('hotel_room_category_images')->where('category_id', $categoryId);
        $next = $existing->exists() ? ((int) $existing->max('sort_order')) + 1 : 0;
        foreach ($data['images'] as $image) {
            $path = $image->store('inventory/hotels/'.$hotelId.'/rooms/'.$categoryId, 'public');
            DB::table('hotel_room_category_images')->insert(['category_id' => $categoryId, 'img' => $path, 'sort_order' => $next++]);
        }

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
