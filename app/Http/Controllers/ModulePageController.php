<?php

namespace App\Http\Controllers;

use App\Services\FeaturedListings;
use Illuminate\View\View;

/**
 * The page behind each top-menu link: a hero with that module's own search form, then its
 * featured listings (Flights has the search form only).
 */
class ModulePageController extends \Illuminate\Routing\Controller
{
    private const PAGES = [
        'houses' => [
            'title' => 'Houses for rent and for sale',
            'badge' => 'Houses', 'icon' => 'ts-stays',
            'headline' => 'Find the perfect house to rent or buy',
            'lead' => 'Houses, apartments and villas for rent and for sale, listed by our team.',
            'heading' => 'Featured houses', 'none' => 'No houses listed yet.',
        ],
        'hotels' => [
            'title' => 'Hotels',
            'badge' => 'Hotels', 'icon' => 'ts-stays',
            'headline' => 'Find the perfect place to stay',
            'lead' => 'Hotels, lodges and camps at great rates, wherever you travel.',
            'heading' => 'Featured hotels', 'none' => 'No hotels listed yet.',
        ],
        'vacation-rentals' => [
            'title' => 'Vacation Rentals (bnb)',
            'badge' => 'Vacation Rentals', 'icon' => 'ts-stays',
            'headline' => 'Your own place, wherever you go',
            'lead' => 'Apartments, villas and homes by the night, with space for the whole group.',
            'heading' => 'Featured vacation rentals', 'none' => 'No vacation rentals listed yet.',
        ],
        'flights' => [
            'title' => 'Flights',
            'badge' => 'Flights', 'icon' => 'ts-takeoff',
            'headline' => 'Find the perfect flight',
            'lead' => 'Search routes and fares, then fly where you want to go.',
        ],
        'tours' => [
            'title' => 'Tours',
            'badge' => 'Tours', 'icon' => 'ts-compass',
            'headline' => 'Find your next adventure',
            'lead' => 'Safaris, day trips and experiences across Tanzania.',
            'heading' => 'Featured tours', 'none' => 'No tours listed yet.',
        ],
    ];

    public function __invoke(string $module): View
    {
        abort_unless(isset(self::PAGES[$module]), 404);

        return view('travel.module', [
            'module' => $module,
            'page' => self::PAGES[$module],
        ] + match ($module) {
            'houses' => ['groups' => FeaturedListings::houses()],
            'hotels' => ['groups' => FeaturedListings::hotels()],
            'vacation-rentals' => ['groups' => FeaturedListings::vacationRentals()],
            'tours' => ['cards' => FeaturedListings::tours()],
            default => [],
        });
    }
}
