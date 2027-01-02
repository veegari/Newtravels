@extends('layouts.storefront')

@section('title', $rental->name.' | Vacation rental')
@section('description', 'Photos, amenities, house rules and the nightly rate for '.$rental->name.'.')

@section('content')
@php
    $place = trim(implode(', ', array_filter([$rental->location, $rental->country_name])));
    $cover = \App\Services\VacationRentalCatalogue::imageUrl($rental->img);
    $photos = collect([$cover])->merge($rental->gallery->map(fn ($path) => \App\Services\VacationRentalCatalogue::imageUrl($path)))
        ->filter()->unique()->values();
    $galleryPhotos = $photos->reject(fn ($photo) => $photo === $cover)->values();
    $money = fn (float $amount): string => $rental->currency.' '.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    $text = fn (?string $value): string => trim(strip_tags((string) $value));
    $phone = $text($rental->hotel_phone ?? null);
    $email = $text($rental->hotel_email ?? null);
    $about = $text($rental->desc ?? null);
    $rules = $text($rental->house_rules ?? null);
    $policy = $text($rental->policy ?? null);
    $cancellation = $text($rental->cancellation ?? null);
    $beds = (int) $rental->beds;
    $bedrooms = (int) $rental->bedrooms;
    $today = now('Africa/Dar_es_Salaam')->toDateString();
    $back = route('travel.search', ['vacation-rentals', 'destination' => $rental->location ?: $rental->name, 'checkin' => $stay['checkin'] ?? now('Africa/Dar_es_Salaam')->addDay()->toDateString(), 'checkout' => $stay['checkout'] ?? now('Africa/Dar_es_Salaam')->addDays(3)->toDateString(), 'adults' => $stay['guests'] ?? 2]);
@endphp
@include('travel.partials.vr-icons')

@include('travel.partials.photo-viewer')

