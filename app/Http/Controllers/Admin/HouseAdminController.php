<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUserRole;
use App\Services\HouseCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Staff screens for houses for rent and for sale: list, add, edit, photos.
 *
 * Staff permissions: a role's own "houses" permissions are used when it has them; until
 * roles have been given a "houses" entry, the "hotels" permissions of the role apply, so
 * nobody has to change roles in the live database for staff to start adding houses.
 * Houses are never hard-deleted: staff close a listing (rented or sold) or set it to draft.
 */
class HouseAdminController extends \Illuminate\Routing\Controller
{
    public function index(Request $request): View
    {
        $this->authorizeHouses('page_access');
        $ready = HouseCatalogue::ready();

        $filters = $request->validate([
            'purpose' => ['nullable', 'in:rent,sale'],
            'status' => ['nullable', 'in:draft,published,closed'],
            'q' => ['nullable', 'string', 'max:150'],
        ]);

        $houses = null;
        if ($ready) {
            $houses = DB::table('houses')
                ->when($filters['purpose'] ?? null, fn ($query, $purpose) => $query->where('purpose', $purpose))
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when(filled($filters['q'] ?? null), function ($query) use ($filters): void {
                    $term = '%'.addcslashes(trim($filters['q']), '%_\\').'%';
                    $query->where(fn ($inner) => $inner->where('title', 'like', $term)->orWhere('city', 'like', $term)->orWhere('area', 'like', $term));
                })
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString();
        }

        return view('admin.houses.index', [
            'ready' => $ready,
            'houses' => $houses,
            'filters' => $filters,
            'canAdd' => $this->allowed('add'),
        ]);
    }

    public function create(): View
    {
        $this->authorizeHouses('add');

        $ready = HouseCatalogue::ready();

        return view('admin.houses.create', ['ready' => $ready, 'house' => null, 'features' => [], 'cities' => $this->cities($ready)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeHouses('add');
        abort_unless(HouseCatalogue::ready(), 404);

        $data = $request->validate(HouseCatalogue::rules());

        $id = DB::transaction(function () use ($data): int {
            return (int) DB::table('houses')->insertGetId(HouseCatalogue::row($data) + [
                'created_by' => (int) Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->addPhotos($id, $data['images'] ?? []);

        return redirect()->route('admin.houses.edit', $id)->with('status', 'House #'.$id.' saved.');
    }

    public function edit(int $id): View
    {
        $this->authorizeHouses('page_access');
        $ready = HouseCatalogue::ready();
        abort_unless($ready, 404);

        $house = DB::table('houses')->where('id', $id)->first();
        abort_unless($house, 404);

        return view('admin.houses.edit', [
            'ready' => true,
            'house' => $house,
            'features' => HouseCatalogue::featureList($house->features),
            'cities' => $this->cities(true),
            'images' => DB::table('house_images')->where('house_id', $id)->orderBy('sort_order')->orderBy('id')->get(),
            'canEdit' => $this->allowed('edit'),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->authorizeHouses('edit');
        abort_unless(HouseCatalogue::ready() && DB::table('houses')->where('id', $id)->exists(), 404);

        $data = $request->validate(HouseCatalogue::rules());

        DB::table('houses')->where('id', $id)->update(HouseCatalogue::row($data) + ['updated_at' => now()]);
        $this->addPhotos($id, $data['images'] ?? []);

        return redirect()->route('admin.houses.edit', $id)->with('status', 'House #'.$id.' updated.');
    }

    public function destroyImage(int $id, int $imageId): RedirectResponse
    {
        $this->authorizeHouses('edit');
        abort_unless(HouseCatalogue::ready(), 404);

        $image = DB::table('house_images')->where('id', $imageId)->where('house_id', $id)->first();
        abort_unless($image, 404);

        // Only files this module stored are removed from disk.
        if (str_starts_with((string) $image->path, 'houses/')) {
            Storage::disk('public')->delete($image->path);
        }
        DB::table('house_images')->where('id', $imageId)->delete();

        $house = DB::table('houses')->where('id', $id)->first();
        if ($house && $house->cover_image === $image->path) {
            $next = DB::table('house_images')->where('house_id', $id)->orderBy('sort_order')->orderBy('id')->value('path');
            DB::table('houses')->where('id', $id)->update(['cover_image' => $next, 'updated_at' => now()]);
        }

        return back()->with('status', 'Photo removed.');
    }

    public function makeCover(int $id, int $imageId): RedirectResponse
    {
        $this->authorizeHouses('edit');
        abort_unless(HouseCatalogue::ready(), 404);

        $path = DB::table('house_images')->where('id', $imageId)->where('house_id', $id)->value('path');
        abort_unless($path, 404);

        DB::table('houses')->where('id', $id)->update(['cover_image' => $path, 'updated_at' => now()]);

        return back()->with('status', 'Cover photo changed.');
    }

    /** Suggestions for the city field: common cities plus the ones already used. */
    private function cities(bool $ready): array
    {
        $used = $ready ? DB::table('houses')->distinct()->orderBy('city')->pluck('city')->all() : [];

        return array_values(array_unique(array_merge(['Arusha', 'Dar es Salaam', 'Dodoma', 'Mwanza', 'Moshi', 'Mbeya', 'Zanzibar'], $used)));
    }

    /** @param  array<int, \Illuminate\Http\UploadedFile>  $images */
    private function addPhotos(int $houseId, array $images): void
    {
        if ($images === []) {
            return;
        }

        $order = (int) DB::table('house_images')->where('house_id', $houseId)->count();
        foreach ($images as $image) {
            $path = $image->store('houses/'.$houseId, 'public');
            DB::table('house_images')->insert([
                'house_id' => $houseId, 'path' => $path, 'sort_order' => $order++,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // The first photo becomes the cover until staff choose another one.
        if (blank(DB::table('houses')->where('id', $houseId)->value('cover_image'))) {
            DB::table('houses')->where('id', $houseId)->update([
                'cover_image' => DB::table('house_images')->where('house_id', $houseId)->orderBy('sort_order')->orderBy('id')->value('path'),
            ]);
        }
    }

    private function authorizeHouses(string $permission): void
    {
        abort_unless($this->allowed($permission), 403);
    }

    private function allowed(string $permission): bool
    {
        if (! Auth::check() || Auth::user()->user_type === 'Customer' || (string) Auth::user()->status !== '1') {
            return false;
        }

        $raw = LegacyUserRole::query()->where('type_name', Auth::user()->user_type)->value('permissions');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($decoded)) {
            return false;
        }

        // The role's own "houses" permissions win; otherwise the "hotels" ones apply.
        $permissions = is_array($decoded['houses'] ?? null) ? $decoded['houses'] : ($decoded['hotels'] ?? []);

        return is_array($permissions) && array_key_exists($permission, $permissions)
            && $permissions[$permission] !== false && $permissions[$permission] !== null;
    }
}
