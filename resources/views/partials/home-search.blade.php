@php
    // $only (a module key such as 'hotels') shows just that form, without the tab bar: used on the module pages.
    $only = $only ?? null;

    // App time zone is Africa/Dar_es_Salaam, so "today" matches the server-side date rules.
    $today = now()->startOfDay();
    $checkin = $today->copy();
    $checkout = $today->copy()->addDay();
    $pickup = $today->copy()->addDay();
    $dropoff = $today->copy()->addDays(3);
    $tourDate = $today->copy()->addDay();

    $cabins = ['economy' => 'Economy', 'premium_economy' => 'Premium Economy', 'business' => 'Business', 'first' => 'First Class'];
    $nationalities = ['TZ' => 'Tanzania', 'KE' => 'Kenya', 'UG' => 'Uganda', 'RW' => 'Rwanda', 'US' => 'United States', 'GB' => 'United Kingdom', 'OTHER' => 'Other'];
    $times = [];
    for ($hour = 0; $hour < 24; $hour++) {
        $times[] = sprintf('%02d:00', $hour);
        $times[] = sprintf('%02d:30', $hour);
    }
@endphp

<svg class="ts-sprite" aria-hidden="true" focusable="false">
    <symbol id="ts-takeoff" viewBox="0 0 24 24"><path d="M3 21h18M5.6 14.6 3 10.9l1.7-.5 2.4 1.9 4-1.1-4.3-6 2.1-.6 7.2 5.2 3.6-1a1.7 1.7 0 0 1 .9 3.3L7.7 15.5a2 2 0 0 1-2.1-.9z"/></symbol>
    <symbol id="ts-landing" viewBox="0 0 24 24"><path d="M3 21h18M4 11.5V5.8l1.7.4 1.2 2.9 3.8 1V3l2.2.6 3 8 3.9 1a1.7 1.7 0 0 1-.9 3.3L6.2 13.0A2 2 0 0 1 4 11.500z"/></symbol>
    <symbol id="ts-stays" viewBox="0 0 24 24"><path d="M4 21V4h10v17M14 9h6v12M2 21h20M7 8h1M10 8h1M7 12h1M10 12h1M7 16h1M10 16h1M17 13h.01M17 17h.01"/></symbol>
    <symbol id="ts-compass" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m15.500 8.500-2 5-5 2 2-5z"/></symbol>
    <symbol id="ts-car" viewBox="0 0 24 24"><path d="M5 11l1.6-4.500A2 2 0 0 1 8.500 5h7a2 2 0 0 1 1.9 1.5L19 11M4 11h16v6H4zM6 17v2M18 17v2M7.500 14h.01M16.500 14h.01"/></symbol>
    <symbol id="ts-van" viewBox="0 0 24 24"><path d="M2 16V7h13l5 5h2v4h-3M5 16H2M15 16H9M2 11h17M8 7v4M14 7v4"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/></symbol>
    <symbol id="ts-arrow" viewBox="0 0 24 24"><path d="M4 12h16M14 6l6 6-6 6"/></symbol>
    <symbol id="ts-swap" viewBox="0 0 24 24"><path d="M4 8h16M16 4l4 4-4 4M20 16H4M8 12l-4 4 4 4"/></symbol>
    <symbol id="ts-split" viewBox="0 0 24 24"><path d="M12 21v-8L5 6M12 13l7-7M5 11V6h5M14 6h5v5"/></symbol>
    <symbol id="ts-seat" viewBox="0 0 24 24"><circle cx="9" cy="4.500" r="1.8"/><path d="M8 8.500 9 15h6l3 6M9 11.500h5M5 10l1.500 9H13"/></symbol>
    <symbol id="ts-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
    <symbol id="ts-calendar" viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="16" rx="2.500"/><path d="M8 3v4M16 3v4M4 10h16"/></symbol>
    <symbol id="ts-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.500"/><path d="M3 20a6 6 0 0 1 12 0M16 4.700a3.500 3.500 0 0 1 0 6.600M18 14.500a6 6 0 0 1 3 5.500"/></symbol>
    <symbol id="ts-flag" viewBox="0 0 24 24"><path d="M5 21V4h11l-1.500 4L16 12H5"/></symbol>
    <symbol id="ts-pin" viewBox="0 0 24 24"><path d="M19 10c0 5-7 11-7 11s-7-6-7-11a7 7 0 0 1 14 0z"/><circle cx="12" cy="10" r="2.500"/></symbol>
    <symbol id="ts-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
    <symbol id="ts-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></symbol>
