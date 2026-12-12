@extends('layouts.storefront')

@section('title', ucfirst($module).' search results')
@section('description', 'Explore matching '. $module .' in our travel catalogue.')

@section('content')
<main class="results-page">
    <section class="results-hero">
        <div class="site-container">
            <a href="{{ route('home') }}#search" class="results-back">← Back to search</a>
            <span class="eyebrow eyebrow-dark">YOUR SEARCH</span>
            <h1>{{ $module === 'cars' ? 'Cars for your journey' : ($module === 'hotels' ? 'Places to stay' : ($module === 'tours' ? 'Experiences to explore' : 'Flight search')) }}</h1>
            <p>
                @if($module === 'hotels')
                    {{ $criteria['destination'] }} · {{ $criteria['checkin'] }} to {{ $criteria['checkout'] }} · {{ $criteria['rooms'] }} room(s), {{ $criteria['adults'] }} adult(s)
                @elseif($module === 'tours')
                    {{ $criteria['destination'] }} · {{ $criteria['date'] }} · {{ $criteria['adults'] }} adult(s), {{ $criteria['children'] ?? 0 }} child(ren)
                @elseif($module === 'cars')
                    {{ $criteria['pickup_location'] }} · {{ $criteria['pickup_date'] }} to {{ $criteria['return_date'] }} · {{ $criteria['passengers'] }} passenger(s)
                @else
                    Your flight search is ready for the supplier connection.
                @endif
            </p>
        </div>
    </section>

    <section class="results-content site-container">
        @if($notice)
            <div class="results-notice"><strong>Availability update</strong><p>{{ $notice }}</p></div>
        @endif

        @if($module !== 'flights')
            <div class="results-heading">
                <div><span class="eyebrow eyebrow-dark">MATCHING OPTIONS</span><h2>{{ $results->count() }} {{ Str::plural(rtrim($module, 's'), $results->count()) }} found</h2></div>
                <a href="{{ route('home') }}#search" class="results-edit">Edit search</a>
            </div>
            @forelse($results as $item)
                <article class="result-card">
                    <div class="result-image">
                        @if($module === 'hotels')
                            <img src="{{ $item->img ? (str_starts_with((string) $item->img, 'inventory/') ? asset('storage/'.$item->img) : asset('uploads/'.$item->img)) : asset('assets/img/hotel.jpg') }}" alt="{{ $item->name }}" loading="lazy">
                        @elseif($module === 'tours')
                            <img src="{{ $item->img ? (str_starts_with((string) $item->img, 'inventory/') ? asset('storage/'.$item->img) : asset('uploads/'.$item->img)) : asset('assets/img/hotel.jpg') }}" alt="{{ $item->name }}" loading="lazy">
                        @else
                            <img src="{{ $item->img ? (str_starts_with((string) $item->img, 'inventory/') ? asset('storage/'.$item->img) : asset('uploads/'.$item->img)) : asset('assets/img/hotel.jpg') }}" alt="{{ $item->name }}" loading="lazy">
                        @endif
                    </div>
                    <div class="result-main">
                        <span class="result-type">{{ ucfirst($module === 'cars' ? 'Car rental' : rtrim($module, 's')) }}</span>
                        <h3>{{ $item->name }}</h3>
                        <p class="result-location">⌖ {{ $module === 'hotels' ? $item->location : ($module === 'tours' ? ($item->location ?: 'Location to be confirmed') : trim(($item->car_city ?? '').' '.($item->car_country ?? ''))) }}</p>
                        @if($module === 'hotels')
                            <div class="result-tags"><span>{{ $item->room_name }} room</span><span>{{ $item->available_rooms }} room(s) available</span><span>{{ $item->nights }} night(s)</span></div>
                        @elseif($module === 'tours')
                            <div class="result-tags"><span>{{ $item->tour_days ?: 'Flexible' }} {{ $item->tour_days ? 'day(s)' : 'duration' }}</span><span>Up to {{ $item->tour_max_adults }} adults</span></div>
                        @else
                            <div class="result-tags"><span>{{ $item->car_passengers ?: 'Capacity varies' }} passengers</span><span>{{ $item->car_transmission ?: 'Transmission varies' }}</span><span>{{ $item->car_baggage ?: 'Luggage varies' }} luggage</span></div>
                        @endif
                    </div>
                    <div class="result-price">
                        @if($module === 'hotels')
                            <strong>{{ $item->currency }} {{ number_format($item->price, 2) }}</strong>
                            <small>total stay · taxes/fees subject to booking terms</small>
                            <small>Managed inventory · {{ $item->room_name }}</small>
                        @elseif($module === 'tours')
                            <strong>{{ $currency }} {{ number_format((float) $item->tour_adult_price, 2) }}</strong>
                            <small>per adult · child {{ $currency }} {{ number_format((float) $item->tour_child_price, 2) }}</small>
                            <small>Final price confirmed in quote</small>
                        @else
                            <strong>{{ $item->currency }} {{ number_format((float) $item->price, 2) }}</strong>
                            <small>listed rental rate · final quote required</small>
                            <small>Pickup: {{ $item->airport_code }}</small>
                        @endif
                        <span class="result-availability">{{ $module === 'hotels' ? 'Inventory checked for your dates' : 'Listed in our catalogue' }}</span>
                        <a class="results-primary result-details-link" href="{{ route('travel.detail', [$module, $item->id]) }}">View details <span>↗</span></a>
                    </div>
                </article>
            @empty
                <div class="results-empty">
                    <div class="empty-mark">⌕</div>
                    <h2>No matching {{ $module }} found</h2>
                    <p>Try a nearby destination or adjust your dates and party size. We only show items that match the information currently held in our catalogue.</p>
                    <a href="{{ route('home') }}#search" class="results-primary">Change search <span>↗</span></a>
                </div>
            @endforelse
        @else
            <div class="results-empty">
                <div class="empty-mark">↗</div>
                <h2>Flight search is ready for connection</h2>
                <p>The flight search and results design is in place. Live availability will appear here once the selected flight supplier is connected. No sample or unverified fares are shown.</p>
                <a href="{{ route('home') }}#search" class="results-primary">Back to search <span>↗</span></a>
            </div>
        @endif
    </section>
</main>
@endsection
