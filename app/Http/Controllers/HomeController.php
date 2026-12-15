<?php

namespace App\Http\Controllers;

use App\Services\VacationRentalCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class HomeController extends \Illuminate\Routing\Controller
{
    public function __invoke(): View
    {
        $hotels = collect();
        $tours = collect();
        $cars = collect();

        if (Schema::hasTable('hotels') && Schema::hasTable('locations')) {
            $hotels = VacationRentalCatalogue::withoutRentals(DB::table('hotels')
                ->leftJoin('locations', 'locations.city', '=', 'hotels.location')
                ->where('hotels.status', '1'))
                ->select('hotels.id', 'hotels.name', 'hotels.img', 'hotels.stars', 'locations.city as city_name', 'locations.country as country_name')
                ->orderByDesc('hotels.featured')
                ->orderBy('hotels.hotel_order')
                ->limit(6)
                ->get();
        }

        if (Schema::hasTable('tours')) {
            $tours = DB::table('tours')
                ->where('status', '1')
                ->where('tour_status', 'Yes')
                ->select('id', 'name', 'img', 'location', 'tour_days', 'tour_adult_price')
                ->orderByDesc('tour_is_featured')
                ->orderBy('tour_order')
                ->limit(6)
                ->get();
        }

        if (Schema::hasTable('cars')) {
            $cars = DB::table('cars')
                ->where('status', '1')
                ->where('car_status', 'Yes')
                ->select('id', 'name', 'img', 'car_city', 'car_country', 'car_passengers', 'price', 'currency')
                ->orderByDesc('featured')
                ->orderBy('car_order')
                ->limit(6)
                ->get();
        }

        $currency = Schema::hasTable('currencies')
            ? (DB::table('currencies')->where('status', '1')->where('default', '1')->value('name') ?? 'USD')
            : 'USD';

        return view('welcome', compact('hotels', 'tours', 'cars', 'currency'));
    }
}
