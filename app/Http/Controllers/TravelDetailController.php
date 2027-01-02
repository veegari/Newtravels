<?php

namespace App\Http\Controllers;

use App\Services\AvailabilityFeeds;
use App\Services\HotelRoomCategories;
use App\Services\HouseCatalogue;
use App\Services\VacationRentalCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class TravelDetailController extends \Illuminate\Routing\Controller
{
    public function show(string $module, int $id): View|RedirectResponse
    {
        abort_unless(in_array($module, ['hotels', 'vacation-rentals', 'houses', 'tours', 'cars'], true), 404);

        if ($module === 'vacation-rentals') {
            return $this->vacationRental($id);
        }

        if ($module === 'houses') {
            return $this->house($id);
        }

        // A vacation rental opened through its old hotel address goes to its own page.
        if ($module === 'hotels' && VacationRentalCatalogue::details($id)) {
            return redirect()->route('travel.detail', ['vacation-rentals', $id], 301);
        }

        $item = match ($module) {
            'hotels' => $this->hotel($id),
            'tours' => $this->tour($id),
            'cars' => $this->car($id),
        };

        abort_unless($item, 404);
        $this->applyTranslation($module, $item);
        $item->gallery = match ($module) {
            'hotels' => DB::table('hotels_images')->where('hotel_id', $id)->orderBy('order')->orderBy('id')->pluck('img'),
            'tours' => DB::table('tours_images')->where('tour_id', $id)->orderBy('id')->pluck('img'),
            'cars' => DB::table('car_images')->where('car_id', $id)->orderBy('sort_order')->orderBy('id')->pluck('img'),
        };

        return view('travel.detail', [
            'module' => $module,
            'item' => $item,
            'currency' => DB::table('currencies')->where('status', '1')->where('default', '1')->value('name') ?? 'USD',
            'languages' => DB::table('languages')->where('status', '1')->orderBy('name')->get(['name', 'language_code', 'default']),
            'selectedLanguage' => strtolower((string) request()->query('lang', '')),
            'contact' => HouseCatalogue::contact(),
        ]);
    }

    /** Public page of one house for rent or for sale: photos, facts, features and how to enquire. */
    private function house(int $id): View
    {
        $house = HouseCatalogue::find($id);
        abort_unless($house, 404);

        return view('travel.house', [
            'house' => $house,
            'similar' => HouseCatalogue::similar($house),
            'contact' => HouseCatalogue::contact(),
        ]);
    }

    /** Public page of one vacation rental (bnb): photos, facts, amenities, house rules and price. */
    private function vacationRental(int $id): View
    {
        $rental = VacationRentalCatalogue::find($id);
        abort_unless($rental, 404);
        $this->applyTranslation('hotels', $rental);

        // Optional price estimate for the dates and guests carried over from the search.
        $stay = null;
        $stayError = null;
        $availability = AvailabilityFeeds::UNKNOWN;
        $input = request()->query();
        if (filled($input['checkin'] ?? null) || filled($input['checkout'] ?? null)) {
            $check = Validator::make($input, [
                'checkin' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
                'checkout' => ['required', 'date_format:Y-m-d', 'after:checkin'],
                'guests' => ['nullable', 'integer', 'min:1', 'max:100'],
            ]);
            if ($check->fails()) {
                $stayError = 'Choose a check-in date from today and a check-out date after it.';
            } else {
                $stay = VacationRentalCatalogue::quote($rental, $input['checkin'], $input['checkout'], (int) ($input['guests'] ?? 1))
                    + ['checkin' => $input['checkin'], 'checkout' => $input['checkout'], 'guests' => (int) ($input['guests'] ?? 1)];
                // The owner's iCal calendar, read again first when it is a few minutes old. 'unknown' means no usable calendar.
                $availability = AvailabilityFeeds::check($id, $input['checkin'], $input['checkout'], null, 1, true);
            }
        }

        return view('travel.vacation-rental', [
            'rental' => $rental,
            'stay' => $stay,
            'stayError' => $stayError,
            'availability' => $availability,
            'languages' => DB::table('languages')->where('status', '1')->orderBy('name')->get(['name', 'language_code', 'default']),
            'selectedLanguage' => strtolower((string) request()->query('lang', '')),
        ]);
    }

    private function hotel(int $id): ?object
    {
        $hotel = DB::table('hotels')
            ->leftJoin('locations', 'locations.city', '=', 'hotels.location')
            ->where('hotels.id', $id)->where('hotels.status', '1')
            ->select('hotels.*', 'locations.city as city_name', 'locations.country as country_name')
            ->first();

        if (! $hotel) return null;
        $hotel->amenity_names = DB::table('hotels_amenties_fk')
            ->join('hotels_settings', 'hotels_settings.id', '=', 'hotels_amenties_fk.amenity_id')
            ->where('hotels_amenties_fk.hotel_id', $id)
            ->where('hotels_settings.setting_type', 'hotel_amenities')
            ->orderBy('hotels_settings.name')->pluck('hotels_settings.name');

        $marker = 'Tanzania Wild Camps managed inventory category. Set physical room quantity in Admin > Hotels > Rooms. Room rates come from active rack-rate contracts.';
        $hotel->managed_rooms = DB::table('hotels_rooms')
            ->join('hotels_settings', 'hotels_settings.id', '=', 'hotels_rooms.room_type_id')
            ->where('hotels_rooms.hotel_id', $id)->where('hotels_rooms.status', '1')
            ->where('hotels_rooms.room_desc', $marker)
            ->where('hotels_settings.setting_type', 'rooms_type')
            ->select('hotels_rooms.id', 'hotels_rooms.room_quantity', 'hotels_settings.name as room_name')
            ->get();

        foreach ($hotel->managed_rooms as $managedRoom) {
            $managedRoom->description = Schema::hasTable('hotel_managed_room_details')
                ? DB::table('hotel_managed_room_details')->where('room_id', $managedRoom->id)->value('description')
                : null;
            $managedRoom->photos = Schema::hasTable('hotel_managed_room_images')
                ? DB::table('hotel_managed_room_images')->where('room_id', $managedRoom->id)->orderBy('sort_order')->orderBy('id')->pluck('img')
                : collect();
            $managedRoom->amenities = DB::table('rooms_amenties_fk')
                ->join('hotels_settings', 'hotels_settings.id', '=', 'rooms_amenties_fk.amenity_id')
                ->where('rooms_amenties_fk.room_id', $managedRoom->id)
                ->where('hotels_settings.setting_type', 'room_amenities')
                ->orderBy('hotels_settings.name')->pluck('hotels_settings.name');
        }

        // Hotels that publish a rate sheet show their room categories, photos and rack rates.
        $hotel->room_categories = HotelRoomCategories::forHotel($id);

        return $hotel;
    }

    private function tour(int $id): ?object
    {
        $tour = DB::table('tours')->where('id', $id)->where('status', '1')->where('tour_status', 'Yes')->first();
        if (! $tour) return null;

        $tour->type_name = $tour->tour_type ? DB::table('tours_types')->where('id', $tour->tour_type)->value('name') : null;
        $tour->inclusions = DB::table('tours_inclusions_rel')
            ->join('tours_inclusions', 'tours_inclusions.inclusions_id', '=', 'tours_inclusions_rel.inclusions_id')
            ->where('tours_inclusions_rel.tour_id', $id)->pluck('tours_inclusions.name');
        $tour->exclusions = DB::table('tours_exclusions_rel')
            ->join('tours_exclusions', 'tours_exclusions.exclusions_id', '=', 'tours_exclusions_rel.exclusions_id')
            ->where('tours_exclusions_rel.tour_id', $id)->pluck('tours_exclusions.name');
        $tour->itinerary = DB::table('tours_itinerary')->where('tour_id', $id)->orderBy('id')->pluck('itinerary');

        return $tour;
    }

    private function car(int $id): ?object
    {
        return DB::table('cars')->where('id', $id)->where('status', '1')->where('car_status', 'Yes')->first();
    }

    private function applyTranslation(string $module, object $item): void
    {
        $code = strtolower((string) request()->query('lang', ''));
        if (! preg_match('/^[a-z]{2}$/', $code)) return;
        $languageId = DB::table('languages')->where('language_code', $code)->where('status', '1')->value('id');
        if (! $languageId) return;
        $foreign = match ($module) { 'hotels' => 'hotel_id', 'tours' => 'tour_id', 'cars' => 'car_id' };
        $translation = DB::table($module.'_translations')->where($foreign, $item->id)->where('language_id', $languageId)->first();
        if (! $translation) return;
        foreach (['name', 'desc', 'policy'] as $field) {
            if (filled($translation->{$field} ?? null)) $item->{$field} = $translation->{$field};
        }
    }
}
