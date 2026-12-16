@extends('layouts.storefront')

@section('title', $house->title.($house->purpose === 'sale' ? ' | House for sale' : ' | House for rent'))
@section('description', 'Photos, details and price of '.$house->title.' in '.$house->city.'.')

@section('content')
@php
    $money = fn ($amount): string => \App\Services\HouseCatalogue::money($amount, $house->currency);
    $where = trim(implode(', ', array_filter([$house->area, $house->city])));
    $photos = collect([\App\Services\HouseCatalogue::imageUrl($house->cover_image)])
        ->merge($house->photos->map(fn ($path) => \App\Services\HouseCatalogue::imageUrl($path)))->filter()->unique()->values();
    $about = trim(strip_tags((string) $house->description));
    $isSale = $house->purpose === 'sale';
    $bedrooms = (int) $house->bedrooms;
    $furnishing = \App\Services\HouseCatalogue::FURNISHING[$house->furnishing ?? ''] ?? null;
    $subject = 'Enquiry about '.$house->title.' (house #'.$house->id.')';
    $phone = $contact['phone'];
    $email = $contact['email'];
@endphp
@include('travel.partials.vr-icons')
@include('travel.partials.house-icons')

<div class="vr vr-detail hs">
    <section class="vr-hero vr-hero-slim">
        <div class="vr-wrap">
            <a class="vr-back" href="{{ route('travel.search', ['houses', 'purpose' => $house->purpose, 'destination' => $house->city]) }}">← More houses {{ $isSale ? 'for sale' : 'for rent' }}</a>
            <span class="vr-kind vr-kind-light">{{ $house->property_type }} · {{ $isSale ? 'For sale' : 'For rent' }}</span>
            <h1 class="vr-title">{{ $house->title }}</h1>
            @if($where !== '' || $house->address)
                <p class="vr-place vr-place-light"><svg class="vr-icon"><use href="#vr-pin"/></svg>{{ $where }}{{ $where !== '' && $house->address ? ' · ' : '' }}{{ $house->address }}</p>
            @endif
        </div>
    </section>

    <div class="vr-wrap vr-body">
        @if($photos->isNotEmpty())
            <div class="vr-gallery vr-gallery-{{ min($photos->count(), 5) }}">
                @foreach($photos->take(5) as $number => $photo)
                    <img src="{{ $photo }}" alt="{{ $house->title }} photo {{ $number + 1 }}" @if($number > 0) loading="lazy" @endif>
                @endforeach
            </div>
        @endif

        <div class="vr-layout">
            <article class="vr-article">
                <ul class="vr-tiles">
                    <li><svg class="vr-icon"><use href="#vr-bedroom"/></svg><strong>{{ $bedrooms === 0 ? 'Studio' : $bedrooms }}</strong><span>{{ $bedrooms === 0 ? 'no separate bedroom' : ($bedrooms === 1 ? 'bedroom' : 'bedrooms') }}</span></li>
                    <li><svg class="vr-icon"><use href="#vr-bath"/></svg><strong>{{ (int) $house->bathrooms }}</strong><span>{{ (int) $house->bathrooms === 1 ? 'bathroom' : 'bathrooms' }}</span></li>
                    <li><svg class="vr-icon"><use href="#hs-car"/></svg><strong>{{ (int) $house->parking_spaces }}</strong><span>{{ (int) $house->parking_spaces === 1 ? 'parking space' : 'parking spaces' }}</span></li>
                    <li><svg class="vr-icon"><use href="#hs-area"/></svg><strong>{{ (float) $house->floor_area_sqm > 0 ? number_format((float) $house->floor_area_sqm).' m²' : '—' }}</strong><span>floor area</span></li>
                </ul>

                <section class="vr-section">
                    <h2>About this {{ strtolower($house->property_type) }}</h2>
                    <div class="vr-prose">{!! nl2br(e($about !== '' ? $about : 'More about this house will be added soon. Call or email us and we will gladly answer your questions.')) !!}</div>
                </section>

                @if(count($house->feature_names) > 0)
                    <section class="vr-section">
                        <h2>Features</h2>
                        <ul class="vr-amenities">
                            @foreach($house->feature_names as $feature)
                                <li><svg class="vr-icon"><use href="#vr-check"/></svg>{{ $feature }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="vr-section">
                    <h2>Property details</h2>
                    <dl class="vr-dl">
                        <div><dt>Property type</dt><dd>{{ $house->property_type }}</dd></div>
                        <div><dt>Offer</dt><dd>{{ $isSale ? 'For sale' : 'For rent (monthly)' }}</dd></div>
                        @if((float) $house->floor_area_sqm > 0)<div><dt>Floor area</dt><dd>{{ number_format((float) $house->floor_area_sqm) }} m²</dd></div>@endif
                        @if((float) $house->plot_area_sqm > 0)<div><dt>Plot size</dt><dd>{{ number_format((float) $house->plot_area_sqm) }} m²</dd></div>@endif
                        @if($furnishing && ! $isSale)<div><dt>Furnishing</dt><dd>{{ $furnishing }}</dd></div>@endif
                        @if(filled($house->title_status) && $isSale)<div><dt>Title</dt><dd>{{ $house->title_status }}</dd></div>@endif
                        @if($house->available_from && ! $isSale)<div><dt>Available from</dt><dd>{{ date_create_immutable($house->available_from)->format('j M Y') }}</dd></div>@endif
                        <div><dt>Reference</dt><dd>House #{{ $house->id }}</dd></div>
                    </dl>
                </section>
            </article>

            <aside class="vr-aside">
                <div class="vr-box">
                    <p class="vr-rate"><strong>{{ $money($house->price) }}</strong>@if(! $isSale)<span>per month</span>@endif</p>
                    <p class="vr-fee">{{ $isSale ? 'Asking price' : 'Monthly rent' }}</p>
                    <div class="vr-soon">
                        <strong>Interested in this house?</strong>
                        <p>Call or email us with the house number (#{{ $house->id }}) and we will arrange a viewing and answer your questions.</p>
                    </div>
                    @if($phone !== '' || $email !== '')
                        <div class="vr-contact">
                            @if($phone !== '')<a class="vr-primary" href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}"><svg class="vr-icon"><use href="#vr-phone"/></svg>Call {{ $phone }}</a>@endif
                            @if($email !== '')<a class="vr-secondary" href="mailto:{{ $email }}?subject={{ rawurlencode($subject) }}"><svg class="vr-icon"><use href="#vr-mail"/></svg>Email {{ $email }}</a>@endif
                        </div>
                    @endif
                </div>
            </aside>
        </div>

        @if($similar->isNotEmpty())
            <section class="hs-similar">
                <h2>More houses {{ $isSale ? 'for sale' : 'for rent' }}</h2>
                <ul>
                    @foreach($similar as $other)
                        @php $otherPhoto = \App\Services\HouseCatalogue::imageUrl($other->cover_image); @endphp
                        <li>
                            <a href="{{ route('travel.detail', ['houses', $other->id]) }}">
                                <span class="hs-similar-photo">@if($otherPhoto)<img src="{{ $otherPhoto }}" alt="" loading="lazy">@else<svg class="vr-icon"><use href="#vr-home"/></svg>@endif</span>
                                <strong>{{ $other->title }}</strong>
                                <span>{{ trim(implode(', ', array_filter([$other->area, $other->city]))) }}</span>
                                <span class="hs-similar-price">{{ \App\Services\HouseCatalogue::money($other->price, $other->currency) }}{{ $other->purpose === 'rent' ? ' / month' : '' }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>
@endsection
