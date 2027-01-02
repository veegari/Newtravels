<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUserRole;
use App\Services\AvailabilityFeeds;
use App\Services\HotelRateImport;
use App\Services\HotelRoomCategories;
use App\Services\HotelRoomEditor;
use App\Services\VacationRentalCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ManagedInventoryController extends \Illuminate\Routing\Controller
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

    private const ROOM_MARKER = 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.';

    public function index(string $module): View
    {
        $this->authorizeModule($module, 'page_access');
        $query = DB::table($module)->orderByDesc('id');
        $type = null;
        $rentalRates = collect();
        $rentalsReady = $module === 'hotels' && VacationRentalCatalogue::ready();
        if ($rentalsReady) {
            // Hotel records that carry vacation rental (bnb) details are listed apart from hotels.
            $type = in_array(request()->query('type'), ['hotels', 'vacation-rentals'], true) ? request()->query('type') : null;
            if ($type === 'vacation-rentals') {
                VacationRentalCatalogue::onlyRentals($query);
            } elseif ($type === 'hotels') {
                VacationRentalCatalogue::withoutRentals($query);
            }
        }
        $rows = $query->paginate(20)->withQueryString();
        if ($rentalsReady) {
            $rentalRates = DB::table('vacation_rental_details')->whereIn('hotel_id', $rows->pluck('id'))->pluck('nightly_rate', 'hotel_id');
        }
        $roomCounts = collect();
        if ($module === 'hotels' && HotelRoomCategories::ready()) {
            $roomCounts = DB::table('hotel_room_categories')
                ->whereIn('hotel_id', $rows->pluck('id'))
                ->selectRaw('hotel_id, COUNT(*) as total')
                ->groupBy('hotel_id')
                ->pluck('total', 'hotel_id');
        }

        return view('admin.inventory.index', compact('module', 'rows', 'type', 'rentalRates', 'rentalsReady', 'roomCounts'));
    }

    public function edit(string $module, int $id): View
    {
        $this->authorizeModule($module, 'page_access');
        $item = DB::table($module)->where('id', $id)->first();
        abort_unless($item, 404);

        $data = [];
        if ($module === 'hotels') {
            $data['accommodationTypes'] = self::ACCOMMODATION_TYPES;
            $data['rooms'] = DB::table('hotels_rooms')
                ->join('hotels_settings', 'hotels_settings.id', '=', 'hotels_rooms.room_type_id')
                ->where('hotels_rooms.hotel_id', $id)
                ->where('hotels_rooms.room_desc', self::ROOM_MARKER)
                ->select('hotels_rooms.*', 'hotels_settings.name as room_name')
                ->orderBy('hotels_rooms.id')->get();
            foreach ($data['rooms'] as $managedRoom) {
                $managedRoom->amenity_ids = DB::table('rooms_amenties_fk')->where('room_id', $managedRoom->id)->pluck('amenity_id')->map(fn ($v) => (int) $v)->all();
                $managedRoom->content = Schema::hasTable('hotel_managed_room_details')
                    ? DB::table('hotel_managed_room_details')->where('room_id', $managedRoom->id)->first()
                    : null;
                $managedRoom->photos = Schema::hasTable('hotel_managed_room_images')
                    ? DB::table('hotel_managed_room_images')->where('room_id', $managedRoom->id)->orderBy('sort_order')->orderBy('id')->get()
                    : collect();
            }
            $data['roomAmenityOptions'] = DB::table('hotels_settings')->where('setting_type', 'room_amenities')->orderBy('name')->get();
            $data['roomTypes'] = DB::table('hotels_settings')->where('setting_type', 'rooms_type')->orderBy('name')->get();
            $data['contracts'] = DB::table('hotel_rate_contracts')->orderByDesc('contract_year')->get();
            $data['activeContracts'] = $data['contracts']->where('status', 'active');
            $data['rates'] = DB::table('hotel_contract_rates')
                ->join('hotel_rate_contracts', 'hotel_rate_contracts.id', '=', 'hotel_contract_rates.contract_id')
                ->where('hotel_contract_rates.hotel_id', $id)
                ->orderByDesc('hotel_rate_contracts.contract_year')
                ->orderBy('hotel_contract_rates.period_label')
                ->select('hotel_contract_rates.*', 'hotel_rate_contracts.contract_name', 'hotel_rate_contracts.contract_year', 'hotel_rate_contracts.status as contract_status')
                ->get();
            $data['currencies'] = DB::table('currencies')->where('status', '1')->orderBy('name')->pluck('name');
            $data['locations'] = DB::table('locations')->orderBy('city')->pluck('city');
            $data['amenities'] = DB::table('hotels_settings')->where('setting_type', 'hotel_amenities')->orderBy('name')->get();
            $data['selectedAmenities'] = DB::table('hotels_amenties_fk')->where('hotel_id', $id)->pluck('amenity_id')->map(fn ($v) => (int) $v)->all();
            $data['gallery'] = DB::table('hotels_images')->where('hotel_id', $id)->orderBy('order')->orderBy('id')->get();
            $data['translations'] = DB::table('hotels_translations')->where('hotel_id', $id)->get();
            $data['languages'] = DB::table('languages')->where('status', '1')->orderBy('name')->get();
            $data['blockedDates'] = DB::table('hotel_room_blocked_dates')->where('hotel_id', $id)->orderBy('blocked_date')->get();
            $data['rentalsReady'] = VacationRentalCatalogue::ready();
            $data['rental'] = VacationRentalCatalogue::details($id);
            $data['kinds'] = VacationRentalCatalogue::KINDS;
            $data['roomCategories'] = HotelRoomCategories::forAdmin($id);
            $data['availabilityReady'] = AvailabilityFeeds::ready();
            $data['availabilityFeeds'] = AvailabilityFeeds::forAdmin($id);
            $data['profitCalculator'] = HotelRoomCategories::profitCalculatorForAdmin($id);
            // The room editor: ready when the room tables exist. A room whose form was sent back with messages keeps what was typed.
            $data['roomEditorReady'] = HotelRoomCategories::ready();
            // Rate sheets: STO rates live in a table of their own and only staff who may edit hotels see them.
            $data['stoReady'] = HotelRateImport::stoReady();
            $data['canSeeSto'] = $this->permits('hotels', 'edit');
            $data['stoOverview'] = $data['canSeeSto'] ? HotelRateImport::stoOverview($id) : [];
            $savedCurrency = $data['roomEditorReady']
                ? DB::table('hotel_room_rates')->whereIn('category_id', DB::table('hotel_room_categories')->where('hotel_id', $id)->select('id'))->value('currency')
                : null;
            $hotelCurrency = strtoupper((string) ($item->currency ?? ''));
            $data['rateCurrency'] = $savedCurrency ?: (preg_match('/^[A-Z]{3}$/', $hotelCurrency) ? $hotelCurrency : 'USD');
            $sent = request()->old();
            $data['roomStates'] = [];
            $data['newRoomState'] = ($sent['_room_form'] ?? null) === 'new' ? HotelRoomEditor::stateFromInput($sent) : HotelRoomEditor::blankState();
            foreach ($data['roomCategories'] as $roomCategory) {
                $data['roomStates'][$roomCategory->id] = (string) ($sent['_room_form'] ?? '') === (string) $roomCategory->id
                    ? HotelRoomEditor::stateFromInput($sent)
                    : HotelRoomEditor::stateFor((int) $roomCategory->id);
            }
        } elseif ($module === 'tours') {
            $data['types'] = DB::table('tours_types')->orderBy('name')->get();
            $data['currencies'] = DB::table('currencies')->where('status', '1')->orderBy('name')->pluck('name');
            $data['inclusionOptions'] = DB::table('tours_inclusions')->orderBy('name')->get();
            $data['exclusionOptions'] = DB::table('tours_exclusions')->orderBy('name')->get();
            $data['selectedInclusions'] = DB::table('tours_inclusions_rel')->where('tour_id', $id)->pluck('inclusions_id')->map(fn ($v) => (int) $v)->all();
            $data['selectedExclusions'] = DB::table('tours_exclusions_rel')->where('tour_id', $id)->pluck('exclusions_id')->map(fn ($v) => (int) $v)->all();
            $data['gallery'] = DB::table('tours_images')->where('tour_id', $id)->orderBy('id')->get();
            $data['translations'] = DB::table('tours_translations')->where('tour_id', $id)->get();
            $data['languages'] = DB::table('languages')->where('status', '1')->orderBy('name')->get();
        } else {
            $data['currencies'] = DB::table('currencies')->where('status', '1')->orderBy('name')->pluck('name');
            $data['gallery'] = DB::table('car_images')->where('car_id', $id)->orderBy('sort_order')->orderBy('id')->get();
            $data['translations'] = DB::table('cars_translations')->where('car_id', $id)->get();
            $data['languages'] = DB::table('languages')->where('status', '1')->orderBy('name')->get();
        }

        return view('admin.inventory.edit', array_merge(compact('module', 'item'), $data));
    }

    public function update(Request $request, string $module, int $id): RedirectResponse
    {
        $this->authorizeModule($module, 'edit');
        $item = DB::table($module)->where('id', $id)->first();
        abort_unless($item, 404);

        $rules = match ($module) {
            'hotels' => [
                'name' => ['required', 'string', 'max:250'], 'location' => ['nullable', 'string', 'max:255'],
                'address' => ['nullable', 'string', 'max:255'], 'hotel_phone' => ['nullable', 'string', 'max:20'],
                'hotel_email' => ['nullable', 'email', 'max:200'], 'hotel_website' => ['nullable', 'url', 'max:250'],
                'stars' => ['nullable', 'integer', 'between:1,7'], 'currency' => ['required', 'exists:currencies,name'],
                'accommodation_type' => ['required', 'string', 'max:100'],
                'custom_accommodation_type' => ['nullable', 'required_if:accommodation_type,Other', 'string', 'max:100'],
                'desc' => ['nullable', 'string', 'max:20000'], 'policy' => ['nullable', 'string', 'max:20000'], 'cancellation' => ['nullable', 'string', 'max:20000'],
                'checkin' => ['nullable', 'date_format:H:i,H:i:s'], 'checkout' => ['nullable', 'date_format:H:i,H:i:s'],
                'status' => ['required', 'in:0,1'], 'featured' => ['required', 'in:0,1'],
            ],
            'tours' => [
                'name' => ['required', 'string', 'max:250'], 'location' => ['nullable', 'string', 'max:2000'],
                'desc' => ['nullable', 'string', 'max:20000'], 'policy' => ['nullable', 'string', 'max:20000'],
                'tour_type' => ['nullable', 'integer', 'exists:tours_types,id'], 'currency' => ['nullable', 'exists:currencies,name'],
                'tour_days' => ['nullable', 'integer', 'min:0', 'max:255'], 'tour_nights' => ['nullable', 'integer', 'min:0', 'max:255'],
                'tour_hours' => ['nullable', 'integer', 'min:0', 'max:255'], 'tour_max_adults' => ['required', 'integer', 'min:1', 'max:100'],
                'tour_max_child' => ['required', 'integer', 'min:0', 'max:100'], 'tour_max_infant' => ['required', 'integer', 'min:0', 'max:100'],
                'tour_adult_price' => ['required', 'numeric', 'min:0'], 'tour_child_price' => ['required', 'numeric', 'min:0'],
                'tour_infant_price' => ['required', 'numeric', 'min:0'], 'status' => ['required', 'in:0,1'],
                'tour_status' => ['required', 'in:Yes,No'], 'featured' => ['required', 'in:0,1'],
            ],
            'cars' => [
                'name' => ['required', 'string', 'max:250'], 'desc' => ['nullable', 'string', 'max:20000'], 'policy' => ['nullable', 'string', 'max:20000'], 'airport_code' => ['nullable', 'string', 'max:255'],
                'car_passengers' => ['nullable', 'integer', 'min:1', 'max:99'], 'car_doors' => ['nullable', 'integer', 'min:1', 'max:20'],
                'car_transmission' => ['nullable', 'string', 'max:15'], 'car_baggage' => ['nullable', 'string', 'max:5'],
                'price' => ['required', 'integer', 'min:0'], 'currency' => ['required', 'exists:currencies,name'],
                'car_address' => ['nullable', 'string', 'max:250'], 'car_city' => ['nullable', 'string', 'max:255'],
                'car_country' => ['nullable', 'string', 'max:100'], 'status' => ['required', 'in:0,1'],
                'car_status' => ['required', 'in:Yes,No'], 'featured' => ['required', 'in:0,1'],
            ],
        };

        $rules['image'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
        $validated = $request->validate($rules);
        if ($module === 'hotels') {
            $validated['accommodation_type'] = $validated['accommodation_type'] === 'Other'
                ? trim($validated['custom_accommodation_type'])
                : $validated['accommodation_type'];
        }
        $fields = match ($module) {
            'hotels' => ['name','location','address','hotel_phone','hotel_email','hotel_website','stars','currency','accommodation_type','checkin','checkout','desc','policy','cancellation','status','featured'],
            'tours' => ['name','location','desc','policy','tour_type','currency','tour_days','tour_nights','tour_hours','tour_max_adults','tour_max_child','tour_max_infant','tour_adult_price','tour_child_price','tour_infant_price','status','tour_status','featured'],
            'cars' => ['name','desc','policy','airport_code','car_passengers','car_doors','car_transmission','car_baggage','price','currency','car_address','car_city','car_country','status','car_status','featured'],
        };
        $updateData = collect($validated)->only($fields)->all();
        // The legacy hotels.cancellation column is NOT NULL. Laravel converts an empty
        // optional textarea to null, so preserve the current value (or use an empty string)
        // instead of sending NULL when the admin leaves the cancellation policy blank.
        if ($module === 'hotels' && ($updateData['cancellation'] ?? null) === null) {
            $updateData['cancellation'] = $item->cancellation ?? '';
        }
        DB::table($module)->where('id', $id)->update($updateData);
        if ($request->hasFile('image')) {
            $newImage = $request->file('image')->storePublicly('inventory/'.$module, 'public');
            DB::table($module)->where('id', $id)->update(['img' => $newImage]);
            if (str_starts_with((string) $item->img, 'inventory/')) Storage::disk('public')->delete($item->img);
        }

        return redirect()->route('admin.inventory.edit', [$module, $id])->with('status', 'Inventory details saved.');
    }


    public function storeItinerary(Request $request, int $tourId): RedirectResponse
    {
        $this->authorizeModule('tours', 'edit');
        abort_unless(DB::table('tours')->where('id', $tourId)->exists(), 404);
        $data = $request->validate([
            'itinerary' => ['required', 'string', 'max:10000'],
        ]);
        $this->insertLegacyRow('tours_itinerary', [
            'tour_id' => $tourId,
            'itinerary' => trim($data['itinerary']),
        ]);
        return back()->with('status', 'Itinerary entry added.');
    }

    public function storeRoom(Request $request, int $hotelId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'add');
        abort_unless(DB::table('hotels')->where('id', $hotelId)->exists(), 404);
        $data = $request->validate([
            'room_type_id' => ['required', 'integer', 'exists:hotels_settings,id'],
            'room_quantity' => ['required', 'integer', 'min:0', 'max:127'],
            'status' => ['required', 'in:0,1'],
            'description' => ['nullable', 'string', 'max:10000'],
            'amenities' => ['nullable', 'array'], 'amenities.*' => ['integer', 'distinct', 'exists:hotels_settings,id'],
            'new_amenities' => ['nullable', 'array'], 'new_amenities.*' => ['nullable', 'string', 'max:100'],
        ]);
        abort_unless(DB::table('hotels_settings')->where('id', $data['room_type_id'])->where('setting_type', 'rooms_type')->exists(), 422);
        $amenityIds = $this->validRoomAmenityIds($data['amenities'] ?? []);
        foreach ($data['new_amenities'] ?? [] as $newAmenity) {
            if (filled($newAmenity)) $amenityIds[] = $this->findOrCreateRoomAmenity(trim($newAmenity));
        }
        $amenityIds = array_values(array_unique($amenityIds));
        $roomId = $this->insertLegacyRow('hotels_rooms', [
            'hotel_id' => $hotelId, 'room_type_id' => $data['room_type_id'],
            'room_quantity' => $data['room_quantity'], 'status' => $data['status'],
            'room_desc' => self::ROOM_MARKER, 'room_min_stay' => 1, 'room_order' => 0,
            'extra_bed' => 0, 'extra_bed_charges' => 0, 'room_added_on' => now()->timestamp,
            'room_adult_price' => 0, 'room_child_price' => 0, 'price_type' => 0,
        ]);
        $this->syncRoomAmenities($roomId, $amenityIds);
        $this->saveManagedRoomDescription($roomId, $data['description'] ?? null);
        return back()->with('status', 'Managed room category added.');
    }

    public function updateRoom(Request $request, int $hotelId, int $roomId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'edit');
        $data = $request->validate([
            'room_type_id' => ['required', 'integer', 'exists:hotels_settings,id'],
            'room_quantity' => ['required', 'integer', 'min:0', 'max:127'],
            'status' => ['required', 'in:0,1'],
            'description' => ['nullable', 'string', 'max:10000'],
            'amenities' => ['nullable', 'array'], 'amenities.*' => ['integer', 'distinct', 'exists:hotels_settings,id'],
            'new_amenities' => ['nullable', 'array'], 'new_amenities.*' => ['nullable', 'string', 'max:100'],
        ]);
        abort_unless(DB::table('hotels_settings')->where('id', $data['room_type_id'])->where('setting_type', 'rooms_type')->exists(), 422);
        $amenityIds = $this->validRoomAmenityIds($data['amenities'] ?? []);
        foreach ($data['new_amenities'] ?? [] as $newAmenity) {
            if (filled($newAmenity)) $amenityIds[] = $this->findOrCreateRoomAmenity(trim($newAmenity));
        }
        $amenityIds = array_values(array_unique($amenityIds));
        $room = DB::table('hotels_rooms')->where('id', $roomId)->where('hotel_id', $hotelId)
            ->where('room_desc', self::ROOM_MARKER)->first();
        abort_unless($room, 404);
        DB::table('hotels_rooms')->where('id', $roomId)->update([
            'room_type_id' => $data['room_type_id'], 'room_quantity' => $data['room_quantity'], 'status' => $data['status'],
        ]);
        $this->syncRoomAmenities($roomId, $amenityIds);
        $this->saveManagedRoomDescription($roomId, $data['description'] ?? null);
        return back()->with('status', 'Managed room category updated.');
    }

    public function storeRate(Request $request, int $hotelId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'add');
        abort_unless(DB::table('hotels')->where('id', $hotelId)->exists(), 404);
        $data = $request->validate([
            'contract_id' => ['required', 'integer', 'exists:hotel_rate_contracts,id'],
            'season_name' => ['required', 'string', 'max:80'], 'period_label' => ['required', 'regex:/^\d{1,2} [A-Za-z]{3} - \d{1,2} [A-Za-z]{3}$/', 'max:190'],
            'rate_label' => ['required', 'in:Single room,Double sharing,Third person sharing'],
            'rate_amount' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'currency' => ['required', 'exists:currencies,name'], 'rate_unit' => ['required', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        abort_unless(DB::table('hotel_rate_contracts')->where('id', $data['contract_id'])->where('status', 'active')->exists(), 422);
        DB::table('hotel_contract_rates')->insert(array_merge($data, ['hotel_id' => $hotelId, 'created_at' => now()]));
        return back()->with('status', 'Hotel rack-rate line added.');
    }



    public function updateContract(Request $request, int $contractId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'edit');
        $contract = DB::table('hotel_rate_contracts')->where('id', $contractId)->first();
        abort_unless($contract, 404);
        $data = $request->validate([
            'status' => ['required', 'in:draft,active,expired'],
        ]);
        DB::table('hotel_rate_contracts')->where('id', $contractId)->update([
            'status' => $data['status'], 'updated_at' => now(),
        ]);
        return back()->with('status', 'Rate contract status updated.');
    }

    public function saveProfitMarkups(Request $request, int $hotelId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'edit');
        abort_unless(DB::table('hotels')->where('id', $hotelId)->exists(), 404);
        abort_unless(HotelRoomCategories::ready() && Schema::hasTable('hotel_room_category_profit_markups'), 404);

        $data = $request->validate([
            'markup' => ['required', 'array', 'min:1'],
            'markup.*' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
        ]);

        DB::transaction(function () use ($hotelId, $data): void {
            foreach ($data['markup'] as $categoryId => $amount) {
                $category = DB::table('hotel_room_categories')
                    ->where('id', (int) $categoryId)->where('hotel_id', $hotelId)->first();
                abort_unless($category, 422, 'One of the selected room categories does not belong to this hotel.');

                DB::table('hotel_room_category_profit_markups')->updateOrInsert(
                    ['category_id' => (int) $categoryId],
                    ['markup_amount' => round((float) $amount, 2), 'created_at' => now(), 'updated_at' => now()]
                );
            }
        });

        return back()->with('status', 'Room-category selling markups saved. Customer prices now use STO plus the saved markup.');
    }

    public function updateRate(Request $request, int $hotelId, int $rateId): RedirectResponse
    {
        $this->authorizeModule('hotels', 'edit');
        $data = $request->validate([
            'season_name' => ['required', 'string', 'max:80'],
            'period_label' => ['required', 'regex:/^\\d{1,2} [A-Za-z]{3} - \\d{1,2} [A-Za-z]{3}$/', 'max:190'],
            'rate_label' => ['required', 'in:Single room,Double sharing,Third person sharing'],
            'rate_amount' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'currency' => ['required', 'exists:currencies,name'],
            'rate_unit' => ['required', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $rate = DB::table('hotel_contract_rates')->where('id', $rateId)->where('hotel_id', $hotelId)->first();
        abort_unless($rate, 404);
        DB::table('hotel_contract_rates')->where('id', $rateId)->update($data);
        return back()->with('status', 'Hotel rack-rate line updated.');
    }

    public function storeContract(Request $request): RedirectResponse
    {
        $this->authorizeModule('hotels', 'add');
        $data = $request->validate([
            'contract_name' => ['required', 'string', 'max:190'],
            'supplier_name' => ['required', 'string', 'max:255'],
            'contract_year' => ['required', 'integer', 'between:2000,2100'],
            'currency' => ['required', 'exists:currencies,name'],
            'meal_plan' => ['nullable', 'string', 'max:150'],
            'taxes_included' => ['required', 'in:0,1'],
            'status' => ['required', 'in:draft,active,expired'],
            'availability_terms' => ['nullable', 'string', 'max:10000'],
            'excluded_fees' => ['nullable', 'string', 'max:10000'],
            'child_policy' => ['nullable', 'string', 'max:10000'],
            'payment_terms' => ['nullable', 'string', 'max:10000'],
            'room_allocation_terms' => ['nullable', 'string', 'max:10000'],
            'cancellation_policy' => ['nullable', 'string', 'max:10000'],
            'other_terms' => ['nullable', 'string', 'max:10000'],
            'supplier_email' => ['nullable', 'email', 'max:255'],
            'supplier_phone' => ['nullable', 'string', 'max:50'],
            'supplier_website' => ['nullable', 'url', 'max:255'],
            'checkin_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'checkout_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'source_document' => ['nullable', 'string', 'max:255'],
        ]);
        abort_unless(! DB::table('hotel_rate_contracts')
            ->where('contract_name', $data['contract_name'])
            ->where('contract_year', $data['contract_year'])->exists(), 422, 'A contract with this name and year already exists.');
        DB::table('hotel_rate_contracts')->insert(array_merge($data, [
            'created_at' => now(), 'updated_at' => now(),
        ]));
        return back()->with('status', 'Hotel rate contract created.');
    }

    private function insertLegacyRow(string $table, array $row): int
    {
        abort_unless(in_array($table, ['hotels_rooms', 'tours_itinerary', 'rooms_amenties_fk'], true), 404);
        $lock = 'legacy-inventory-'.substr(sha1($table), 0, 20);
        $mysql = DB::connection()->getDriverName() === 'mysql';
        if ($mysql) {
            $result = DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lock]);
            abort_unless((int) ($result->acquired ?? 0) === 1, 503, 'Inventory update is busy. Try again.');
        }
        try {
            $row['id'] = ((int) DB::table($table)->max('id')) + 1;
            DB::table($table)->insert($row);
            return (int) $row['id'];
        } finally {
            if ($mysql) DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
        }
    }

    private function saveManagedRoomDescription(int $roomId, ?string $description): void
    {
        if (! Schema::hasTable('hotel_managed_room_details')) return;
        DB::table('hotel_managed_room_details')->updateOrInsert(
            ['room_id' => $roomId],
            ['description' => filled($description) ? trim($description) : null, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    private function findOrCreateRoomAmenity(string $name): int
    {
        $existing = DB::table('hotels_settings')->where('setting_type', 'room_amenities')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');
        if ($existing) return (int) $existing;
        $id = ((int) DB::table('hotels_settings')->max('id')) + 1;
        DB::table('hotels_settings')->insert(['id' => $id, 'setting_type' => 'room_amenities', 'name' => $name]);
        return $id;
    }

    private function validRoomAmenityIds(array $ids): array
    {
        $ids = array_map('intval', $ids);
        if ($ids && DB::table('hotels_settings')->whereIn('id', $ids)->where('setting_type', '!=', 'room_amenities')->exists()) {
            abort(422, 'Choose valid room amenities.');
        }
        return array_values(array_unique($ids));
    }

    private function syncRoomAmenities(int $roomId, array $amenityIds): void
    {
        DB::table('rooms_amenties_fk')->where('room_id', $roomId)->delete();
        foreach ($amenityIds as $amenityId) {
            $this->insertLegacyRow('rooms_amenties_fk', ['room_id' => $roomId, 'amenity_id' => $amenityId]);
        }
    }

    private function authorizeModule(string $module, string $permission): void
    {
        abort_unless(in_array($module, self::MODULES, true), 404);
        abort_unless($this->permits($module, $permission), 403);
    }

    /** Whether the signed-in staff member has the permission for the module (the page is not stopped when not). */
    private function permits(string $module, string $permission): bool
    {
        if (! Auth::check() || Auth::user()->user_type === 'Customer' || (string) Auth::user()->status !== '1') {
            return false;
        }
        $raw = LegacyUserRole::query()->where('type_name', Auth::user()->user_type)->value('permissions');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $modulePermissions = is_array($decoded) ? ($decoded[$module] ?? []) : [];

        return is_array($modulePermissions) && array_key_exists($permission, $modulePermissions)
            && $modulePermissions[$permission] !== false && $modulePermissions[$permission] !== null;
    }
}
