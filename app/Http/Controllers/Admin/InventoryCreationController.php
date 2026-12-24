<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUserRole;
use App\Services\VacationRentalCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryCreationController extends \Illuminate\Routing\Controller
{
    private const MODULES = ['hotels', 'tours', 'cars'];

    private const ACCOMMODATION_TYPES = [
        'Hotel', 'Lodge', 'Camp', 'Resort', 'Safari Lodge', 'Safari Camp', 'Tented Camp',
        'Luxury Tented Camp', 'Mobile Camp', 'Permanent Camp', 'Eco-Lodge', 'Boutique Hotel',
        'Guesthouse', 'Bed & Breakfast (B&B)', 'Inn', 'Motel', 'Hostel', 'Aparthotel',
        'Serviced Apartment', 'Apartment', 'Villa', 'Vacation Rental', 'Cottage', 'Cabin',
        'Farm Stay', 'Homestay', 'Glamping', 'Treehouse', 'Chalet', 'Holiday Park',
        'Caravan Park', 'Houseboat', 'Riad', 'Ryokan', 'Pousada', 'Other',
    ];

    public function create(string $module): View
    {
        $this->authorizeModule($module);
        $data = [
            'module' => $module,
            'currencies' => DB::table('currencies')->where('status', '1')->orderBy('name')->pluck('name'),
        ];
        if ($module === 'tours') {
            $data['types'] = DB::table('tours_types')->orderBy('name')->get();
        }
        if ($module === 'hotels') {
            $data['roomTypes'] = DB::table('hotels_settings')->where('setting_type', 'rooms_type')->orderBy('name')->get();
            $data['accommodationTypes'] = self::ACCOMMODATION_TYPES;
            $data['rentalsReady'] = VacationRentalCatalogue::ready();
            $data['kinds'] = VacationRentalCatalogue::KINDS;
        }
        return view('admin.inventory.create', $data);
    }

    public function store(Request $request, string $module): RedirectResponse
    {
        $this->authorizeModule($module);
        $common = [
            'name' => ['required', 'string', 'max:250'],
            'currency' => ['required', 'exists:currencies,name'],
            'status' => ['required', 'in:0,1'],
            'featured' => ['required', 'in:0,1'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];

        $rules = match ($module) {
            'hotels' => $common + [
                'location' => ['required', 'string', 'max:255'],
                'address' => ['nullable', 'string', 'max:255'],
                'stars' => ['nullable', 'integer', 'between:1,7'],
                'hotel_phone' => ['nullable', 'string', 'max:20'],
                'hotel_email' => ['nullable', 'email', 'max:200'],
                'hotel_website' => ['nullable', 'url', 'max:250'],
                'checkin' => ['nullable', 'date_format:H:i,H:i:s'],
                'checkout' => ['nullable', 'date_format:H:i,H:i:s'],
                'desc' => ['nullable', 'string', 'max:20000'],
                'policy' => ['nullable', 'string', 'max:20000'],
                'cancellation' => ['nullable', 'string', 'max:20000'],
                'booking_age_requirement' => ['required', 'integer', 'between:0,120'],
            ],
            'tours' => $common + [
                'location' => ['required', 'string', 'max:2000'],
                'tour_type' => ['nullable', 'integer', 'exists:tours_types,id'],
                'tour_days' => ['nullable', 'integer', 'min:0', 'max:255'],
                'tour_nights' => ['nullable', 'integer', 'min:0', 'max:255'],
                'tour_hours' => ['nullable', 'integer', 'min:0', 'max:255'],
                'tour_max_adults' => ['required', 'integer', 'min:1', 'max:100'],
                'tour_max_child' => ['required', 'integer', 'min:0', 'max:100'],
                'tour_max_infant' => ['required', 'integer', 'min:0', 'max:100'],
                'tour_adult_price' => ['required', 'numeric', 'min:0'],
                'tour_child_price' => ['required', 'numeric', 'min:0'],
                'tour_infant_price' => ['required', 'numeric', 'min:0'],
                'desc' => ['nullable', 'string', 'max:20000'],
                'policy' => ['nullable', 'string', 'max:20000'],
                'tour_status' => ['required', 'in:Yes,No'],
            ],
            'cars' => $common + [
                'airport_code' => ['nullable', 'string', 'max:255'],
                'car_passengers' => ['nullable', 'integer', 'min:1', 'max:99'],
                'car_doors' => ['nullable', 'integer', 'min:1', 'max:20'],
                'car_transmission' => ['nullable', 'string', 'max:15'],
                'car_baggage' => ['nullable', 'string', 'max:5'],
                'price' => ['required', 'integer', 'min:0'],
                'car_address' => ['nullable', 'string', 'max:250'],
                'car_city' => ['required', 'string', 'max:255'],
                'car_country' => ['required', 'string', 'max:100'],
                'car_status' => ['required', 'in:Yes,No'],
                'desc' => ['nullable', 'string', 'max:20000'],
                'policy' => ['nullable', 'string', 'max:20000'],
            ],
        };

        // A hotel record can also be a vacation rental (bnb): the same listing plus nightly-rate details.
        $isRental = false;
        if ($module === 'hotels') {
            $rules['listing_type'] = ['nullable', 'in:hotel,vacation-rental'];
            $rules['accommodation_type'] = ['required', 'string', 'in:'.implode(',', self::ACCOMMODATION_TYPES)];
            $rules['custom_accommodation_type'] = ['nullable', 'required_if:accommodation_type,Other', 'string', 'max:100'];
            $isRental = $request->input('listing_type') === 'vacation-rental';
            if ($isRental) {
                if (! VacationRentalCatalogue::ready()) {
                    throw ValidationException::withMessages(['listing_type' => 'Vacation rentals are not set up on this database yet. The new vacation_rental_details table has to be created first.']);
                }
                $rules += VacationRentalCatalogue::rules(true);
            }
        }

        $data = $request->validate($rules);
        if ($module === 'hotels') {
            $data['accommodation_type'] = $data['accommodation_type'] === 'Other'
                ? trim($data['custom_accommodation_type'])
                : $data['accommodation_type'];
        }
        $user = Auth::user();
        abort_unless(! empty($user->user_id) && is_numeric($user->getKey()), 422, 'The signed-in staff account is missing its legacy ownership identifiers.');

        $imagePath = $request->file('image')?->storePublicly('inventory/'.$module, 'public');
        $now = now()->timestamp;
        $usesMysql = DB::connection()->getDriverName() === 'mysql';
        $lockName = 'inventory-create-'.$module;
        if ($usesMysql) {
            $lock = DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);
            abort_unless((int) ($lock->acquired ?? 0) === 1, 503, 'Inventory creation is busy. Please try again.');
        }

        try {
        if ($module === 'hotels') {
            $row = [
                'id' => $this->nextId('hotels'),
                'name' => $data['name'],
                'status' => $data['status'],
                'img' => $imagePath ?: 'blank.jpg',
                'hotel_type_id' => 1,
                'accommodation_type' => $data['accommodation_type'],
                'desc' => $data['desc'] ?? null,
                'stars' => $data['stars'] ?? null,
                'featured' => $data['featured'],
                'user_id' => (string) $user->user_id,
                'location' => $data['location'],
                'amenities' => '',
                'policy' => $data['policy'] ?? null,
                'hotel_email' => $data['hotel_email'] ?? null,
                'hotel_phone' => $data['hotel_phone'] ?? null,
                'hotel_website' => $data['hotel_website'] ?? null,
                'refundable' => '0',
                'currency' => $data['currency'],
                'address' => $data['address'] ?? null,
                'checkin' => $data['checkin'] ?? null,
                'checkout' => $data['checkout'] ?? null,
                'cancellation' => $data['cancellation'] ?? '',
                'booking_age_requirement' => $data['booking_age_requirement'],
            ];
        } elseif ($module === 'tours') {
            $row = [
                'id' => $this->nextId('tours'),
                'name' => $data['name'],
                'tour_owned_by' => (int) $user->getKey(),
                'tour_type' => $data['tour_type'] ?? null,
                'location' => $data['location'],
                'tour_max_adults' => $data['tour_max_adults'],
                'tour_max_child' => $data['tour_max_child'],
                'tour_max_infant' => $data['tour_max_infant'],
                'tour_adult_price' => $data['tour_adult_price'],
                'tour_child_price' => $data['tour_child_price'],
                'tour_infant_price' => $data['tour_infant_price'],
                'tour_days' => $data['tour_days'] ?? null,
                'tour_nights' => $data['tour_nights'] ?? null,
                'tour_hours' => $data['tour_hours'] ?? null,
                'tour_status' => $data['tour_status'],
                'img' => $imagePath ?: 'blank.jpg',
                'module' => 'tours',
                'status' => $data['status'],
                'featured' => $data['featured'],
                'user_id' => (string) $user->user_id,
                'module_type' => 'tours',
                'currency' => $data['currency'],
                'refundable' => '0',
                'rating' => 0,
                'desc' => $data['desc'] ?? null,
                'policy' => $data['policy'] ?? null,
                'tour_created_at' => $now,
            ];
        } else {
            $row = [
                'id' => $this->nextId('cars'),
                'name' => $data['name'],
                'user_id' => (int) $user->getKey(),
                'car_passengers' => $data['car_passengers'] ?? null,
                'car_doors' => $data['car_doors'] ?? null,
                'car_transmission' => $data['car_transmission'] ?? null,
                'car_baggage' => $data['car_baggage'] ?? null,
                'price' => $data['price'],
                'policy' => $data['policy'] ?? null,
                'desc' => $data['desc'] ?? null,
                'car_address' => $data['car_address'] ?? null,
                'airport_code' => $data['airport_code'] ?? null,
                'car_country' => $data['car_country'],
                'car_city' => $data['car_city'],
                'car_status' => $data['car_status'],
                'img' => $imagePath ?: 'blank.jpg',
                'module' => 'cars',
                'status' => $data['status'],
                'featured' => $data['featured'],
                'currency' => $data['currency'],
                'refundable' => '0',
                'car_created_at' => $now,
            ];
        }

        DB::transaction(function () use ($module, $row, $isRental, $data): void {
            DB::table($module)->insert($row);
            if ($isRental) {
                VacationRentalCatalogue::save((int) $row['id'], $data);
            }
        });
        } finally {
            if ($usesMysql) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lockName]);
            }
        }

        return redirect()->route('admin.inventory.edit', [$module, $row['id']])
            ->with('status', $isRental ? 'New vacation rental (bnb) created.' : 'New '.rtrim($module, 's').' listing created.');
    }

    private function nextId(string $table): int
    {
        abort_unless(in_array($table, self::MODULES, true), 404);
        return ((int) DB::table($table)->max('id')) + 1;
    }

    private function authorizeModule(string $module): void
    {
        abort_unless(in_array($module, self::MODULES, true), 404);
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer' && (string) Auth::user()->status === '1', 403);
        $raw = LegacyUserRole::query()->where('type_name', Auth::user()->user_type)->value('permissions');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $permissions = is_array($decoded) ? ($decoded[$module] ?? []) : [];
        abort_unless(is_array($permissions) && array_key_exists('add', $permissions)
            && $permissions['add'] !== false && $permissions['add'] !== null, 403);
    }
}
