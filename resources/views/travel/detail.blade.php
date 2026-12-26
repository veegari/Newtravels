@extends('layouts.storefront')

@section('title', $item->name.' | '.ucfirst(rtrim($module, 's')))
@section('description', 'Explore details, features and booking information for '.$item->name.'.')

@section('content')
<main class="results-page">
    @php
        // Photos uploaded in the admin live on the public disk (the cloud bucket); older photos are plain files in uploads/.
        $photoUrl = fn ($path) => str_starts_with((string) $path, 'inventory/')
            ? \Illuminate\Support\Facades\Storage::disk('public')->url($path)
            : asset('uploads/'.$path);
    @endphp
    @if($module === 'hotels')
        @php
            $hasHotelMainImage = !empty($item->img);
            $hotelMainImage = $hasHotelMainImage ? $photoUrl($item->img) : asset('assets/img/hotel.jpg');
            // The photo viewer shows the banner photo first, then the gallery.
            $hotelPhotos = collect($hasHotelMainImage ? [$hotelMainImage] : [])->merge($item->gallery->map($photoUrl))->filter()->unique()->values();
            $hotelStars = max(0, min(5, (int) $item->stars));
            $hotelPlace = trim(($item->city_name ?? '').', '.($item->country_name ?? ''), ', ') ?: ($item->location ?? '');
        @endphp
        @include('travel.partials.photo-viewer')
        <section class="hotel-detail-hero">
            <img class="hotel-detail-hero-image" src="{{ $hotelMainImage }}" alt="{{ $item->name }}">
            <div class="hotel-detail-hero-shade"></div>
            <div class="site-container hotel-detail-hero-content">
                <a href="{{ url()->previous() }}" class="results-back">← Back to results</a>
                <span class="eyebrow eyebrow-dark">HOTEL</span>
                <h1>{{ $item->name }}</h1>
                <p class="hotel-hero-place">
                    @if($hotelPlace !== '')<span class="hotel-hero-where"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.6"/></svg>{{ $hotelPlace }}</span>@endif
                    @if($hotelStars > 0)<span class="hotel-hero-stars" role="img" aria-label="{{ $hotelStars }}-star hotel">{{ str_repeat('★', $hotelStars) }}</span>@endif
                </p>
                @if($item->gallery->isNotEmpty())
                    <script type="application/json" id="hotel-photos">@json($hotelPhotos)</script>
                    <a class="hotel-gallery-shortcut" href="{{ $hotelPhotos->first() }}" data-photos="#hotel-photos" data-title="{{ $item->name }}" aria-label="View all {{ $hotelPhotos->count() }} photos of {{ $item->name }}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="14" rx="3"/><circle cx="12" cy="13" r="3.4"/><path d="M8 6l1.4-2h5.2L16 6"/></svg><span>View all {{ $hotelPhotos->count() }} photos</span></a>
                    <div class="hotel-hero-thumbnails" aria-label="Hotel photo previews">
                        @foreach($hotelPhotos->slice($hasHotelMainImage ? 1 : 0, 4) as $photoIndex => $heroPhoto)
                            <a href="{{ $heroPhoto }}" data-photos="#hotel-photos" data-start="{{ $photoIndex }}" data-title="{{ $item->name }}" aria-label="Open photo {{ $photoIndex + 1 }} of {{ $hotelPhotos->count() }}">
                                <img src="{{ $heroPhoto }}" alt="" loading="lazy">
                            </a>
                        @endforeach
                        <a class="hotel-hero-more" href="{{ $hotelPhotos->first() }}" data-photos="#hotel-photos" data-title="{{ $item->name }}">{{ $hotelPhotos->count() }} photos</a>
                    </div>
                @endif
            </div>
        </section>
    @else
    <section class="results-hero">
        <div class="site-container">
            <a href="{{ url()->previous() }}" class="results-back">← Back to results</a>
            <span class="eyebrow eyebrow-dark">{{ strtoupper($module === 'cars' ? 'CAR RENTAL' : rtrim($module, 's')) }}</span>
            <h1>{{ $item->name }}</h1>
            <p>{{ $module === 'hotels' ? (trim(($item->city_name ?? '').', '.($item->country_name ?? ''), ', ') ?: ($item->location ?? '')) : ($item->location ?? $item->car_city ?? '') }}</p>
            @if($languages->isNotEmpty())
                <form method="GET" class="d-flex align-items-center gap-2 mt-3" style="max-width:260px">
                    <label for="detail-language" class="small mb-0">Language</label>
                    <select id="detail-language" class="form-select form-select-sm" name="lang" onchange="this.form.submit()">
                        <option value="">Default</option>
                        @foreach($languages as $language)
                            <option value="{{ $language->language_code }}" @selected($selectedLanguage === $language->language_code)>{{ $language->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>
    </section>
    @endif

    <section class="results-content site-container">
        <div class="detail-layout">
            <article class="detail-main">
                @if($module !== 'hotels')
                <div class="detail-cover">
                    <img src="{{ !empty($item->img) ? (str_starts_with((string) $item->img, 'inventory/') ? \Illuminate\Support\Facades\Storage::disk('public')->url($item->img) : asset('uploads/'.$item->img)) : asset('assets/img/hotel.jpg') }}" alt="{{ $item->name }}">
                </div>
                @if($item->gallery->isNotEmpty())
                    <div class="row g-2 mt-2 mb-3">
                        @foreach($item->gallery as $galleryImage)
                            <div class="col-4 col-md-3"><img class="img-fluid rounded" style="width:100%;height:110px;object-fit:cover" src="{{ str_starts_with((string)$galleryImage, 'inventory/') ? \Illuminate\Support\Facades\Storage::disk('public')->url($galleryImage) : asset('uploads/'.$galleryImage) }}" alt="{{ $item->name }} gallery image" loading="lazy"></div>
                        @endforeach
                    </div>
                @endif
                @endif
                <div class="detail-copy{{ $module === 'hotels' ? ' detail-copy-hotel' : '' }}">
                    <h2>About this {{ $module === 'cars' ? 'vehicle' : rtrim($module, 's') }}</h2>
                    @if($module === 'tours')
                        <div class="detail-description">{!! nl2br(e(strip_tags((string) ($item->desc ?? 'More information will be provided by our travel team.')))) !!}</div>
                        <div class="detail-facts">
                            @if($item->type_name)<span>{{ $item->type_name }}</span>@endif
                            @if($item->tour_days)<span>{{ $item->tour_days }} days</span>@endif
                            @if($item->tour_max_adults)<span>Up to {{ $item->tour_max_adults }} adults</span>@endif
                        </div>
                        @if($item->inclusions->isNotEmpty())
                            <h3>Included</h3><ul>@foreach($item->inclusions as $entry)<li>{{ $entry }}</li>@endforeach</ul>
                        @endif
                        @if($item->exclusions->isNotEmpty())
                            <h3>Not included</h3><ul>@foreach($item->exclusions as $entry)<li>{{ $entry }}</li>@endforeach</ul>
                        @endif
                        @if($item->itinerary->isNotEmpty())
                            <h3>Itinerary</h3><ol>@foreach($item->itinerary as $entry)<li>{{ $entry }}</li>@endforeach</ol>
                        @endif
                    @elseif($module === 'cars')
                        <div class="detail-description">{!! nl2br(e(strip_tags((string) ($item->desc ?? 'Vehicle details are available on request.')))) !!}</div>
                        <div class="detail-facts">
                            <span>{{ $item->car_passengers ?: 'Capacity varies' }} passengers</span>
                            <span>{{ $item->car_transmission ?: 'Transmission not specified' }}</span>
                            <span>{{ $item->car_baggage ?: 'Luggage not specified' }} luggage</span>
                            @if($item->car_city)<span>{{ $item->car_city }}</span>@endif
                        </div>
                    @else
                        <div class="detail-description">{!! nl2br(e(strip_tags((string) ($item->desc ?? 'Contact our team for more information about this property.')))) !!}</div>
                        <div class="detail-facts">
                            @if($item->stars)<span>{{ $item->stars }} star rating</span>@endif
                            @if($item->address)<span>{{ $item->address }}</span>@endif
                        </div>
                        @if($item->amenity_names->isNotEmpty())
                            <h3>Property amenities</h3>
                            <ul class="detail-facts-list">@foreach($item->amenity_names as $amenity)<li>{{ $amenity }}</li>@endforeach</ul>
                        @endif
                        @if($item->managed_rooms->isNotEmpty())
                            <section class="hmr" aria-labelledby="hmr-title">
                                <h3 id="hmr-title">Available room categories</h3>
                                <div class="hmr-list">
                                    @foreach($item->managed_rooms as $managedRoom)
                                        @php $managedPhotos = $managedRoom->photos->map($photoUrl)->values(); @endphp
                                        <article class="hmr-card">
                                            <h4>{{ $managedRoom->room_name }}</h4>
                                            @if($managedPhotos->isNotEmpty())
                                                <div class="hmr-photos">
                                                    @foreach($managedPhotos as $managedPhotoIndex => $managedPhoto)
                                                        <a href="{{ $managedPhoto }}" data-photos='@json($managedPhotos)' data-start="{{ $managedPhotoIndex }}" data-title="{{ $managedRoom->room_name }}" aria-label="Open photo {{ $managedPhotoIndex + 1 }} of {{ $managedRoom->room_name }}">
                                                            <img src="{{ $managedPhoto }}" alt="{{ $managedRoom->room_name }}" loading="lazy">
                                                        </a>
                                                    @endforeach
                                                </div>
                                            @endif
                                            @if($managedRoom->description)<p class="hmr-about">{{ $managedRoom->description }}</p>@endif
                                            @if($managedRoom->amenities->isNotEmpty())
                                                <ul class="detail-facts-list" aria-label="Room amenities">@foreach($managedRoom->amenities as $amenity)<li>{{ $amenity }}</li>@endforeach</ul>
                                            @endif
                                            <p class="hmr-count">{{ $managedRoom->room_quantity }} physical {{ (int) $managedRoom->room_quantity === 1 ? 'room' : 'rooms' }} listed</p>
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                        @include('travel.partials.hotel-room-categories', ['categories' => $item->room_categories])
                    @endif
                </div>
            </article>

            {{-- Every hotel uses the same stay planner. Room choices become bookable when staff configure categories and rates. --}}
            @php $hasRoomPlanner = $module === 'hotels'; @endphp
            <aside class="detail-sidebar{{ $hasRoomPlanner ? ' detail-sidebar-plan' : '' }}">
                @if($module === 'tours')
                    <h2>Get your tour quote</h2>
                    <p>Choose your date and party. The final price is calculated on the server using the current catalogue rate and markup.</p>
                        <form class="detail-quote-form" data-quote-url="{{ route('customer.quotes.tours') }}">
                            @csrf
                            <input type="hidden" name="tour_id" value="{{ $item->id }}">
                            <label>Tour date<input type="date" name="date" min="{{ now()->toDateString() }}" required></label>
                            <label>Adults<input type="number" name="adults" min="1" max="30" value="2" required></label>
                            <label>Children<input type="number" name="childs" min="0" max="30" value="0"></label>
                            <label>Currency<select name="currency" required>@foreach(DB::table('currencies')->where('status','1')->orderByDesc('default')->orderBy('name')->get(['name']) as $currencyOption)<option value="{{ $currencyOption->name }}" @selected($currencyOption->name === $currency)>{{ $currencyOption->name }}</option>@endforeach</select></label>
                            <button type="submit" class="results-primary">Calculate verified quote</button>
                        </form>
                        <div class="detail-quote-result" aria-live="polite"></div>
                        <form class="detail-booking-form" method="POST" action="{{ route('customer.bookings.store', $module) }}" hidden>
                            @csrf
                            <input type="hidden" name="quote" value="">
                            <h3>Contact details</h3>
                            <div class="detail-form-grid">
                                <label>First name<input name="contact[first_name]" value="{{ (auth()->user()?->first_name ?? '') }}" maxlength="50" required></label>
                                <label>Last name<input name="contact[last_name]" value="{{ (auth()->user()?->last_name ?? '') }}" maxlength="50" required></label>
                                <label>Email<input type="email" name="contact[email]" value="{{ (auth()->user()?->email ?? '') }}" maxlength="225" required></label>
                                <label>Country<input name="contact[country]" maxlength="100" required></label>
                                <label>Phone country code<select name="contact[phone_country_code]" required><option value="">Select code</option>@foreach(DB::table('countries')->orderBy('nicename')->get(['id','nicename','phonecode']) as $countryOption)<option value="{{ $countryOption->id }}">{{ $countryOption->nicename }} (+{{ $countryOption->phonecode }})</option>@endforeach</select></label>
                                <label>Phone number<input name="contact[phone]" maxlength="25" required></label>
                                <label class="detail-address">Address<input name="contact[address]" maxlength="500" required></label>
                            </div>
                            <h3>Traveller information</h3>
                            <p class="detail-form-help">Enter the full names of everyone included in this quote.</p>
                            <div class="detail-form-grid detail-guest-fields" data-guest-fields></div>
                            <label class="detail-notes-label">Additional notes (optional)<textarea name="booking_details[notes]" maxlength="1000" rows="3"></textarea></label>
                            <button type="submit" class="results-primary">Review booking</button>
                        </form>
                @elseif($module === 'cars')
                    <h2>Get your car quote</h2>
                    <p>Choose pickup and return dates and passenger count. The catalogue has a fixed rate rather than a per-day rate, so the quote preserves the selected rental period without multiplying the listed price by days.</p>
                        <form class="detail-quote-form" data-quote-url="{{ route('customer.quotes.cars') }}">
                            @csrf
                            <input type="hidden" name="car_id" value="{{ $item->id }}">
                            <input type="hidden" name="from_airport" value="{{ $item->airport_code }}">
                            <label>Pickup date<input type="date" name="date" min="{{ now()->toDateString() }}" required></label>
                            <label>Return date<input type="date" name="return_date" min="{{ now()->addDay()->toDateString() }}" required></label>
                            <label>Adults<input type="number" name="adults" min="1" max="30" value="2" required></label>
                            <label>Children<input type="number" name="childs" min="0" max="30" value="0"></label>
                            <label>Currency<select name="currency" required>@foreach(DB::table('currencies')->where('status','1')->orderByDesc('default')->orderBy('name')->get(['name']) as $currencyOption)<option value="{{ $currencyOption->name }}" @selected($currencyOption->name === $currency)>{{ $currencyOption->name }}</option>@endforeach</select></label>
                            <button type="submit" class="results-primary">Calculate verified quote</button>
                        </form>
                        <div class="detail-quote-result" aria-live="polite"></div>
                        <form class="detail-booking-form" method="POST" action="{{ route('customer.bookings.store', $module) }}" hidden>
                            @csrf
                            <input type="hidden" name="quote" value="">
                            <h3>Contact details</h3>
                            <div class="detail-form-grid">
                                <label>First name<input name="contact[first_name]" value="{{ (auth()->user()?->first_name ?? '') }}" maxlength="50" required></label>
                                <label>Last name<input name="contact[last_name]" value="{{ (auth()->user()?->last_name ?? '') }}" maxlength="50" required></label>
                                <label>Email<input type="email" name="contact[email]" value="{{ (auth()->user()?->email ?? '') }}" maxlength="225" required></label>
                                <label>Country<input name="contact[country]" maxlength="100" required></label>
                                <label>Phone country code<select name="contact[phone_country_code]" required><option value="">Select code</option>@foreach(DB::table('countries')->orderBy('nicename')->get(['id','nicename','phonecode']) as $countryOption)<option value="{{ $countryOption->id }}">{{ $countryOption->nicename }} (+{{ $countryOption->phonecode }})</option>@endforeach</select></label>
                                <label>Phone number<input name="contact[phone]" maxlength="25" required></label>
                                <label class="detail-address">Address<input name="contact[address]" maxlength="500" required></label>
                            </div>
                            <h3>Driver / lead traveller</h3>
                            <div class="detail-form-grid detail-guest-fields" data-guest-fields></div>
                            <h3>Pickup and return preferences</h3>
                            <p class="detail-form-help">These are requested preferences only. The rental provider must confirm them separately.</p>
                            <div class="detail-form-grid">
                                <label>Pickup location<input name="booking_details[pickup_location]" value="{{ $item->airport_code }}" maxlength="255" required></label>
                                <label>Pickup time<input type="time" name="booking_details[pickup_time]" required></label>
                                <label>Return location<input name="booking_details[return_location]" value="{{ $item->airport_code }}" maxlength="255" required></label>
                                <label>Return time<input type="time" name="booking_details[return_time]" required></label>
                            </div>
                            <label class="detail-notes-label">Additional notes (optional)<textarea name="booking_details[notes]" maxlength="1000" rows="3"></textarea></label>
                            <button type="submit" class="results-primary">Review booking</button>
                        </form>
                @elseif($hasRoomPlanner)
                    @include('travel.partials.hotel-stay-planner')
                @else
                    <h2>Check room rates</h2>
                    <p>Choose your dates, room category and guest count. The final rack-rate quote and room reservation are checked on the server.</p>
                        @if($item->managed_rooms->isNotEmpty())
                            <form class="detail-quote-form" data-quote-url="{{ route('customer.quotes.managed-hotels') }}">
                                @csrf
                                <input type="hidden" name="hotel_id" value="{{ $item->id }}">
                                <label>Room category<select name="room_id" required>@foreach($item->managed_rooms as $room)<option value="{{ $room->id }}">{{ $room->room_name }} ({{ $room->room_quantity }} listed)</option>@endforeach</select></label>
                                <label>Check-in<input type="date" name="checkin" min="{{ now()->toDateString() }}" required></label>
                                <label>Check-out<input type="date" name="checkout" min="{{ now()->addDay()->toDateString() }}" required></label>
                                <label>Rooms<input type="number" name="rooms" min="1" max="20" value="1" required></label>
                                <label>Adults<input type="number" name="adults" min="1" max="30" value="2" required></label>
                                <label>Currency<select name="currency" required>@foreach(DB::table('currencies')->where('status','1')->orderByDesc('default')->orderBy('name')->get(['name']) as $currencyOption)<option value="{{ $currencyOption->name }}" @selected($currencyOption->name === $currency)>{{ $currencyOption->name }}</option>@endforeach</select></label>
                                <button type="submit" class="results-primary">Check rate and availability</button>
                            </form>
                            <div class="detail-quote-result" aria-live="polite"></div>
                            <form class="detail-booking-form" method="POST" action="{{ route('customer.bookings.store', 'hotels') }}" hidden>
                                @csrf
                                <input type="hidden" name="quote" value="">
                                <h3>Contact details</h3>
                                <div class="detail-form-grid">
                                    <label>First name<input name="contact[first_name]" value="{{ (auth()->user()?->first_name ?? '') }}" maxlength="50" required></label>
                                    <label>Last name<input name="contact[last_name]" value="{{ (auth()->user()?->last_name ?? '') }}" maxlength="50" required></label>
                                    <label>Email<input type="email" name="contact[email]" value="{{ (auth()->user()?->email ?? '') }}" maxlength="225" required></label>
                                    <label>Country<input name="contact[country]" maxlength="100" required></label>
                                    <label>Phone country code<select name="contact[phone_country_code]" required><option value="">Select code</option>@foreach(DB::table('countries')->orderBy('nicename')->get(['id','nicename','phonecode']) as $countryOption)<option value="{{ $countryOption->id }}">{{ $countryOption->nicename }} (+{{ $countryOption->phonecode }})</option>@endforeach</select></label>
                                    <label>Phone number<input name="contact[phone]" maxlength="25" required></label>
                                    <label class="detail-address">Address<input name="contact[address]" maxlength="500" required></label>
                                </div>
                                <h3>Guest information</h3>
                                <div class="detail-form-grid detail-guest-fields" data-guest-fields></div>
                                <button type="submit" class="results-primary">Review reservation</button>
                            </form>
                        @else
                            <div class="results-notice"><strong>Online room rates unavailable</strong><p>This property has no managed room categories configured for online reservations. Please contact our team before making travel arrangements.</p></div>
                        @endif
                @endif
            </aside>
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.detail-booking-form').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (form.dataset.reviewConfirmed === 'yes') return;
        event.preventDefault();
        const summary = JSON.parse(form.dataset.quoteSummary || '{}');
        const existing = form.querySelector('[data-booking-review]');
        if (existing) existing.remove();
        const review = document.createElement('section');
        review.dataset.bookingReview = 'yes';
        review.className = 'detail-booking-review';
        const heading = document.createElement('h3');
        heading.textContent = 'Review your booking';
        const list = document.createElement('dl');
        const rows = [
            ['Service', summary.item_name || '{{ addslashes($item->name) }}'],
            ['Travellers', String(Number(summary.adults || 0) + Number(summary.children || 0) + Number(summary.infants || 0))],
            ['Dates', summary.pickup_date ? summary.pickup_date + ' – ' + summary.return_date : (summary.date || summary.checkin || 'As quoted')],
            ['Total', (summary.currency || '') + ' ' + Number(summary.price_markup || 0).toFixed(2)],
        ];
        rows.forEach(([term, value]) => {
            const dt = document.createElement('dt'); dt.textContent = term;
            const dd = document.createElement('dd'); dd.textContent = value;
            list.append(dt, dd);
        });
        const note = document.createElement('p');
        note.textContent = 'This submits a booking request. Payment and final supplier confirmation are separate steps.';
        const confirm = document.createElement('button');
        confirm.type = 'button';
        confirm.className = 'results-primary';
        confirm.textContent = 'Confirm and submit booking';
        confirm.addEventListener('click', () => {
            form.dataset.reviewConfirmed = 'yes';
            form.requestSubmit();
        });
        const edit = document.createElement('button');
        edit.type = 'button';
        edit.className = 'detail-review-edit';
        edit.textContent = 'Edit details';
        edit.addEventListener('click', () => review.remove());
        review.append(heading, list, note, confirm, edit);
        form.append(review);
        review.scrollIntoView({behavior: 'smooth', block: 'center'});
    });
});
document.querySelectorAll('.detail-quote-form').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const output = form.parentElement.querySelector('.detail-quote-result');
        const button = form.querySelector('button[type="submit"]');
        output.textContent = 'Calculating your quote…';
        button.disabled = true;
        try {
            const response = await fetch(form.dataset.quoteUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value
                },
                body: new FormData(form)
            });
            const data = await response.json();
            if (!response.ok) {
                const messages = data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'Unable to calculate this quote.');
                throw new Error(messages);
            }
            const summary = data.summary || {};
            output.textContent = 'Verified quote: ' + (summary.currency || '') + ' ' + Number(summary.price_markup || 0).toFixed(2) + (summary.pickup_date ? ' · ' + summary.pickup_date + ' to ' + summary.return_date + ' (' + summary.rental_days + ' days; catalogue rate basis)' : '') + '. This quote is time-limited; continue to booking while it is valid.';
            output.dataset.quoteToken = data.quote || '';
            const bookingForm = form.parentElement.querySelector('.detail-booking-form');
            bookingForm.querySelector('[name="quote"]').value = data.quote || '';
            bookingForm.dataset.quoteSummary = JSON.stringify(summary);
            const guestFields = bookingForm.querySelector('[data-guest-fields]');
            if (guestFields) {
                const adults = Number(summary.adults || 1);
                const children = Number(summary.children || 0);
                const infants = Number(summary.infants || 0);
                const count = Math.min(80, Math.max(1, adults + children + infants));
                guestFields.replaceChildren();
                for (let index = 0; index < count; index++) {
                    const label = document.createElement('label');
                    const name = document.createElement('input');
                    const surname = document.createElement('input');
                    const category = index < adults ? 'Adult' : (index < adults + children ? 'Child' : 'Infant');
                    label.textContent = category + ' ' + (index + 1) + ' first name';
                    name.name = 'guests[' + index + '][first_name]';
                    name.required = true;
                    name.maxLength = 100;
                    const lastLabel = document.createElement('label');
                    lastLabel.textContent = category + ' ' + (index + 1) + ' last name';
                    surname.name = 'guests[' + index + '][last_name]';
                    surname.required = true;
                    surname.maxLength = 100;
                    label.append(name);
                    lastLabel.append(surname);
                    guestFields.append(label, lastLabel);
                }
            }
            bookingForm.hidden = false;
            output.dataset.quoteSummary = JSON.stringify(summary);
        } catch (error) {
            output.textContent = error.message || 'Unable to calculate this quote. Please try again.';
        } finally {
            button.disabled = false;
        }
    });
});
</script>
@endpush
