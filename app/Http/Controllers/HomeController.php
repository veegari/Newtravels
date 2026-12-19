<?php

namespace App\Http\Controllers;

use App\Services\AfconCampaign;
use App\Services\FeaturedListings;
use Closure;
use Illuminate\View\View;

class HomeController extends \Illuminate\Routing\Controller
{
    public function __invoke(): View
    {
        // Featured listings for the homepage sections, in the order they appear on the page.
        $featured = [
            'vacation-rentals' => $this->safely(fn () => FeaturedListings::vacationRentals(), []),
            'houses' => $this->safely(fn () => FeaturedListings::houses(), []),
            'hotels' => $this->safely(fn () => FeaturedListings::hotels(), []),
            'tours' => $this->safely(fn () => FeaturedListings::tours(), collect()),
            'cars' => $this->safely(fn () => FeaturedListings::cars(), collect()),
        ];

        // The Pamoja AFCON 2027 section (null when it is switched off or the tournament is over).
        $afcon = $this->safely(fn () => AfconCampaign::current(), null);

        return view('welcome', compact('featured', 'afcon'));
    }

    /**
     * The homepage must always load: if one section cannot be read (for example a table that
     * differs from what is expected), that section shows its "none listed" message and the
     * problem is written to the log instead of breaking the whole page.
     */
    private function safely(Closure $load, mixed $fallback): mixed
    {
        try {
            return $load();
        } catch (\Throwable $exception) {
            report($exception);

            return $fallback;
        }
    }
}
