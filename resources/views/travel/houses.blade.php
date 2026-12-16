@extends('layouts.storefront')

@php
    $purposeName = $criteria['purpose'] === 'sale' ? 'for sale' : 'for rent';
    $place = $criteria['destination'] !== '' ? $criteria['destination'] : 'all locations';
@endphp
@section('title', 'Houses '.$purposeName.($criteria['destination'] !== '' ? ' in '.$criteria['destination'] : ''))
@section('description', 'Houses, apartments and villas '.$purposeName.' with photos, prices and details.')

@section('content')
@php
    $money = fn ($amount, string $code): string => \App\Services\HouseCatalogue::money($amount, $code);
    $kindsSeen = $houses->pluck('property_type')->unique()->sort()->values();
    $houses = $houses->values();
    $bedrooms = (int) $criteria['bedrooms'];
    $hasMin = filled($criteria['min_price'] ?? null);
    $hasMax = filled($criteria['max_price'] ?? null);
@endphp
@include('travel.partials.vr-icons')
@include('travel.partials.house-icons')

<div class="vr hs" data-vr>
    <section class="vr-hero">
        <div class="vr-wrap">
            <a class="vr-back" href="{{ route('travel.module', 'houses') }}">← Back to search</a>
            <div class="vr-hero-row">
                <div>
                    <h1 class="vr-title">Houses {{ $purposeName }}{{ $criteria['destination'] !== '' ? ' in '.$criteria['destination'] : '' }}</h1>
                    <ul class="vr-trip">
                        <li>{{ $criteria['purpose'] === 'sale' ? 'For sale' : 'For rent' }}</li>
                        <li>{{ ucfirst($place) }}</li>
                        <li>{{ ($criteria['property_type'] ?? '') !== '' ? $criteria['property_type'] : 'Any type' }}</li>
                        <li>{{ $bedrooms > 0 ? $bedrooms.'+ '.($bedrooms === 1 ? 'bedroom' : 'bedrooms') : 'Any bedrooms' }}</li>
                        @if($hasMin || $hasMax)
                            <li>{{ $hasMin ? 'From '.number_format((float) $criteria['min_price']) : '' }}{{ $hasMin && $hasMax ? ' ' : '' }}{{ $hasMax ? 'Up to '.number_format((float) $criteria['max_price']) : '' }}</li>
                        @endif
                    </ul>
                </div>
                <details class="vr-modify hs-modify">
                    <summary>Modify search <svg class="vr-icon"><use href="#vr-chevron"/></svg></summary>
                    <form method="GET" action="{{ route('travel.search', 'houses') }}">
                        <label><span>For</span><select name="purpose"><option value="rent" @selected($criteria['purpose'] === 'rent')>Rent</option><option value="sale" @selected($criteria['purpose'] === 'sale')>Sale</option></select></label>
                        <label class="hs-wide"><span>Location</span><input name="destination" value="{{ $criteria['destination'] }}" maxlength="150" placeholder="City, area or street"></label>
                        <label><span>Property type</span><select name="property_type"><option value="">Any type</option>@foreach(\App\Services\HouseCatalogue::KINDS as $kind)<option value="{{ $kind }}" @selected(($criteria['property_type'] ?? '') === $kind)>{{ $kind }}</option>@endforeach</select></label>
                        <label><span>Bedrooms (min)</span><input type="number" name="bedrooms" value="{{ $bedrooms }}" min="0" max="10"></label>
                        <label><span>Lowest price</span><input type="number" name="min_price" value="{{ $criteria['min_price'] ?? '' }}" min="0" step="1" placeholder="Any"></label>
                        <label><span>Highest price</span><input type="number" name="max_price" value="{{ $criteria['max_price'] ?? '' }}" min="0" step="1" placeholder="Any"></label>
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
                <h2>Houses are opening soon</h2>
                <p>We are adding our first houses for rent and for sale. Please check back shortly.</p>
                <a class="vr-primary" href="{{ route('travel.module', 'houses') }}">Back to search</a>
            </div>
        @elseif($houses->isNotEmpty())
            <p class="vr-note">{{ $criteria['purpose'] === 'sale' ? 'Sale prices are the asking price' : 'Rent is per month' }}, in the currency each house is listed in. Call or email us to arrange a viewing.</p>

            <div class="vr-toolbar">
                <div>
                    <h2 class="vr-count"><span data-count>{{ $houses->count() }}</span> {{ \Illuminate\Support\Str::plural('house', $houses->count()) }} {{ $purposeName }}</h2>
                    <p class="vr-sub">{{ $criteria['destination'] !== '' ? 'in '.$criteria['destination'] : 'in all locations' }}</p>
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

            @if($kindsSeen->count() > 1)
                <div class="vr-kinds" role="group" aria-label="Property type">
                    <button type="button" class="vr-chip is-on" data-kind="">All types</button>
                    @foreach($kindsSeen as $kind)
                        <button type="button" class="vr-chip" data-kind="{{ $kind }}">{{ $kind }}</button>
                    @endforeach
                </div>
            @endif

            <ul class="vr-list" data-list>
                @foreach($houses as $position => $house)
                    @php
                        $photo = \App\Services\HouseCatalogue::imageUrl($house->cover_image);
                        $where = trim(implode(', ', array_filter([$house->area, $house->city])));
                        $link = route('travel.detail', ['houses', $house->id]);
                    @endphp
                    <li class="vr-card" data-rental data-rank="{{ $position }}" data-kind="{{ $house->property_type }}" data-price="{{ (float) $house->price }}" data-bedrooms="{{ (int) $house->bedrooms }}">
                        <a class="vr-photo" href="{{ $link }}" tabindex="-1" aria-hidden="true">
                            @if($photo)
                                <img src="{{ $photo }}" alt="" loading="lazy">
                            @else
                                <span class="vr-photo-empty"><svg class="vr-icon"><use href="#vr-home"/></svg>Photos coming soon</span>
                            @endif
                            <span class="hs-purpose {{ $house->purpose === 'sale' ? 'is-sale' : 'is-rent' }}">{{ $house->purpose === 'sale' ? 'For sale' : 'For rent' }}</span>
                            @if($house->featured)<span class="vr-flag hs-featured">Featured</span>@endif
                        </a>
                        <div class="vr-main">
                            <span class="vr-kind">{{ $house->property_type }}</span>
                            <h3 class="vr-name"><a href="{{ $link }}">{{ $house->title }}</a></h3>
                            @if($where !== '')
                                <p class="vr-place"><svg class="vr-icon"><use href="#vr-pin"/></svg>{{ $where }}</p>
                            @endif
                            <ul class="vr-facts">
                                <li><svg class="vr-icon"><use href="#vr-bedroom"/></svg>{{ (int) $house->bedrooms === 0 ? 'Studio' : (int) $house->bedrooms.' '.((int) $house->bedrooms === 1 ? 'bedroom' : 'bedrooms') }}</li>
                                <li><svg class="vr-icon"><use href="#vr-bath"/></svg>{{ (int) $house->bathrooms }} {{ (int) $house->bathrooms === 1 ? 'bath' : 'baths' }}</li>
                                @if((float) $house->floor_area_sqm > 0)<li><svg class="vr-icon"><use href="#hs-area"/></svg>{{ number_format((float) $house->floor_area_sqm) }} m²</li>@endif
                                @if((int) $house->parking_spaces > 0)<li><svg class="vr-icon"><use href="#hs-car"/></svg>{{ (int) $house->parking_spaces }} {{ (int) $house->parking_spaces === 1 ? 'parking space' : 'parking spaces' }}</li>@endif
                            </ul>
                        </div>
                        <div class="vr-price">
                            <p class="vr-rate"><strong>{{ $money($house->price, $house->currency) }}</strong>@if($house->purpose === 'rent')<span>per month</span>@endif</p>
                            @if($house->available_from && $house->purpose === 'rent')
                                <p class="vr-fee">Available from {{ date_create_immutable($house->available_from)->format('j M Y') }}</p>
                            @endif
                            <a class="vr-primary" href="{{ $link }}">View house</a>
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="vr-none" data-none hidden>No houses of this type. Choose another type above.</p>
        @else
            <div class="vr-empty">
                <svg class="vr-icon vr-empty-icon"><use href="#vr-home"/></svg>
                <h2>No houses match this search</h2>
                <p>Try another location, a different property type or a wider price range. You can also call or email us and we will help you find a house.</p>
                <a class="vr-primary" href="{{ route('travel.module', 'houses') }}">Change search</a>
            </div>
        @endif
    </div>
</div>
@endsection
