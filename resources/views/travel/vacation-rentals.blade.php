@extends('layouts.storefront')

@section('title', 'Vacation rentals in '.$criteria['destination'])
@section('description', 'Apartments, houses and villas for your stay, with the nightly rate and the total for your dates.')

@section('content')
@php
    $checkin = date_create_immutable($criteria['checkin']);
    $checkout = date_create_immutable($criteria['checkout']);
    $nights = (int) $checkin->diff($checkout)->days;
    $guests = (int) $criteria['adults'] + (int) $criteria['children'];
    $bedrooms = (int) $criteria['bedrooms'];
    $money = fn (float $amount, string $code): string => $code.' '.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    $kinds = $rentals->pluck('property_kind')->unique()->sort()->values();
    $rentals = $rentals->values();
@endphp
@include('travel.partials.vr-icons')

<div class="vr" data-vr>
    <section class="vr-hero">
        <div class="vr-wrap">
            <a class="vr-back" href="{{ route('travel.module', 'vacation-rentals') }}">← Back to search</a>
            <div class="vr-hero-row">
                <div>
                    <h1 class="vr-title">Vacation rentals in {{ $criteria['destination'] }}</h1>
                    <ul class="vr-trip">
                        <li>{{ $checkin->format('D j M') }} – {{ $checkout->format('D j M Y') }}</li>
                        <li>{{ $nights }} {{ $nights === 1 ? 'night' : 'nights' }}</li>
                        <li>{{ $guests }} {{ $guests === 1 ? 'guest' : 'guests' }}</li>
                        <li>{{ $bedrooms > 0 ? $bedrooms.'+ '.($bedrooms === 1 ? 'bedroom' : 'bedrooms') : 'Any bedrooms' }}</li>
                    </ul>
                </div>
                <details class="vr-modify">
                    <summary>Modify search <svg class="vr-icon"><use href="#vr-chevron"/></svg></summary>
                    <form method="GET" action="{{ route('travel.search', 'vacation-rentals') }}">
                        <label><span>Destination or property</span><input name="destination" value="{{ $criteria['destination'] }}" maxlength="150" required></label>
                        <label><span>Check-in</span><input type="date" name="checkin" value="{{ $criteria['checkin'] }}" min="{{ now('Africa/Dar_es_Salaam')->toDateString() }}" required></label>
                        <label><span>Check-out</span><input type="date" name="checkout" value="{{ $criteria['checkout'] }}" min="{{ now('Africa/Dar_es_Salaam')->toDateString() }}" required></label>
                        <label><span>Adults</span><input type="number" name="adults" value="{{ $criteria['adults'] }}" min="1" max="30" required></label>
                        <label><span>Children</span><input type="number" name="children" value="{{ $criteria['children'] }}" min="0" max="10"></label>
                        <label><span>Bedrooms</span><input type="number" name="bedrooms" value="{{ $bedrooms }}" min="0" max="10"></label>
                        <button type="submit">Search</button>
                    </form>
                </details>
            </div>
        </div>
    </section>

    <div class="vr-wrap vr-body">
        @if(! $ready)
            <div class="vr-empty">
                <svg class="vr-icon vr-empty-icon"><use href="#vr-home"/></svg>
                <h2>Vacation rentals are opening soon</h2>
                <p>We are adding our first apartments, houses and villas. Please check back shortly, or search Hotels for places to stay now.</p>
                <a class="vr-primary" href="{{ route('travel.module', 'vacation-rentals') }}">Back to search</a>
            </div>
        @else
            <p class="vr-note">Prices are per night in the currency each host lists, and the total includes the cleaning fee. Availability for your dates is confirmed when booking opens.</p>

            @if($rentals->isNotEmpty())
                <div class="vr-toolbar">
                    <div>
                        <h2 class="vr-count"><span data-count>{{ $rentals->count() }}</span> {{ \Illuminate\Support\Str::plural('rental', $rentals->count()) }} found</h2>
                        <p class="vr-sub">in {{ $criteria['destination'] }}</p>
                    </div>
                    <label class="vr-sort"><span>Sort by</span>
                        <select data-sort>
                            <option value="recommended">Recommended</option>
                            <option value="cheapest">Lowest price</option>
                            <option value="priciest">Highest price</option>
                            <option value="bedrooms">Most bedrooms</option>
                        </select>
                    </label>
                </div>

                @if($kinds->count() > 1)
                    <div class="vr-kinds" role="group" aria-label="Property type">
                        <button type="button" class="vr-chip is-on" data-kind="">All types</button>
                        @foreach($kinds as $kind)
                            <button type="button" class="vr-chip" data-kind="{{ $kind }}">{{ $kind }}</button>
                        @endforeach
                    </div>
                @endif

                <ul class="vr-list" data-list>
                    @foreach($rentals as $position => $rental)
                        @php
                            $photo = \App\Services\VacationRentalCatalogue::imageUrl($rental->img);
                            $place = trim(implode(', ', array_filter([$rental->location, $rental->country_name])));
                            $link = route('travel.detail', ['vacation-rentals', $rental->id, 'checkin' => $criteria['checkin'], 'checkout' => $criteria['checkout'], 'guests' => $guests]);
                        @endphp
                        <li class="vr-card" data-rental data-rank="{{ $position }}" data-kind="{{ $rental->property_kind }}" data-price="{{ (float) $rental->nightly_rate }}" data-bedrooms="{{ (int) $rental->bedrooms }}">
                            <a class="vr-photo" href="{{ $link }}" tabindex="-1" aria-hidden="true">
                                @if($photo)
                                    <img src="{{ $photo }}" alt="" loading="lazy">
                                @else
                                    <span class="vr-photo-empty"><svg class="vr-icon"><use href="#vr-home"/></svg>Photos coming soon</span>
                                @endif
                                @if($rental->featured)<span class="vr-flag">Featured</span>@endif
                            </a>
                            <div class="vr-main">
                                <span class="vr-kind">{{ $rental->property_kind }}</span>
                                <h3 class="vr-name"><a href="{{ $link }}">{{ $rental->name }}</a></h3>
                                @if($place !== '')
                                    <p class="vr-place"><svg class="vr-icon"><use href="#vr-pin"/></svg>{{ $place }}</p>
                                @endif
                                <ul class="vr-facts">
                                    <li><svg class="vr-icon"><use href="#vr-guests"/></svg>Sleeps {{ (int) $rental->max_guests }}</li>
                                    <li><svg class="vr-icon"><use href="#vr-bedroom"/></svg>{{ (int) $rental->bedrooms === 0 ? 'Studio' : (int) $rental->bedrooms.' '.((int) $rental->bedrooms === 1 ? 'bedroom' : 'bedrooms') }}</li>
                                    <li><svg class="vr-icon"><use href="#vr-bed"/></svg>{{ (int) $rental->beds }} {{ (int) $rental->beds === 1 ? 'bed' : 'beds' }}</li>
                                    <li><svg class="vr-icon"><use href="#vr-bath"/></svg>{{ (int) $rental->bathrooms }} {{ (int) $rental->bathrooms === 1 ? 'bath' : 'baths' }}</li>
                                </ul>
                            </div>
                            <div class="vr-price">
                                <p class="vr-rate"><strong>{{ $money((float) $rental->nightly_rate, $rental->currency) }}</strong><span>per night</span></p>
                                <p class="vr-total">{{ $money((float) $rental->total, $rental->currency) }} for {{ $rental->nights }} {{ $rental->nights === 1 ? 'night' : 'nights' }}</p>
                                @if((float) $rental->cleaning_fee > 0)
                                    <p class="vr-fee">incl. {{ $money((float) $rental->cleaning_fee, $rental->currency) }} cleaning fee</p>
                                @endif
                                @if($rental->calendar_checked ?? false)
                                    <p class="vr-fee">Dates free on the host's calendar</p>
                                @endif
                                <a class="vr-primary" href="{{ $link }}">View rental</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <p class="vr-none" data-none hidden>No rentals of this type. Choose another type above.</p>
            @else
                <div class="vr-empty">
                    <svg class="vr-icon vr-empty-icon"><use href="#vr-home"/></svg>
                    <h2>No rentals match this search</h2>
                    <p>Try another destination, fewer bedrooms or a different length of stay. Some rentals only accept stays of a minimum number of nights.</p>
                    <a class="vr-primary" href="{{ route('travel.module', 'vacation-rentals') }}">Change search</a>
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
