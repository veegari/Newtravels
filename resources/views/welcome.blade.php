@extends('layouts.storefront')

@section('title', 'Discover your next journey')
@section('description', 'Explore flights, hotels, tours and car rentals. Find the right trip and book with confidence.')

@section('content')
<main>
    <section class="home-hero">
        <div class="hero-orb hero-orb-one"></div><div class="hero-orb hero-orb-two"></div>
        <div class="site-container hero-content">
            <div class="hero-copy">
                <span class="eyebrow"><span class="eyebrow-dot"></span> YOUR JOURNEY STARTS HERE</span>
                <h1>Go beyond the <em>ordinary.</em></h1>
                <p class="hero-lead">Find your next stay, flight or unforgettable experience — all in one place.</p>
            </div>
            <div class="hero-art" aria-label="Abstract landscape inspired by travel">
                <div class="art-sun"></div><div class="art-mountain art-mountain-back"></div><div class="art-mountain art-mountain-front"></div><div class="art-water"></div>
                <div class="art-stamp"><span>THE WORLD</span><strong>IS<br>WAITING</strong><small>Make it yours.</small></div>
                <div class="art-caption"><span class="caption-mark">✳</span><span><strong>New places.</strong><small>New perspectives.</small></span></div>
            </div>
        </div>
        <div class="hero-bottom-line"></div>
    <section class="search-section" id="search" aria-labelledby="search-title">
        <div class="site-container">
            <div class="search-intro">
                <div><span class="eyebrow eyebrow-dark">START PLANNING</span><h2 id="search-title">Let’s find your next trip.</h2></div>
                <p>Choose what you’re looking for and tell us a little about your plans.</p>
            </div>
            <div class="search-experience" data-travel-search>
                <div class="search-tabs" role="tablist" aria-label="Choose a travel service">
                    <button class="search-tab is-active" id="tab-flights" type="button" role="tab" aria-selected="true" aria-controls="panel-flights" data-search-tab="flights"><span class="material-symbol" aria-hidden="true">flight_takeoff</span> Flights</button>
                    <button class="search-tab" id="tab-hotels" type="button" role="tab" aria-selected="false" aria-controls="panel-hotels" data-search-tab="hotels"><span class="material-symbol" aria-hidden="true">apartment</span> Stays</button>
                    <button class="search-tab" id="tab-tours" type="button" role="tab" aria-selected="false" aria-controls="panel-tours" data-search-tab="tours"><span class="material-symbol" aria-hidden="true">explore</span> Tours</button>
                    <button class="search-tab" id="tab-cars" type="button" role="tab" aria-selected="false" aria-controls="panel-cars" data-search-tab="cars"><span class="material-symbol" aria-hidden="true">directions_car</span> Cars</button>
                </div>
                <div class="search-panel">
                <div class="search-content">
                    <form class="search-form is-active" id="panel-flights" action="{{ route('travel.search', 'flights') }}" method="GET" role="tabpanel" aria-labelledby="tab-flights" data-search-panel="flights">
                        <div class="search-options flight-options">
                            <div class="search-subtabs" role="group" aria-label="Trip type">
                                <button type="button" class="search-subtab is-active" data-trip-type="one_way">→ One Way</button>
                                <button type="button" class="search-subtab" data-trip-type="round_trip">⇄ Round Trip</button>
                                <button type="button" class="search-subtab" disabled title="Multi-city search is coming soon">↗ Multi-City</button>
                            </div>
                            <label class="search-field compact-option"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V4h8v3M8 11v6M16 11v6"/></svg></span><span>Cabin</span><select name="cabin"><option value="economy">Economy</option><option value="premium_economy">Premium economy</option><option value="business">Business</option><option value="first">First class</option></select></label>
                            <label class="flexible-dates"><input type="checkbox" name="flexible_dates" value="1"><span><strong>Flexible Dates</strong><small>+/- 7 Days</small></span></label>
                            <input type="hidden" name="trip_type" value="one_way" data-trip-type-value>
                        </div>
                        <div class="search-fields flight-fields">
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12l18-7-7 18-2-8-9-3z" /></svg></span><span>From</span><input name="origin" type="text" placeholder="City or airport" autocomplete="off" required></label>
                            <button class="location-swap" type="button" data-swap-locations aria-label="Swap departure and arrival">⇄</button>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12l18-7-7 18-2-8-9-3z" /></svg></span><span>To</span><input name="destination" type="text" placeholder="Where to?" autocomplete="off" required></label>
                            <div class="search-field date-range-field" data-date-range>
                                <label class="date-range-part"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg></span><span>Depart</span><input name="departure_date" type="date" required></label>
                                <span class="date-range-arrow" aria-hidden="true">→</span>
                                <label class="date-range-part return-date-field" hidden><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg></span><span>Return</span><input name="return_date" type="date"></label>
                            </div>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span><span>Travellers</span><select name="travellers"><option value="1">1 Passenger</option><option value="2">2 Passengers</option><option value="3">3 Passengers</option><option value="4">4 Passengers</option><option value="5">5 Passengers</option><option value="6">6 Passengers</option><option value="7">7 Passengers</option><option value="8">8 Passengers</option><option value="9">9 Passengers</option></select></label>
                        </div>
                        
                        <button class="search-submit" type="submit">Search flights <span>↗</span></button>
                    </form>
                    <form class="search-form" id="panel-hotels" action="{{ route('travel.search', 'hotels') }}" method="GET" role="tabpanel" aria-labelledby="tab-hotels" data-search-panel="hotels" hidden>
                        <div class="search-fields hotel-fields">
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="2.5"/></svg></span><span>Destination</span><input name="destination" type="text" placeholder="Where are you going?" required></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg></span><span>Check-in</span><input name="checkin" type="date" required></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg></span><span>Check-out</span><input name="checkout" type="date" required></label>
                            <div class="search-field guests-rooms-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span><span>Guests &amp; Rooms</span><div class="guest-room-selects">
                                <label><small>Guests</small><select name="adults"><option value="1">1 Guest</option><option value="2" selected>2 Guests</option><option value="3">3 Guests</option><option value="4">4 Guests</option><option value="5">5 Guests</option><option value="6">6 Guests</option></select></label>
                                <label><small>Rooms</small><select name="rooms"><option value="1">1 Room</option><option value="2">2 Rooms</option><option value="3">3 Rooms</option><option value="4">4 Rooms</option></select></label>
                                <label><small>Children</small><select name="children"><option value="0" selected>0</option><option value="1">1 Child</option><option value="2">2 Children</option></select></label>
                            </div></div>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/></svg></span><span>Nationality</span><select name="nationality"><option value="TZ" selected>Tanzania</option><option value="KE">Kenya</option><option value="UG">Uganda</option><option value="RW">Rwanda</option><option value="US">United States</option><option value="GB">United Kingdom</option><option value="OTHER">Other</option></select></label>
                        </div>
                        <button class="search-submit" type="submit">Search stays <span>↗</span></button>
                    </form>
                    <form class="search-form" id="panel-tours" action="{{ route('travel.search', 'tours') }}" method="GET" role="tabpanel" aria-labelledby="tab-tours" data-search-panel="tours" hidden>
                        <div class="search-fields tour-fields">
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="2.5"/></svg></span><span>Destination</span><input name="destination" type="text" placeholder="Where would you like to explore?" required></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg></span><span>Tour date</span><input name="date" type="date" required></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span><span>Adults</span><select name="adults"><option value="1">1</option><option value="2" selected>2</option><option value="3">3</option><option value="4">4</option><option value="5">5</option><option value="6">6</option></select></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="2"/><path d="M8 21l1-7-3 2-2-3M16 21l-1-7 3 2 2-3M8 9l4 2 4-2"/></svg></span><span>Children</span><select name="children"><option value="0" selected>0</option><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option></select></label>
                        </div>
                        <button class="search-submit" type="submit">Explore tours <span>↗</span></button>
                    </form>
                    <form class="search-form" id="panel-cars" action="{{ route('travel.search', 'cars') }}" method="GET" role="tabpanel" aria-labelledby="tab-cars" data-search-panel="cars" hidden>
                        <div class="search-options car-options">
                            <div class="search-subtabs" role="group" aria-label="Car service type">
                                <button type="button" class="search-subtab is-active" data-car-type="rental">▣ Car Rental</button>
                                <button type="button" class="search-subtab" disabled title="Airport transfers are coming soon">Airport Transfer</button>
                                <button type="button" class="search-subtab" disabled title="Hourly rentals are coming soon">◷ Hourly</button>
                            </div>
                            <input type="hidden" name="rental_type" value="rental">
                        </div>
                        <div class="search-fields car-fields">
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="2.5"/></svg></span><span>Pick-up</span><input name="pickup_location" type="text" placeholder="Pick-up location" required></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="2.5"/></svg></span><span>Return</span><input name="return_location" type="text" placeholder="Return location"></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg></span><span>Pick-up date</span><input name="pickup_date" type="date" required></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span><span>Pick-up time</span><input name="pickup_time" type="time" value="10:00" required></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg></span><span>Drop-off date</span><input name="return_date" type="date" required></label>
                            <label class="search-field"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span><span>Drop-off time</span><input name="return_time" type="time" value="10:00"></label>
                        </div>
                        <button class="search-submit" type="submit">Find a car <span>↗</span></button>
                    </form>
                </div>
                </div>
            </div>
            <div class="search-assurance"><span>✓ Clear booking details</span><span>✓ Secure checkout</span><span>✓ Help when you need it</span></div>
        </div>
    </section>
    </section>

    @if($hotels->isNotEmpty() || $tours->isNotEmpty() || $cars->isNotEmpty())
    <section class="featured-travel-section" id="featured">
        <div class="site-container">
            <div class="featured-section-heading">
                <div><span class="eyebrow eyebrow-dark">HANDPICKED FOR YOUR NEXT TRIP</span><h2>Explore places and experiences.</h2></div>
                <p>Discover stays, tours and car rentals currently listed in our managed travel inventory.</p>
            </div>

            @if($hotels->isNotEmpty())
            <div class="featured-group">
                <div class="featured-group-heading"><div><span class="featured-kicker">FIND YOUR STAY</span><h3>Featured hotels</h3></div><a href="{{ route('travel.search', 'hotels') }}">Explore stays <span>↗</span></a></div>
                <div class="featured-cards">
                    @foreach($hotels as $hotel)
                    <a class="featured-card" href="{{ route('travel.detail', ['module' => 'hotels', 'id' => $hotel->id]) }}">
                        <div class="featured-card-image"><img src="{{ $hotel->img ? (str_starts_with((string) $hotel->img, 'inventory/') ? asset('storage/'.$hotel->img) : asset('uploads/'.$hotel->img)) : asset('assets/img/hotel.jpg') }}" alt="{{ $hotel->name }}" loading="lazy"></div>
                        <div class="featured-card-body"><div class="featured-card-meta"><span>{{ $hotel->city_name ?: 'Destination' }}{{ $hotel->country_name ? ', '.$hotel->country_name : '' }}</span><span>{{ $hotel->stars ? str_repeat('★', min(5, max(0, (int) $hotel->stars))) : 'Stay' }}</span></div><h4>{{ $hotel->name }}</h4><p>View rooms, amenities and availability for your dates.</p><span class="featured-card-link">View hotel <b>→</b></span></div>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif

            @if($tours->isNotEmpty())
            <div class="featured-group">
                <div class="featured-group-heading"><div><span class="featured-kicker">MAKE IT MEMORABLE</span><h3>Popular tours</h3></div><a href="{{ route('travel.search', 'tours') }}">Explore tours <span>↗</span></a></div>
                <div class="featured-cards">
                    @foreach($tours as $tour)
                    <a class="featured-card" href="{{ route('travel.detail', ['module' => 'tours', 'id' => $tour->id]) }}">
                        <div class="featured-card-image"><img src="{{ $tour->img ? (str_starts_with((string) $tour->img, 'inventory/') ? asset('storage/'.$tour->img) : asset('uploads/'.$tour->img)) : asset('assets/img/hotel.jpg') }}" alt="{{ $tour->name }}" loading="lazy"></div>
                        <div class="featured-card-body"><div class="featured-card-meta"><span>{{ $tour->location ?: 'Explore Tanzania' }}</span><span>{{ $tour->tour_days ?: 'Flexible' }} {{ $tour->tour_days ? 'days' : '' }}</span></div><h4>{{ $tour->name }}</h4><p>Discover itinerary details, inclusions and availability.</p><span class="featured-card-link">View experience <b>→</b></span></div>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif

            @if($cars->isNotEmpty())
            <div class="featured-group">
                <div class="featured-group-heading"><div><span class="featured-kicker">TAKE THE ROAD</span><h3>Cars for your journey</h3></div><a href="{{ route('travel.search', 'cars') }}">Explore cars <span>↗</span></a></div>
                <div class="featured-cards">
                    @foreach($cars as $car)
                    <a class="featured-card" href="{{ route('travel.detail', ['module' => 'cars', 'id' => $car->id]) }}">
                        <div class="featured-card-image"><img src="{{ $car->img ? (str_starts_with((string) $car->img, 'inventory/') ? asset('storage/'.$car->img) : asset('uploads/'.$car->img)) : asset('assets/img/hotel.jpg') }}" alt="{{ $car->name }}" loading="lazy"></div>
                        <div class="featured-card-body"><div class="featured-card-meta"><span>{{ trim(($car->car_city ?? '').', '.($car->car_country ?? ''), ', ') ?: 'Flexible pick-up' }}</span><span>{{ $car->car_passengers ?: 'Various' }} seats</span></div><h4>{{ $car->name }}</h4><p>Review vehicle details and request a rental quote.</p><span class="featured-card-link">View car <b>→</b></span></div>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </section>
    @endif

    <section class="services-section" id="services">
        <div class="site-container">
            <div class="section-heading"><div><span class="eyebrow eyebrow-dark">ONE PLACE, MANY POSSIBILITIES</span><h2>Where would you like to go?</h2></div><p>Choose the kind of journey you have in mind. We’re bringing your travel essentials together.</p></div>
            <div class="service-grid">
                <article class="service-card service-flight"><div class="service-icon" aria-hidden="true">↗</div><span class="service-number">01 / GET THERE</span><h3>Flights</h3><p>Find routes and plan your next trip, near or far.</p><span class="service-status">Flight booking experience coming next</span></article>
                <article class="service-card service-hotel"><div class="service-icon" aria-hidden="true">⌂</div><span class="service-number">02 / STAY AWHILE</span><h3>Hotels</h3><p>Discover places to stay for every kind of getaway.</p><span class="service-status">Search managed hotel inventory</span></article>
                <article class="service-card service-tour"><div class="service-icon" aria-hidden="true">✳</div><span class="service-number">03 / EXPERIENCE MORE</span><h3>Tours</h3><p>Explore destinations through memorable experiences.</p><span class="service-status">Search available tours</span></article>
                <article class="service-card service-car"><div class="service-icon" aria-hidden="true">⌁</div><span class="service-number">04 / TAKE THE ROAD</span><h3>Car rentals</h3><p>Choose the freedom to explore at your own pace.</p><span class="service-status">Search available cars</span></article>
            </div>
        </div>
    </section>
    <section class="confidence-section" id="why-us"><div class="site-container confidence-inner"><div><span class="eyebrow">TRAVEL WITH CLARITY</span><h2>Good journeys begin with a little more confidence.</h2></div><div class="confidence-items"><div><span>01</span><h3>One place to plan</h3><p>Bring the essentials of your trip together without the clutter.</p></div><div><span>02</span><h3>Clear booking details</h3><p>Keep your itinerary and booking information easy to find.</p></div><div><span>03</span><h3>Support along the way</h3><p>Get help when you need a hand with your travel plans.</p></div></div></div></section>
    <section class="closing-section"><div class="site-container closing-inner"><div><span class="eyebrow eyebrow-dark">READY WHEN YOU ARE</span><h2>Your next story is out there.</h2><p>Start exploring and make room for something new.</p></div><a href="#services" class="closing-button">Explore services <span>↗</span></a></div></section>
</main>
@endsection
