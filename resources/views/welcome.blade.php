@extends('layouts.storefront')

@section('title', 'Discover your next journey')
@section('description', 'Explore flights, hotels, tours and car rentals. Find the right trip and book with confidence.')

@section('content')
<main>
    <section class="home-hero">
        <div class="hero-orb hero-orb-one"></div><div class="hero-orb hero-orb-two"></div>
        <div class="site-container hero-content">
            <div class="hero-copy">
                <span class="eyebrow"><span class="eyebrow-dot"></span> GET IT RIGHT HERE</span>
                <h1>Everything you need, <em>all in one place.</em></h1>
                <p class="hero-lead">Find your next stay, flight or unforgettable experience — all in one place.</p>
            </div>
            <div class="hero-art" aria-label="Abstract landscape inspired by travel">
                <div class="art-sun"></div><div class="art-mountain art-mountain-back"></div><div class="art-mountain art-mountain-front"></div><div class="art-water"></div>
                <div class="art-stamp"><span>THE WORLD</span><strong>IS<br>WAITING</strong><small>Make it yours.</small></div>
                <div class="art-caption"><span class="caption-mark">✳</span><span><strong>New places.</strong><small>New perspectives.</small></span></div>
            </div>
        </div>
        <div class="hero-bottom-line"></div>
    <section class="ts-section" id="search" aria-label="Search for travel">
        <div class="site-container">
            @include('partials.home-search')
            <div class="search-assurance"><span>Clear booking details</span><span>Secure checkout</span><span>Help when you need it</span></div>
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