<div class="vr vr-detail">
    <section class="hotel-detail-hero">
        @if($cover)
            <img class="hotel-detail-hero-image" src="{{ $cover }}" alt="{{ $rental->name }}">
        @endif
        <div class="hotel-detail-hero-shade"></div>
        <div class="site-container hotel-detail-hero-content">
            <a href="{{ $stay ? $back : route('travel.module', 'vacation-rentals') }}" class="results-back">← {{ $stay ? 'Back to results' : 'Back to search' }}</a>
            <span class="eyebrow eyebrow-dark">{{ strtoupper($rental->property_kind ?: 'VACATION RENTAL') }}</span>
            <h1>{{ $rental->name }}</h1>
            @php $rentalPlace = trim($place.($rental->address ? ', '.$rental->address : ''), ', '); @endphp
            @if($rentalPlace !== '')
                <p class="hotel-hero-place"><span class="hotel-hero-where"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.6"/></svg>{{ $rentalPlace }}</span></p>
            @endif
            @if($galleryPhotos->isNotEmpty())
                <script type="application/json" id="rental-photos">@json($photos)</script>
                <a class="hotel-gallery-shortcut" href="{{ $photos->first() }}" data-photos="#rental-photos" data-title="{{ $rental->name }}" aria-label="View all {{ $photos->count() }} photos of {{ $rental->name }}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="14" rx="3"/><circle cx="12" cy="13" r="3.4"/><path d="M8 6l1.4-2h5.2L16 6"/></svg><span>View all {{ $photos->count() }} photos</span></a>
                <div class="hotel-hero-thumbnails" aria-label="Property photo previews">
                    @foreach($photos->slice($cover ? 1 : 0, 4) as $photoIndex => $galleryImage)
                        <a href="{{ $galleryImage }}" data-photos="#rental-photos" data-start="{{ $photoIndex }}" data-title="{{ $rental->name }}" aria-label="Open photo {{ $photoIndex + 1 }} of {{ $photos->count() }}">
                            <img src="{{ $galleryImage }}" alt="" loading="lazy">
                        </a>
                    @endforeach
                    <a class="hotel-hero-more" href="{{ $photos->first() }}" data-photos="#rental-photos" data-title="{{ $rental->name }}">{{ $photos->count() }} photos</a>
                </div>
            @endif
        </div>
    </section>

    <div class="vr-wrap vr-body">
        <div class="vr-layout">
            <article class="vr-article">
                <ul class="vr-tiles">
                    <li><svg class="vr-icon"><use href="#vr-guests"/></svg><strong>{{ (int) $rental->max_guests }}</strong><span>{{ (int) $rental->max_guests === 1 ? 'guest' : 'guests' }}</span></li>
                    <li><svg class="vr-icon"><use href="#vr-bedroom"/></svg><strong>{{ $bedrooms === 0 ? 'Studio' : $bedrooms }}</strong><span>{{ $bedrooms === 0 ? 'no separate bedroom' : ($bedrooms === 1 ? 'bedroom' : 'bedrooms') }}</span></li>
                    <li><svg class="vr-icon"><use href="#vr-bed"/></svg><strong>{{ $beds }}</strong><span>{{ $beds === 1 ? 'bed' : 'beds' }}</span></li>
                    <li><svg class="vr-icon"><use href="#vr-bath"/></svg><strong>{{ (int) $rental->bathrooms }}</strong><span>{{ (int) $rental->bathrooms === 1 ? 'bathroom' : 'bathrooms' }}</span></li>
                </ul>

                <section class="vr-section">
                    <h2>About this {{ strtolower($rental->property_kind) }}</h2>
                    <div class="vr-prose">{!! nl2br(e($about !== '' ? $about : 'More about this place will be added soon. Contact us and we will gladly answer your questions.')) !!}</div>
                </section>

                @if($rental->amenity_names->isNotEmpty())
                    <section class="vr-section">
                        <h2>What this place offers</h2>
                        <ul class="vr-amenities">
                            @foreach($rental->amenity_names as $amenity)
                                <li><svg class="vr-icon"><use href="#vr-check"/></svg>{{ $amenity }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="vr-section">
                    <h2>Stay details</h2>
                    <dl class="vr-dl">
                        @if(filled($rental->checkin ?? null))<div><dt>Check-in</dt><dd>{{ $text($rental->checkin ?? null) }}</dd></div>@endif
                        @if(filled($rental->checkout ?? null))<div><dt>Check-out</dt><dd>{{ $text($rental->checkout ?? null) }}</dd></div>@endif
                        <div><dt>Minimum stay</dt><dd>{{ (int) $rental->min_nights }} {{ (int) $rental->min_nights === 1 ? 'night' : 'nights' }}</dd></div>
                        @if($rental->max_nights !== null)<div><dt>Maximum stay</dt><dd>{{ (int) $rental->max_nights }} nights</dd></div>@endif
                        <div><dt>Guests</dt><dd>Up to {{ (int) $rental->max_guests }}</dd></div>
                    </dl>
                </section>

                @if($rules !== '')
                    <section class="vr-section">
                        <h2>House rules</h2>
                        <div class="vr-prose">{!! nl2br(e($rules)) !!}</div>
                    </section>
                @endif

                @if($policy !== '' || $cancellation !== '')
                    <section class="vr-section">
                        <h2>Policies</h2>
                        @if($cancellation !== '')<h3>Cancellation</h3><div class="vr-prose">{!! nl2br(e($cancellation)) !!}</div>@endif
                        @if($policy !== '')<h3>Property policy</h3><div class="vr-prose">{!! nl2br(e($policy)) !!}</div>@endif
                    </section>
                @endif
            </article>

            <aside class="vr-aside">
                <div class="vr-box">
                    <p class="vr-rate"><strong>{{ $money((float) $rental->nightly_rate) }}</strong><span>per night</span></p>
                    @if((float) $rental->cleaning_fee > 0)
                        <p class="vr-fee">plus a one-time cleaning fee of {{ $money((float) $rental->cleaning_fee) }}</p>
                    @endif

                    <form class="vr-estimate" method="GET" action="{{ route('travel.detail', ['vacation-rentals', $rental->id]) }}">
                        @if($selectedLanguage !== '')<input type="hidden" name="lang" value="{{ $selectedLanguage }}">@endif
                        <label><span>Check-in</span><input type="date" name="checkin" value="{{ $stay['checkin'] ?? '' }}" min="{{ $today }}" required></label>
                        <label><span>Check-out</span><input type="date" name="checkout" value="{{ $stay['checkout'] ?? '' }}" min="{{ $today }}" required></label>
                        <label class="vr-wide"><span>Guests</span><input type="number" name="guests" value="{{ $stay['guests'] ?? 2 }}" min="1" max="{{ (int) $rental->max_guests }}" required></label>
                        <button type="submit">Check price</button>
                    </form>

                    @if($stayError)
                        <p class="vr-problem" role="alert">{{ $stayError }}</p>
                    @endif

                    @if($stay)
                        <div class="vr-quote" aria-live="polite">
                            @foreach($stay['problems'] as $problem)
                                <p class="vr-problem" role="alert">{{ $problem }}</p>
                            @endforeach
                            @if(($availability ?? 'unknown') === 'unavailable')
                                <p class="vr-problem" role="alert">Sorry, this place is already booked for some of those dates. Please try other dates, or contact us and we will suggest alternatives.</p>
                            @elseif(($availability ?? 'unknown') === 'available')
                                <p class="vr-good">These dates look free on the host's calendar. We still confirm availability with you before the stay is final.</p>
                            @endif
                            <dl>
                                <div><dt>{{ $money((float) $rental->nightly_rate) }} × {{ $stay['nights'] }} {{ $stay['nights'] === 1 ? 'night' : 'nights' }}</dt><dd>{{ $money($stay['subtotal']) }}</dd></div>
                                @if($stay['cleaning_fee'] > 0)<div><dt>Cleaning fee</dt><dd>{{ $money($stay['cleaning_fee']) }}</dd></div>@endif
                                <div class="vr-quote-total"><dt>Total</dt><dd>{{ $money($stay['total']) }}</dd></div>
                            </dl>
                        </div>
                    @endif

                    <div class="vr-soon">
                        <strong>Online booking opens soon</strong>
                        <p>This price is an estimate. To reserve this place or ask about your dates, contact us and we will confirm availability.</p>
                    </div>

                    @if($phone !== '' || $email !== '')
                        <div class="vr-contact">
                            @if($phone !== '')<a class="vr-primary" href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}"><svg class="vr-icon"><use href="#vr-phone"/></svg>Call {{ $phone }}</a>@endif
                            @if($email !== '')<a class="vr-secondary" href="mailto:{{ $email }}?subject={{ rawurlencode('Enquiry about '.$rental->name) }}"><svg class="vr-icon"><use href="#vr-mail"/></svg>Email the host</a>@endif
                        </div>
                    @endif
                </div>
            </aside>
        </div>
    </div>
</div>
@endsection
