<?php

namespace App\Providers;

use App\Auth\LegacyEloquentUserProvider;
use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\TourBooking;
use App\Policies\LegacyBookingPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)->mixedCase()->letters()->numbers()->symbols()->uncompromised()
            : null
        );

        Auth::provider('legacy-eloquent', function ($app, array $config) {
            return new LegacyEloquentUserProvider($app['hash'], $config['model']);
        });

        Gate::policy(FlightBooking::class, LegacyBookingPolicy::class);
        Gate::policy(HotelBooking::class, LegacyBookingPolicy::class);
        Gate::policy(TourBooking::class, LegacyBookingPolicy::class);
        Gate::policy(CarBooking::class, LegacyBookingPolicy::class);
    }
}