</svg>

<div class="ts" data-travel-search>
    @unless ($only)
    <div class="ts-tabs" role="tablist" aria-label="Choose a travel service">
        @foreach (['vacation-rentals' => ['ts-stays', 'Vacation Rentals (bnb)'], 'houses' => ['ts-stays', 'Houses (Rent/Sale)'], 'hotels' => ['ts-stays', 'Hotels'], 'flights' => ['ts-takeoff', 'Flights'], 'tours' => ['ts-compass', 'Tours'], 'cars' => ['ts-car', 'Cars']] as $key => [$icon, $label])
            <button class="ts-tab" id="tab-{{ $key }}" type="button" role="tab" aria-selected="{{ $key === 'flights' ? 'true' : 'false' }}" aria-controls="panel-{{ $key }}" tabindex="{{ $key === 'flights' ? '0' : '-1' }}" data-search-tab="{{ $key }}">
                <svg class="ts-icon" aria-hidden="true"><use href="#{{ $icon }}"/></svg>{{ $label }}
            </button>
        @endforeach
    </div>
    @endunless

    <div class="ts-panel">
        {{-- Flights --}}
        @if (! $only || $only === 'flights')
        <form class="ts-form" id="panel-flights" action="{{ route('travel.search', 'flights') }}" method="GET"@unless ($only) role="tabpanel" aria-labelledby="tab-flights"@endunless data-search-panel="flights" data-place-endpoint="{{ route('travel.flight-places') }}">
            <div class="ts-options">
                <div class="ts-seg" role="group" aria-label="Trip type">
                    <button type="button" class="ts-seg-btn" aria-pressed="true" data-trip="one_way"><svg class="ts-icon" aria-hidden="true"><use href="#ts-arrow"/></svg>One Way</button>
                    <button type="button" class="ts-seg-btn" aria-pressed="false" data-trip="round_trip"><svg class="ts-icon" aria-hidden="true"><use href="#ts-swap"/></svg>Round Trip</button>
                    <button type="button" class="ts-seg-btn" disabled title="Multi-city search is coming soon"><svg class="ts-icon" aria-hidden="true"><use href="#ts-split"/></svg>Multi-City</button>
                </div>
                <input type="hidden" name="trip_type" value="one_way" data-trip-value>

                <div class="ts-pill" data-select>
                    <button type="button" class="ts-pill-trigger" aria-haspopup="listbox" aria-expanded="false" aria-label="Cabin class" data-trigger>
                        <svg class="ts-icon" aria-hidden="true"><use href="#ts-seat"/></svg>
                        <span data-text>Economy</span>
                        <svg class="ts-icon ts-chevron" aria-hidden="true"><use href="#ts-chevron"/></svg>
                    </button>
                    <input type="hidden" name="cabin" value="economy" data-value>
                    <div class="ts-popover ts-list" role="listbox" aria-label="Cabin class" data-popover hidden>
                        @foreach ($cabins as $value => $name)
                            <button type="button" role="option" data-option="{{ $value }}" aria-selected="{{ $value === 'economy' ? 'true' : 'false' }}">{{ $name }}</button>
                        @endforeach
                    </div>
                </div>

                <label class="ts-pill ts-flex-dates">
                    <svg class="ts-icon" aria-hidden="true"><use href="#ts-calendar"/></svg>
                    <span><strong>Flexible Dates</strong><small>+/- 7 Days</small></span>
                    <input type="checkbox" name="flexible_dates" value="1">
                </label>
            </div>

            <div class="ts-row ts-row-flights">
                <div class="ts-pair">
                    <label class="ts-field ts-text ts-place-field" data-place-field>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-takeoff"/></svg>Departure From</span>
                        <input type="text" placeholder="City or airport" aria-label="Departure city or airport" autocomplete="off" autocapitalize="words" spellcheck="false" data-place-input required>
                        <input type="hidden" name="origin" data-place-code>
                        <div class="ts-place-suggestions" role="listbox" aria-label="Departure suggestions" data-place-list hidden></div>
                    </label>
                    <button class="ts-swap" type="button" data-swap aria-label="Swap departure and arrival"><svg class="ts-icon" aria-hidden="true"><use href="#ts-swap"/></svg></button>
                    <label class="ts-field ts-text ts-place-field" data-place-field>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-landing"/></svg>Arrival To</span>
                        <input type="text" placeholder="City or airport" aria-label="Arrival city or airport" autocomplete="off" autocapitalize="words" spellcheck="false" data-place-input required>
                        <input type="hidden" name="destination" data-place-code>
                        <div class="ts-place-suggestions" role="listbox" aria-label="Arrival suggestions" data-place-list hidden></div>
                    </label>
                </div>

                <div class="ts-group" data-flight-dates>
                    <div class="ts-field" data-date>
                        <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                            <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-calendar"/></svg>Departure<span class="ts-date-word">&nbsp;Date</span></span>
                            <span class="ts-value" data-text></span>
                        </button>
                        <input class="ts-native" type="date" name="departure_date" min="{{ $today->toDateString() }}" tabindex="-1" aria-hidden="true" data-value data-required data-start>
                        <div class="ts-popover ts-calendar" role="dialog" aria-label="Choose departure date" data-popover hidden></div>
                    </div>
                    <span class="ts-sep" data-return hidden><svg class="ts-icon" aria-hidden="true"><use href="#ts-arrow"/></svg></span>
                    <div class="ts-field" data-date data-return hidden>
                        <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                            <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-calendar"/></svg>Return<span class="ts-date-word">&nbsp;Date</span></span>
                            <span class="ts-value" data-text></span>
                        </button>
                        <input class="ts-native" type="date" name="return_date" min="{{ $today->toDateString() }}" tabindex="-1" aria-hidden="true" data-value data-required data-end="0" disabled>
                        <div class="ts-popover ts-calendar" role="dialog" aria-label="Choose return date" data-popover hidden></div>
                    </div>
                </div>

                <div class="ts-field" data-party="passengers">
                    <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-users"/></svg>Passengers</span>
                        <span class="ts-value" data-text>1 Passenger</span>
                    </button>
                    <div class="ts-popover ts-steps" role="dialog" aria-label="Choose passengers" data-popover hidden>
                        @include('partials.search-stepper', ['name' => 'travellers', 'label' => 'Passengers', 'value' => 1, 'min' => 1, 'max' => 9])
                    </div>
                </div>

                <button class="ts-submit" type="submit">Search<svg class="ts-icon" aria-hidden="true"><use href="#ts-search"/></svg></button>
            </div>
        </form>
        @endif

        {{-- Houses (for rent and for sale) --}}
        @if (! $only || $only === 'houses')
        <form class="ts-form" id="panel-houses" action="{{ route('travel.search', 'houses') }}" method="GET"@unless ($only) role="tabpanel" aria-labelledby="tab-houses"@endunless data-search-panel="houses" @unless ($only) hidden @endunless>
            <div class="ts-row ts-row-houses">
                <label class="ts-field ts-text">
                    <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-pin"/></svg>City, Area or Street</span>
                    <input name="destination" type="text" placeholder=" " autocomplete="off" maxlength="150">
                </label>

                <div class="ts-field" data-select>
                    <button type="button" class="ts-trigger" aria-haspopup="listbox" aria-expanded="false" data-trigger>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-flag"/></svg>Looking to</span>
                        <span class="ts-value" data-text>Rent</span>
                    </button>
                    <input type="hidden" name="purpose" value="rent" data-value>
                    <div class="ts-popover ts-list" role="listbox" aria-label="Rent or buy" data-popover hidden>
                        <button type="button" role="option" data-option="rent" aria-selected="true">Rent</button>
                        <button type="button" role="option" data-option="sale" aria-selected="false">Buy</button>
                    </div>
                </div>

                <div class="ts-field" data-select>
                    <button type="button" class="ts-trigger" aria-haspopup="listbox" aria-expanded="false" data-trigger>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-stays"/></svg>Property Type</span>
                        <span class="ts-value" data-text>Any type</span>
                    </button>
                    <input type="hidden" name="property_type" value="" data-value>
                    <div class="ts-popover ts-list" role="listbox" aria-label="Property type" data-popover hidden>
                        <button type="button" role="option" data-option="" aria-selected="true">Any type</button>
                        @foreach (\App\Services\HouseCatalogue::KINDS as $kind)
                            <button type="button" role="option" data-option="{{ $kind }}" aria-selected="false">{{ $kind }}</button>
                        @endforeach
                    </div>
                </div>

                <div class="ts-field" data-party="beds">
                    <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-users"/></svg>Bedrooms</span>
                        <span class="ts-value" data-text>Any bedrooms</span>
                    </button>
                    <div class="ts-popover ts-steps" role="dialog" aria-label="Choose bedrooms" data-popover hidden>
                        @include('partials.search-stepper', ['name' => 'bedrooms', 'label' => 'Bedrooms (at least)', 'value' => 0, 'min' => 0, 'max' => 10])
                    </div>
                </div>

                <button class="ts-submit" type="submit">Search<svg class="ts-icon" aria-hidden="true"><use href="#ts-search"/></svg></button>
            </div>
        </form>
        @endif

        {{-- Hotels --}}
        @if (! $only || $only === 'hotels')
        <form class="ts-form" id="panel-hotels" action="{{ route('travel.search', 'hotels') }}" method="GET"@unless ($only) role="tabpanel" aria-labelledby="tab-hotels"@endunless data-search-panel="hotels" @unless ($only) hidden @endunless>
            <div class="ts-row ts-row-hotels">
                <label class="ts-field ts-text">
                    <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-pin"/></svg>Destination or Hotel Name</span>
                    <input name="destination" type="text" placeholder=" " autocomplete="off" maxlength="150" required>
                </label>

                <div class="ts-group">
                    <div class="ts-field" data-date>
                        <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                            <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-calendar"/></svg>Check-in</span>
                            <span class="ts-value" data-text>{{ $checkin->format('M j, Y') }}</span>
                        </button>
                        <input class="ts-native" type="date" name="checkin" value="{{ $checkin->toDateString() }}" min="{{ $today->toDateString() }}" tabindex="-1" aria-hidden="true" data-value data-required data-start>
                        <div class="ts-popover ts-calendar" role="dialog" aria-label="Choose check-in date" data-popover hidden></div>
                    </div>
                    <span class="ts-sep"><svg class="ts-icon" aria-hidden="true"><use href="#ts-arrow"/></svg></span>
                    <div class="ts-field" data-date>
                        <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                            <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-calendar"/></svg>Check-out</span>
                            <span class="ts-value" data-text>{{ $checkout->format('M j, Y') }}</span>
                        </button>
                        <input class="ts-native" type="date" name="checkout" value="{{ $checkout->toDateString() }}" min="{{ $checkout->toDateString() }}" tabindex="-1" aria-hidden="true" data-value data-required data-end="1">
                        <div class="ts-popover ts-calendar" role="dialog" aria-label="Choose check-out date" data-popover hidden></div>
                    </div>
                </div>

                <div class="ts-field" data-party="guests">
                    <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-users"/></svg>Guests &amp; Rooms</span>
                        <span class="ts-value" data-text>2 Guests, 1 Room</span>
                    </button>
                    <div class="ts-popover ts-steps" role="dialog" aria-label="Choose guests and rooms" data-popover hidden>
                        @include('partials.search-stepper', ['name' => 'adults', 'label' => 'Adults', 'value' => 2, 'min' => 1, 'max' => 30])
                        @include('partials.search-stepper', ['name' => 'children', 'label' => 'Children', 'value' => 0, 'min' => 0, 'max' => 10])
                        @include('partials.search-stepper', ['name' => 'rooms', 'label' => 'Rooms', 'value' => 1, 'min' => 1, 'max' => 10])
                    </div>
                </div>

                <div class="ts-field" data-select>
                    <button type="button" class="ts-trigger" aria-haspopup="listbox" aria-expanded="false" data-trigger>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-flag"/></svg>Nationality</span>
                        <span class="ts-value" data-text>Tanzania</span>
                    </button>
                    <input type="hidden" name="nationality" value="TZ" data-value>
                    <div class="ts-popover ts-list" role="listbox" aria-label="Nationality" data-popover hidden>
                        @foreach ($nationalities as $value => $name)
                            <button type="button" role="option" data-option="{{ $value }}" aria-selected="{{ $value === 'TZ' ? 'true' : 'false' }}">{{ $name }}</button>
                        @endforeach
                    </div>
                </div>

                <button class="ts-submit" type="submit">Search<svg class="ts-icon" aria-hidden="true"><use href="#ts-search"/></svg></button>
            </div>
        </form>
        @endif

        {{-- Vacation Rentals (bnb) --}}
        @if (! $only || $only === 'vacation-rentals')
        <form class="ts-form" id="panel-vacation-rentals" action="{{ route('travel.search', 'vacation-rentals') }}" method="GET"@unless ($only) role="tabpanel" aria-labelledby="tab-vacation-rentals"@endunless data-search-panel="vacation-rentals" @unless ($only) hidden @endunless>
            <div class="ts-row ts-row-stays">
                <label class="ts-field ts-text">
                    <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-pin"/></svg>Destination or Property Name</span>
                    <input name="destination" type="text" placeholder=" " autocomplete="off" maxlength="150" required>
                </label>

                <div class="ts-group">
                    <div class="ts-field" data-date>
                        <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                            <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-calendar"/></svg>Check-in</span>
                            <span class="ts-value" data-text>{{ $checkin->format('M j, Y') }}</span>
                        </button>
                        <input class="ts-native" type="date" name="checkin" value="{{ $checkin->toDateString() }}" min="{{ $today->toDateString() }}" tabindex="-1" aria-hidden="true" data-value data-required data-start>
                        <div class="ts-popover ts-calendar" role="dialog" aria-label="Choose check-in date" data-popover hidden></div>
                    </div>
                    <span class="ts-sep"><svg class="ts-icon" aria-hidden="true"><use href="#ts-arrow"/></svg></span>
                    <div class="ts-field" data-date>
                        <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                            <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-calendar"/></svg>Check-out</span>
                            <span class="ts-value" data-text>{{ $checkout->format('M j, Y') }}</span>
                        </button>
                        <input class="ts-native" type="date" name="checkout" value="{{ $checkout->toDateString() }}" min="{{ $checkout->toDateString() }}" tabindex="-1" aria-hidden="true" data-value data-required data-end="1">
                        <div class="ts-popover ts-calendar" role="dialog" aria-label="Choose check-out date" data-popover hidden></div>
                    </div>
                </div>

                <div class="ts-field" data-party="stay">
                    <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-users"/></svg>Guests &amp; Bedrooms</span>
                        <span class="ts-value" data-text>2 Guests, Any bedrooms</span>
                    </button>
                    <div class="ts-popover ts-steps" role="dialog" aria-label="Choose guests and bedrooms" data-popover hidden>
                        @include('partials.search-stepper', ['name' => 'adults', 'label' => 'Adults', 'value' => 2, 'min' => 1, 'max' => 30])
                        @include('partials.search-stepper', ['name' => 'children', 'label' => 'Children', 'value' => 0, 'min' => 0, 'max' => 10])
                        @include('partials.search-stepper', ['name' => 'bedrooms', 'label' => 'Bedrooms', 'value' => 0, 'min' => 0, 'max' => 10])
                    </div>
                </div>

                <button class="ts-submit" type="submit">Search<svg class="ts-icon" aria-hidden="true"><use href="#ts-search"/></svg></button>
            </div>
        </form>
        @endif

        {{-- Tours --}}
        @if (! $only || $only === 'tours')
        <form class="ts-form" id="panel-tours" action="{{ route('travel.search', 'tours') }}" method="GET"@unless ($only) role="tabpanel" aria-labelledby="tab-tours"@endunless data-search-panel="tours" @unless ($only) hidden @endunless>
            <div class="ts-row ts-row-tours">
                <label class="ts-field ts-text">
                    <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-pin"/></svg>Destination or Tour Name</span>
                    <input name="destination" type="text" placeholder=" " autocomplete="off" maxlength="150" required>
                </label>

                <div class="ts-field" data-date>
                    <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-calendar"/></svg>Tour Date</span>
                        <span class="ts-value" data-text>{{ $tourDate->format('M j, Y') }}</span>
                    </button>
                    <input class="ts-native" type="date" name="date" value="{{ $tourDate->toDateString() }}" min="{{ $today->toDateString() }}" tabindex="-1" aria-hidden="true" data-value data-required>
                    <div class="ts-popover ts-calendar" role="dialog" aria-label="Choose tour date" data-popover hidden></div>
                </div>

                <div class="ts-field" data-party="travellers">
                    <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                        <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-users"/></svg>Travellers</span>
                        <span class="ts-value" data-text>2 Adults</span>
                    </button>
                    <div class="ts-popover ts-steps" role="dialog" aria-label="Choose travellers" data-popover hidden>
                        @include('partials.search-stepper', ['name' => 'adults', 'label' => 'Adults', 'value' => 2, 'min' => 1, 'max' => 30])
                        @include('partials.search-stepper', ['name' => 'children', 'label' => 'Children', 'value' => 0, 'min' => 0, 'max' => 30])
                    </div>
                </div>

                <button class="ts-submit" type="submit">Search<svg class="ts-icon" aria-hidden="true"><use href="#ts-search"/></svg></button>
            </div>
        </form>
        @endif

        {{-- Cars --}}
        @if (! $only || $only === 'cars')
        <form class="ts-form" id="panel-cars" action="{{ route('travel.search', 'cars') }}" method="GET"@unless ($only) role="tabpanel" aria-labelledby="tab-cars"@endunless data-search-panel="cars" @unless ($only) hidden @endunless>
            <div class="ts-options">
                <div class="ts-seg" role="group" aria-label="Car service type">
                    <button type="button" class="ts-seg-btn" aria-pressed="true"><svg class="ts-icon" aria-hidden="true"><use href="#ts-car"/></svg>Car Rental</button>
                    <button type="button" class="ts-seg-btn" disabled title="Airport transfers are coming soon"><svg class="ts-icon" aria-hidden="true"><use href="#ts-van"/></svg>Airport Transfer</button>
                    <button type="button" class="ts-seg-btn" disabled title="Hourly rentals are coming soon"><svg class="ts-icon" aria-hidden="true"><use href="#ts-clock"/></svg>Hourly</button>
                </div>
                <input type="hidden" name="rental_type" value="rental">
                {{-- The car search requires a passenger count; the design has no field for it, so ask for any car. --}}
                <input type="hidden" name="passengers" value="1">
            </div>

            <div class="ts-row ts-row-cars">
                <label class="ts-field ts-text">
                    <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-pin"/></svg>Pick-up Location</span>
                    <input name="pickup_location" type="text" placeholder=" " autocomplete="off" maxlength="150" required>
                </label>
                <label class="ts-field ts-text">
                    <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-pin"/></svg>Return Location</span>
                    <input name="return_location" type="text" placeholder=" " autocomplete="off" maxlength="150">
                </label>

                @foreach ([['pickup', 'Pick-up Date', $pickup, $today, 'data-start'], ['return', 'Drop-off Date', $dropoff, $pickup->copy()->addDay(), 'data-end="1"']] as [$prefix, $label, $date, $min, $role])
                    <div class="ts-group ts-group-time">
                        <div class="ts-field" data-date>
                            <button type="button" class="ts-trigger" aria-haspopup="dialog" aria-expanded="false" data-trigger>
                                <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-calendar"/></svg>{{ $label }}</span>
                                <span class="ts-value" data-text>{{ $date->format('M j, Y') }}</span>
                            </button>
                            <input class="ts-native" type="date" name="{{ $prefix }}_date" value="{{ $date->toDateString() }}" min="{{ $min->toDateString() }}" tabindex="-1" aria-hidden="true" data-value data-required {!! $role !!}>
                            <div class="ts-popover ts-calendar" role="dialog" aria-label="Choose {{ strtolower($label) }}" data-popover hidden></div>
                        </div>
                        <span class="ts-divider" aria-hidden="true"></span>
                        <div class="ts-field" data-select>
                            <button type="button" class="ts-trigger" aria-haspopup="listbox" aria-expanded="false" data-trigger>
                                <span class="ts-label"><svg class="ts-icon" aria-hidden="true"><use href="#ts-clock"/></svg>Time</span>
                                <span class="ts-value" data-text>10:00</span>
                            </button>
                            <input type="hidden" name="{{ $prefix }}_time" value="10:00" data-value>
                            <div class="ts-popover ts-list" role="listbox" aria-label="{{ $prefix === 'pickup' ? 'Pick-up' : 'Drop-off' }} time" data-popover hidden>
                                @foreach ($times as $time)
                                    <button type="button" role="option" data-option="{{ $time }}" aria-selected="{{ $time === '10:00' ? 'true' : 'false' }}">{{ $time }}</button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach

                <button class="ts-submit" type="submit">Search<svg class="ts-icon" aria-hidden="true"><use href="#ts-search"/></svg></button>
            </div>
        </form>
        @endif

        <p class="ts-message" role="status" data-message @unless ($errors->any()) hidden @endunless>{{ $errors->first() }}</p>
    </div>
</div>
