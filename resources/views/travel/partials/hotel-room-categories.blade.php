{{-- Hotel room categories: a card per room type (photo on the left, one box per guest count on the right),
     a fixed bottom bar for the selected room and one booking request form. Styles are in resources/css/hotel-rooms.css. --}}
@php
    $currency = $categories->first()->currency ?? 'USD';
    $opens = $categories->pluck('opens')->filter()->first();
    $money = fn (?float $amount): string => $amount === null ? '' : number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    $noteLines = function (?string $text): array {
        return collect(preg_split('/\\R/', trim(strip_tags((string) $text))))
            ->map(fn ($line) => trim((string) $line))->filter()
            ->map(function (string $line): array {
                $label = null;
                if (preg_match('/^([^:]{2,40}):\\s+(.+)$/u', $line, $match)) [$label, $line] = [$match[1], $match[2]];
                return ['label' => $label, 'text' => $line];
            })->values()->all();
    };
    // Splits a board label such as "Half board (drinks excluded)" into [name, note].
    $splitBoard = fn (string $board): array => preg_match('/^(.*?)\\s*\\((.+)\\)$/u', $board, $boardMatch)
        ? [$boardMatch[1], $boardMatch[2]]
        : [$board, null];
    $policy = $noteLines($item->policy ?? '');
    $cancellation = $noteLines($item->cancellation ?? '');
    // Phone codes for the booking form. If the table cannot be read the page still opens (the form then asks again).
    $countryOptions = rescue(fn () => DB::table('countries')->orderBy('nicename')->get(['id', 'nicename', 'phonecode']), collect());
    $formErrors = isset($errors) ? $errors->all() : [];
    // After a failed send the form opens again with what the guest typed.
    $oldBooking = old('category_id') ? [
        'category' => (string) old('category_id'), 'occupancy' => (string) old('occupancy'), 'board' => (string) old('board'),
        'quantity' => (int) old('quantity', 1), 'guests' => (array) old('guests', []),
    ] : null;
@endphp
<section class="hrc" id="rooms" aria-labelledby="hrc-title" data-hrc data-currency="{{ $currency }}">
    <h2 id="hrc-title">Rooms and rates</h2>
    <p class="hrc-lead">Rates in {{ $currency }}, per room per night. Choose a room, a meal plan and how many rooms, then continue to send your booking request.</p>
    @if ($categories->isEmpty())
        <div class="results-notice hrc-not-configured">
            <strong>Room details are being prepared</strong>
            <p class="mb-0">This hotel is listed on Umepata. Its room categories, photos and rates will appear here once the property details have been configured. Contact our team if you would like help with your booking.</p>
        </div>
    @endif
    @if ($opens)<p class="hrc-closed">The hotel is closed until {{ $opens }}. These are the rates from that day.</p>@endif

    {{-- On phones the stay planner is moved here (the sidebar would sit below every room). --}}
    <div class="hrc-plan-slot" data-hrp-slot></div>

    {{-- Shown after "Apply changes" in the stay planner. --}}
    <div class="hrc-filter" data-hrc-filter hidden role="status" aria-live="polite">
        <div class="hrc-filter-text">
            <p class="hrc-filter-main" data-hrc-filter-main></p>
            <p class="hrc-filter-sub" data-hrc-filter-sub></p>
            <p class="hrc-filter-note" data-hrc-filter-note hidden>Prices below are today&rsquo;s rates. The total for these dates is worked out when you send your booking request.</p>
        </div>
        <button type="button" class="hrc-filter-clear" data-hrc-clear>Show all rooms</button>
    </div>

    <div class="hrc-list">
        @foreach ($categories as $category)
            @php
                $rows = collect($category->rows ?? [])->values()->all();
                $photos = array_values($category->photos ?? []);
                $mainRoomImage = $category->main_photo ?? ($photos[0] ?? null);
                $maxAdults = 0;
                $maxChildren = 0;
                foreach ($rows as $row) {
                    $found = \App\Support\RoomOccupancy::parse((string) data_get($row, 'label', ''));
                    $maxAdults = max($maxAdults, $found['adults']);
                    $maxChildren = max($maxChildren, $found['children']);
                }
                $maxRooms = max(1, min((int) ($category->units ?: 20), 20));
            @endphp
            <article class="hrc-room" id="room-category-{{ $category->id }}">
                <div class="hrc-room-grid">
                    <div class="hrc-room-side">
                        @if ($mainRoomImage)
                            <button type="button" class="hrc-pic" data-photos='@json($photos)' data-title="{{ $category->name }}" aria-label="View {{ count($photos) }} {{ count($photos) === 1 ? 'photo' : 'photos' }} of {{ $category->name }}">
                                <img src="{{ $mainRoomImage }}" alt="{{ $category->name }}" loading="lazy">
                                <span class="hrc-pill hrc-pill-tl">{{ count($rows) }} {{ count($rows) === 1 ? 'option' : 'options' }}</span>
                                @if (count($photos) > 1)
                                    <span class="hrc-pill hrc-pill-br"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-8 8"/></svg>See more · {{ count($photos) }}</span>
                                @endif
                            </button>
                        @else
                            <div class="hrc-pic hrc-pic-empty" aria-hidden="true"><span class="hrc-pill hrc-pill-tl">{{ count($rows) }} {{ count($rows) === 1 ? 'option' : 'options' }}</span></div>
                        @endif
                    </div>
                    <div class="hrc-room-main">
                        <div class="hrc-room-head">
                            <h3 class="hrc-room-name">{{ $category->name }}</h3>
                            @if ($maxAdults > 0)
                                <div class="hrc-chips">
                                    <span class="hrc-chip"><svg class="hrc-person" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="6.5" r="3.5"/><path d="M5 21v-5.5A5.5 5.5 0 0 1 10.5 10h3a5.5 5.5 0 0 1 5.5 5.5V21z"/></svg>Up to {{ $maxAdults }} {{ $maxAdults === 1 ? 'adult' : 'adults' }}</span>
                                    @if ($maxChildren > 0)<span class="hrc-chip"><svg class="hrc-person" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="6.5" r="3.5"/><path d="M5 21v-5.5A5.5 5.5 0 0 1 10.5 10h3a5.5 5.5 0 0 1 5.5 5.5V21z"/></svg>Up to {{ $maxChildren }} {{ $maxChildren === 1 ? 'child' : 'children' }}</span>@endif
                                </div>
                            @endif
                        </div>
                        @if ($category->summary)<p class="hrc-summary">{{ $category->summary }}</p>@endif
                        @if (!empty($category->amenities) && $category->amenities->isNotEmpty())
                            <ul class="detail-facts-list d-flex flex-wrap gap-3 mt-2 mb-3" aria-label="Room amenities">
                                @foreach ($category->amenities as $amenity)<li>{{ $amenity }}</li>@endforeach
                            </ul>
                        @endif
                        @if ($category->guest_note)<p class="hrc-note">{{ $category->guest_note }}</p>@endif

                        <div class="hrc-rates">
                            @foreach ($rows as $rowIndex => $occupancyRow)
                                @php
                                    $occupancyLabel = (string) data_get($occupancyRow, 'label', '');
                                    $guests = \App\Support\RoomOccupancy::parse($occupancyLabel);
                                    $options = [];
                                    foreach ((array) data_get($occupancyRow, 'amounts', []) as $index => $amount) {
                                        if ($amount !== null) $options[] = ['board' => (string) ($category->boards[$index] ?? ''), 'amount' => (float) $amount];
                                    }
                                    $first = $options[0] ?? null;
                                @endphp
                                @if ($first === null) @continue @endif
                                @php $firstPlan = $splitBoard($first['board']); @endphp
                                <div class="hrc-rate" data-rate data-category="{{ $category->id }}" data-room="{{ $category->name }}" data-occupancy="{{ $occupancyLabel }}" data-adults="{{ $guests['adults'] }}" data-children="{{ $guests['children'] }}" data-guests="{{ $guests['adults'] + $guests['children'] }}" data-basis="{{ $category->pricing_basis ?? 'per_room' }}" data-board="{{ $first['board'] }}" data-amount="{{ $first['amount'] }}" data-price="{{ $money($first['amount']) }} {{ $currency }}">
                                    <div class="hrc-rate-main">
                                        <div class="hrc-rate-title">
                                            @include('travel.partials.occupancy-icons', ['adults' => $guests['adults'], 'children' => $guests['children']])
                                            <span class="hrc-occupancy-label">{{ $occupancyLabel }}</span>
                                            {{-- The ages are shown on their own line only when the label does not already say them. --}}
                                            @if ($guests['children'] > 0 && stripos($occupancyLabel, 'yr') === false)<small class="hrc-child-ages">{{ $guests['ages'] }}</small>@endif
                                        </div>
                                        @if (count($options) > 1)
                                            <div class="hrc-plans" role="radiogroup" aria-label="Meal plan for {{ $occupancyLabel }}">
                                                @foreach ($options as $optionIndex => $option)
                                                    @php $plan = $splitBoard($option['board']); @endphp
                                                    <label class="hrc-plan">
                                                        <input type="radio" name="plan-{{ $category->id }}-{{ $rowIndex }}" value="{{ $option['board'] }}" data-amount="{{ $option['amount'] }}" data-price="{{ $money($option['amount']) }} {{ $currency }}" @checked($optionIndex === 0)>
                                                        <span class="hrc-plan-name">{{ $plan[0] }}</span>
                                                        @if ($plan[1])<span class="hrc-plan-note">{{ $plan[1] }}</span>@endif
                                                        <span class="hrc-plan-price">{{ $money($option['amount']) }} {{ $currency }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        @else
                                            <p class="hrc-meal"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v7a2 2 0 0 0 2 2v9M11 3v7a2 2 0 0 1-2 2M5 3v7M17 21V3c-2 1.5-3 4-3 7v3h3"/></svg>{{ $firstPlan[0] }}@if ($firstPlan[1]) <span>({{ $firstPlan[1] }})</span>@endif</p>
                                        @endif
                                    </div>
                                    <div class="hrc-rate-buy">
                                        <div class="hrc-price"><strong>{{ $money($first['amount']) }} {{ $currency }}</strong><span>{{ ($category->pricing_basis ?? 'per_room') === 'per_person' ? 'per person per night' : 'per room per night' }}</span></div>
                                        <div class="hrc-controls">
                                            <select class="hrc-qty" data-qty aria-label="Number of rooms: {{ $category->name }}, {{ $occupancyLabel }}">
                                                @for ($qty = 0; $qty <= $maxRooms; $qty++)<option value="{{ $qty }}">{{ $qty }}</option>@endfor
                                            </select>
                                            <button type="button" class="hrc-pick" data-pick aria-pressed="false"><span data-pick-label>Select</span><svg viewBox="0 0 24 24" aria-hidden="true" data-pick-arrow><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </article>
        @endforeach
    </div>
    <div class="hrc-empty" data-hrc-empty hidden>
        <strong>No room has a rate for that many guests.</strong>
        <p>Try a different guest count, or call or email us and we will help you plan the rooms.</p>
        <button type="button" class="hrc-filter-clear" data-hrc-clear>Show all rooms</button>
    </div>
    @if (!empty($policy))
        <h3 class="hrc-subtitle">Good to know</h3><ul class="hrc-notes">@foreach($policy as $line)<li>@if($line['label'])<strong>{{ $line['label'] }}</strong> @endif{{ $line['text'] }}</li>@endforeach</ul>
    @endif
    @if (!empty($cancellation))
        <h3 class="hrc-subtitle">Cancellation</h3><ul class="hrc-notes">@foreach($cancellation as $line)<li>@if($line['label'])<strong>{{ $line['label'] }}</strong> @endif{{ $line['text'] }}</li>@endforeach</ul>
    @endif

    {{-- Fixed bar: appears when a room is selected. --}}
    <div class="hrc-bar" data-hrc-bar hidden role="region" aria-label="Your selected room">
        <div class="hrc-bar-in">
            <div class="hrc-bar-sel">
                <p class="hrc-bar-label">Selected room</p>
                <div class="hrc-bar-line"><p class="hrc-bar-title" data-bar-title aria-live="polite"></p><button type="button" class="hrc-bar-clear" data-bar-clear>Clear</button></div>
                <p class="hrc-bar-sub" data-bar-sub></p>
            </div>
            <div class="hrc-bar-end">
                <div class="hrc-bar-total">
                    <p class="hrc-bar-label">Price per night</p>
                    <p class="hrc-bar-amount" data-bar-amount></p>
                    <p class="hrc-bar-sub" data-bar-for></p>
                </div>
                <button type="button" class="hrc-bar-go" data-bar-go>Continue booking<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
            </div>
        </div>
    </div>

    {{-- One booking request form for the whole page. The selected room fills the hidden fields. --}}
    <dialog class="hrc-checkout" data-hrc-checkout data-old='@json($oldBooking)' aria-labelledby="hrc-checkout-title">
        <form class="hrc-request-form" method="POST" action="{{ route('customer.bookings.room-categories.store') }}">
            @csrf
            <input type="hidden" name="hotel_id" value="{{ $item->id }}">
            <input type="hidden" name="category_id" value="{{ old('category_id') }}" data-f-category>
            <input type="hidden" name="board" value="{{ old('board') }}" data-f-board>
            <input type="hidden" name="occupancy" value="{{ old('occupancy') }}" data-f-occupancy>
            <input type="hidden" name="quantity" value="{{ old('quantity', 1) }}" data-f-quantity>
            <div class="hrc-co-head">
                <h3 id="hrc-checkout-title">Send your booking request</h3>
                <button type="button" class="hrc-co-close" data-co-close aria-label="Close">&times;</button>
            </div>
            <div class="hrc-co-body">
                @if (!empty($formErrors))
                    <div class="hrc-co-errors" role="alert"><ul>@foreach ($formErrors as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                @endif
                <div class="hrc-co-summary">
                    <strong data-sum-room></strong>
                    <span data-sum-detail></span>
                    <span data-sum-price></span>
                </div>
                <h4>Stay dates</h4>
                <div class="hrc-two">
                    <label>Check-in<input type="date" name="checkin" min="{{ now('Africa/Dar_es_Salaam')->toDateString() }}" value="{{ old('checkin') }}" required></label>
                    <label>Check-out<input type="date" name="checkout" min="{{ now('Africa/Dar_es_Salaam')->addDay()->toDateString() }}" value="{{ old('checkout') }}" required></label>
                </div>
                <h4>Contact details</h4>
                <div class="hrc-two">
                    <label>First name<input name="contact[first_name]" maxlength="50" value="{{ old('contact.first_name') }}" required></label>
                    <label>Last name<input name="contact[last_name]" maxlength="50" value="{{ old('contact.last_name') }}" required></label>
                </div>
                <label>Email<input type="email" name="contact[email]" maxlength="225" value="{{ old('contact.email') }}" required></label>
                <label>Country<input name="contact[country]" maxlength="100" value="{{ old('contact.country') }}" required></label>
                <div class="hrc-two">
                    <label>Phone country code<select name="contact[phone_country_code]" required><option value="">Select code</option>@foreach($countryOptions as $countryOption)<option value="{{ $countryOption->id }}" @selected((string) old('contact.phone_country_code') === (string) $countryOption->id)>{{ $countryOption->nicename }} (+{{ $countryOption->phonecode }})</option>@endforeach</select></label>
                    <label>Phone number<input name="contact[phone]" maxlength="25" value="{{ old('contact.phone') }}" required></label>
                </div>
                <label>Address<input name="contact[address]" maxlength="500" value="{{ old('contact.address') }}" required></label>
                <h4>Traveller names</h4>
                <div class="hrc-guest-fields" data-guest-fields></div>
                <label>Additional notes (optional)<textarea name="notes" maxlength="1000" rows="2">{{ old('notes') }}</textarea></label>
                <p class="hrc-disclaimer">This is a booking request, not an instant confirmation. We will check availability with the hotel before arranging payment. No payment is taken now. The total for your dates is worked out when you send the request.</p>
                <button type="submit" class="hrc-submit">Send booking request</button>
            </div>
        </form>
    </dialog>

    {{-- Photo viewer. --}}
    <dialog class="hrc-lightbox" data-hrc-lightbox aria-label="Room photos">
        <button type="button" class="hrc-lb-btn hrc-lb-close" data-lb-close aria-label="Close photos">&times;</button>
        <button type="button" class="hrc-lb-btn hrc-lb-prev" data-lb-prev aria-label="Previous photo">&lsaquo;</button>
        <img alt="" data-lb-img>
        <button type="button" class="hrc-lb-btn hrc-lb-next" data-lb-next aria-label="Next photo">&rsaquo;</button>
        <p class="hrc-lb-cap" data-lb-cap></p>
    </dialog>
</section>

@once
@push('scripts')
<script>
(function () {
    const root = document.querySelector('[data-hrc]');
    if (!root) return;
    const bar = root.querySelector('[data-hrc-bar]');
    const checkout = root.querySelector('[data-hrc-checkout]');
    const lightbox = root.querySelector('[data-hrc-lightbox]');
    const form = checkout.querySelector('form');
    const currency = root.dataset.currency || '';
    const rates = Array.from(root.querySelectorAll('[data-rate]'));
    const body = document.body;
    // The bar and the two dialogs sit directly in the page, so nothing around the room cards can clip or move them.
    body.append(bar, checkout, lightbox);

    const money = (amount) => amount.toLocaleString('en-US', {
        minimumFractionDigits: Number.isInteger(amount) ? 0 : 2, maximumFractionDigits: 2,
    }) + ' ' + currency;
    const qtyOf = (rate) => Number(rate.querySelector('[data-qty]').value) || 0;
    const planOf = (rate) => {
        const radio = rate.querySelector('input[type="radio"]:checked');
        return radio
            ? {board: radio.value, amount: Number(radio.dataset.amount), price: radio.dataset.price}
            : {board: rate.dataset.board, amount: Number(rate.dataset.amount), price: rate.dataset.price};
    };
    const boardName = (board) => board.replace(/\s*\(.*\)\s*$/, '');
    let current = null;

    const sync = () => {
        rates.forEach((rate) => {
            const on = rate === current && qtyOf(rate) > 0;
            const button = rate.querySelector('[data-pick]');
            rate.classList.toggle('is-on', on);
            button.classList.toggle('is-picked', on);
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
            button.querySelector('[data-pick-label]').textContent = on ? 'Selected' : 'Select';
            button.querySelector('[data-pick-arrow]').style.display = on ? 'none' : '';
            rate.querySelector('.hrc-price strong').textContent = planOf(rate).price;
        });
        const has = !!current && qtyOf(current) > 0;
        bar.hidden = !has;
        body.classList.toggle('hrc-has-bar', has);
        if (!has) return;
        const qty = qtyOf(current);
        const plan = planOf(current);
        bar.querySelector('[data-bar-title]').textContent = qty + (qty === 1 ? ' room selected' : ' rooms selected');
        bar.querySelector('[data-bar-sub]').textContent = qty + '\u00d7 ' + current.dataset.room + ' \u00b7 ' + current.dataset.occupancy + ' \u00b7 ' + boardName(plan.board);
        const guests = Number(current.dataset.guests || 1);
        const multiplier = current.dataset.basis === 'per_person' ? guests : 1;
        bar.querySelector('[data-bar-amount]').textContent = money(plan.amount * multiplier * qty);
        bar.querySelector('[data-bar-for]').textContent = (qty === 1 ? 'for 1 room' : 'for ' + qty + ' rooms')
            + (multiplier > 1 ? ' · ' + guests + ' guests per room included' : '');
    };

    const choose = (rate, qty) => {
        if (current && current !== rate) current.querySelector('[data-qty]').value = '0';
        rate.querySelector('[data-qty]').value = String(qty);
        current = qty > 0 ? rate : null;
        sync();
    };

    rates.forEach((rate) => {
        const select = rate.querySelector('[data-qty]');
        rate.querySelector('[data-pick]').addEventListener('click', () => choose(rate, qtyOf(rate) > 0 ? 0 : 1));
        select.addEventListener('change', () => choose(rate, Number(select.value) || 0));
        rate.querySelectorAll('input[type="radio"]').forEach((radio) => radio.addEventListener('change', sync));
    });
    bar.querySelector('[data-bar-clear]').addEventListener('click', () => { if (current) choose(current, 0); });

    // ----- booking request form -----
    const guestFields = form.querySelector('[data-guest-fields]');
    let oldGuests = [];
    const renderGuestFields = () => {
        if (!current) return;
        const children = Number(current.dataset.children || 0);
        // If a label could not be read, still ask for at least one traveller name.
        const adults = Number(current.dataset.adults || 0) || (children > 0 ? 0 : 1);
        const perRoom = adults + children;
        const count = perRoom * qtyOf(current);
        const typed = Array.from(guestFields.querySelectorAll('input')).map((input) => input.value);
        guestFields.replaceChildren();
        for (let i = 0; i < count; i++) {
            const kind = (i % perRoom) < adults ? 'Adult' : 'Child';
            ['first_name', 'last_name'].forEach((part, partIndex) => {
                const label = document.createElement('label');
                label.textContent = kind + ' ' + (i + 1) + (part === 'first_name' ? ' first name' : ' last name');
                const input = document.createElement('input');
                input.name = 'guests[' + i + '][' + part + ']';
                input.required = true;
                input.maxLength = 100;
                input.value = typed[i * 2 + partIndex] || (oldGuests[i] && oldGuests[i][part]) || '';
                label.append(input);
                guestFields.append(label);
            });
        }
    };

    const openCheckout = () => {
        if (!current || qtyOf(current) < 1) return;
        const plan = planOf(current);
        const qty = qtyOf(current);
        form.querySelector('[data-f-category]').value = current.dataset.category;
        form.querySelector('[data-f-board]').value = plan.board;
        form.querySelector('[data-f-occupancy]').value = current.dataset.occupancy;
        form.querySelector('[data-f-quantity]').value = String(qty);
        form.querySelector('[data-sum-room]').textContent = qty + '\u00d7 ' + current.dataset.room;
        form.querySelector('[data-sum-detail]').textContent = current.dataset.occupancy + ' \u00b7 ' + plan.board;
        const guestsPerRoom = Number(current.dataset.guests || 1);
        const rateMultiplier = current.dataset.basis === 'per_person' ? guestsPerRoom : 1;
        form.querySelector('[data-sum-price]').textContent = money(plan.amount * rateMultiplier * qty) + ' per night, at today\u2019s rate'
            + (rateMultiplier > 1 ? ' (' + money(plan.amount) + ' × ' + guestsPerRoom + ' guests × ' + qty + ' rooms)' : '');
        renderGuestFields();
        if (!checkout.open) { body.classList.add('hrc-lock'); checkout.showModal(); }
    };
    bar.querySelector('[data-bar-go]').addEventListener('click', openCheckout);
    checkout.querySelector('[data-co-close]').addEventListener('click', () => checkout.close());
    checkout.addEventListener('click', (event) => { if (event.target === checkout) checkout.close(); });
    checkout.addEventListener('close', () => body.classList.remove('hrc-lock'));

    const checkin = form.querySelector('[name="checkin"]');
    const checkoutDate = form.querySelector('[name="checkout"]');
    // The day after an ISO date (yyyy-mm-dd), worked out in UTC so the time zone of the visitor cannot shift it.
    const dayAfter = (isoDate) => {
        const next = new Date(isoDate + 'T00:00:00Z');
        next.setUTCDate(next.getUTCDate() + 1);
        return next.toISOString().slice(0, 10);
    };
    checkin.addEventListener('change', () => {
        if (!checkin.value) return;
        const iso = dayAfter(checkin.value);
        checkoutDate.min = iso;
        if (checkoutDate.value && checkoutDate.value < iso) checkoutDate.value = '';
    });
    form.addEventListener('submit', () => {
        const submit = form.querySelector('button[type="submit"]');
        if (submit) { submit.disabled = true; submit.textContent = 'Sending request\u2026'; }
    });

    // After a failed send, select the same room again and show the form with its messages.
    let old = null;
    try { old = JSON.parse(checkout.dataset.old || 'null'); } catch (error) { old = null; }
    if (old && old.category) {
        const rate = rates.find((item) => item.dataset.category === old.category && item.dataset.occupancy === old.occupancy);
        if (rate) {
            oldGuests = Array.isArray(old.guests) ? old.guests : [];
            rate.querySelectorAll('input[type="radio"]').forEach((radio) => { radio.checked = radio.value === old.board; });
            choose(rate, Math.max(1, Math.min(Number(old.quantity) || 1, rate.querySelector('[data-qty]').options.length - 1)));
            openCheckout();
        }
    }

    // ----- photo viewer -----
    let photos = [];
    let at = 0;
    const show = () => {
        lightbox.querySelector('[data-lb-img]').src = photos[at];
        lightbox.querySelector('[data-lb-cap]').textContent = lightbox.dataset.title + (photos.length > 1 ? ' \u00b7 ' + (at + 1) + ' of ' + photos.length : '');
        lightbox.querySelector('[data-lb-prev]').hidden = lightbox.querySelector('[data-lb-next]').hidden = photos.length < 2;
    };
    root.querySelectorAll('[data-photos]').forEach((trigger) => trigger.addEventListener('click', () => {
        try { photos = JSON.parse(trigger.dataset.photos); } catch (error) { return; }
        if (!photos.length) return;
        at = 0;
        lightbox.dataset.title = trigger.dataset.title || '';
        show();
        lightbox.showModal();
    }));
    lightbox.querySelector('[data-lb-close]').addEventListener('click', () => lightbox.close());
    lightbox.querySelector('[data-lb-prev]').addEventListener('click', () => { at = (at - 1 + photos.length) % photos.length; show(); });
    lightbox.querySelector('[data-lb-next]').addEventListener('click', () => { at = (at + 1) % photos.length; show(); });
    lightbox.addEventListener('click', (event) => { if (event.target === lightbox) lightbox.close(); });
    lightbox.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft') lightbox.querySelector('[data-lb-prev]').click();
        if (event.key === 'ArrowRight') lightbox.querySelector('[data-lb-next]').click();
    });

    // ----- stay planner (sidebar card): room links, dates, guests and "Apply changes" -----
    const planner = document.querySelector('[data-hrp]');
    if (planner) {
        const stack = planner.parentElement;
        const slot = root.querySelector('[data-hrp-slot]');
        const planForm = planner.querySelector('[data-hrp-form]');
        const planIn = planner.querySelector('[data-hrp-checkin]');
        const planOut = planner.querySelector('[data-hrp-checkout]');
        const planNights = planner.querySelector('[data-hrp-nights]');
        const planError = planner.querySelector('[data-hrp-error]');
        const planClear = planner.querySelector('[data-hrc-clear]');
        const today = planner.dataset.today || '';
        const tomorrow = planOut.min;
        const dialogTomorrow = checkoutDate.min;
        const cards = Array.from(root.querySelectorAll('.hrc-room'));
        const filterBox = root.querySelector('[data-hrc-filter]');
        const emptyBox = root.querySelector('[data-hrc-empty]');
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const linkFor = {};
        planner.querySelectorAll('[data-hrp-room]').forEach((link) => { linkFor[link.dataset.hrpRoom] = link; });
        let datesPushed = false;

        const goTo = (element) => element.scrollIntoView({behavior: reduceMotion ? 'auto' : 'smooth', block: 'start'});
        const plural = (count, one, many) => count + ' ' + (count === 1 ? one : many);
        const nightsBetween = (from, to) => Math.round((Date.parse(to + 'T00:00:00Z') - Date.parse(from + 'T00:00:00Z')) / 86400000);
        const niceDate = (iso) => new Date(iso + 'T00:00:00Z').toLocaleDateString('en-GB', {day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'});

        // Adults and children steppers. The limits come from the largest guest counts in the rate tables.
        const steppers = {};
        planner.querySelectorAll('[data-hrp-step]').forEach((box) => {
            const input = box.querySelector('input[type="hidden"]');
            const output = box.querySelector('[data-val]');
            const less = box.querySelector('[data-dec]');
            const more = box.querySelector('[data-inc]');
            const min = Number(box.dataset.min);
            const max = Number(box.dataset.max);
            const stepper = {
                get value() { return Number(input.value); },
                put(value) {
                    const next = Math.max(min, Math.min(max, Math.round(Number(value)) || 0));
                    input.value = String(next);
                    output.textContent = String(next);
                    less.disabled = next <= min;
                    more.disabled = next >= max;
                },
            };
            steppers[box.dataset.hrpStep] = stepper;
            less.addEventListener('click', () => stepper.put(stepper.value - 1));
            more.addEventListener('click', () => stepper.put(stepper.value + 1));
            stepper.put(input.value);
        });

        // Dates: the check-out cannot be on or before the check-in; show the number of nights.
        const showNights = () => {
            const ok = planIn.value && planOut.value && planOut.value > planIn.value;
            planNights.hidden = !ok;
            if (ok) planNights.textContent = plural(nightsBetween(planIn.value, planOut.value), 'night', 'nights');
        };
        planIn.addEventListener('change', () => {
            const next = planIn.value ? dayAfter(planIn.value) : tomorrow;
            planOut.min = next;
            if (planOut.value && planOut.value < next) planOut.value = '';
            showNights();
        });
        planOut.addEventListener('change', showNights);

        // Phones: the card sits at the top of the room list; wider screens keep it in the sidebar.
        const narrow = window.matchMedia('(max-width: 850px)');
        const place = () => { if (narrow.matches) slot.append(planner); else stack.prepend(planner); };
        place();
        if (narrow.addEventListener) narrow.addEventListener('change', place);

        // Rate boxes whose guest count matches are shown; a room card with no match is hidden.
        const fits = (box, wanted) => {
            const adults = Number(box.dataset.adults || 0);
            const children = Number(box.dataset.children || 0);
            // A label the page could not read stays visible instead of silently disappearing.
            return (adults === 0 && children === 0) || (adults === wanted.adults && children === wanted.children);
        };
        cards.forEach((card) => {
            const pill = card.querySelector('.hrc-pill-tl');
            if (pill) card.dataset.pill = pill.textContent;
        });
        const render = (wanted) => {
            let shownCards = 0;
            cards.forEach((card) => {
                let shown = 0;
                card.querySelectorAll('[data-rate]').forEach((box) => {
                    const show = !wanted || fits(box, wanted);
                    box.hidden = !show;
                    if (show) shown++;
                });
                card.hidden = !!wanted && shown === 0;
                if (!card.hidden) shownCards++;
                const pill = card.querySelector('.hrc-pill-tl');
                if (pill) pill.textContent = wanted ? plural(shown, 'option', 'options') : (card.dataset.pill || pill.textContent);
                const link = linkFor[card.id.replace('room-category-', '')];
                if (link) {
                    const sub = link.querySelector('[data-hrp-sub]');
                    const dim = !!wanted && shown === 0;
                    link.classList.toggle('is-dim', dim);
                    link.setAttribute('aria-disabled', dim ? 'true' : 'false');
                    sub.textContent = !wanted ? (sub.dataset.from || '') : (dim ? 'No match for these guests' : plural(shown, 'option fits', 'options fit'));
                }
            });
            // A selected room that has just been filtered out is cleared, so the bar never shows a hidden room.
            if (current && current.hidden) choose(current, 0);
            filterBox.hidden = !wanted;
            emptyBox.hidden = !wanted || shownCards > 0;
            planClear.hidden = !wanted;
            if (!wanted) return;
            const guests = plural(wanted.adults, 'adult', 'adults') + (wanted.children > 0 ? ' and ' + plural(wanted.children, 'child', 'children') : ', no children');
            const hasDates = !!wanted.checkin;
            filterBox.querySelector('[data-hrc-filter-main]').textContent = 'Rooms for ' + guests;
            filterBox.querySelector('[data-hrc-filter-sub]').textContent = shownCards + ' of ' + cards.length + ' room types match'
                + (hasDates ? ' \u00b7 ' + niceDate(wanted.checkin) + ' to ' + niceDate(wanted.checkout) + ' \u00b7 ' + plural(nightsBetween(wanted.checkin, wanted.checkout), 'night', 'nights') : '');
            filterBox.querySelector('[data-hrc-filter-note]').hidden = !hasDates;
        };

        // The dates chosen here also fill the booking request form.
        const carryDates = (wanted) => {
            if (wanted.checkin) {
                checkin.value = wanted.checkin;
                checkoutDate.min = dayAfter(wanted.checkin);
                checkoutDate.value = wanted.checkout;
                datesPushed = true;
            } else if (datesPushed) {
                checkin.value = '';
                checkoutDate.value = '';
                checkoutDate.min = dialogTomorrow;
                datesPushed = false;
            }
        };

        // The choice is kept in the address, so the page can be shared or reloaded with the same rooms showing.
        const writeUrl = (wanted) => {
            try {
                const url = new URL(window.location.href);
                ['checkin', 'checkout', 'adults', 'children'].forEach((key) => url.searchParams.delete(key));
                if (wanted) {
                    url.searchParams.set('adults', String(wanted.adults));
                    url.searchParams.set('children', String(wanted.children));
                    if (wanted.checkin) {
                        url.searchParams.set('checkin', wanted.checkin);
                        url.searchParams.set('checkout', wanted.checkout);
                    }
                }
                window.history.replaceState(null, '', url.pathname + url.search + url.hash);
            } catch (error) { /* the rooms are still filtered when the address cannot be updated */ }
        };

        const readForm = () => {
            const wanted = {adults: steppers.adults.value, children: steppers.children.value, checkin: planIn.value, checkout: planOut.value};
            let message = '';
            if (!wanted.checkin !== !wanted.checkout) message = 'Choose both a check-in and a check-out date, or leave both empty.';
            else if (wanted.checkin && today && wanted.checkin < today) message = 'The check-in date cannot be in the past.';
            else if (wanted.checkin && wanted.checkout <= wanted.checkin) message = 'The check-out date must be after the check-in date.';
            return {wanted, message};
        };
        const apply = (wanted, scroll) => {
            render(wanted);
            carryDates(wanted);
            writeUrl(wanted);
            if (scroll) goTo(filterBox);
        };

        planForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const {wanted, message} = readForm();
            planError.hidden = !message;
            planError.textContent = message;
            if (!message) apply(wanted, true);
        });
        document.querySelectorAll('[data-hrc-clear]').forEach((button) => button.addEventListener('click', () => {
            planError.hidden = true;
            render(null);
            writeUrl(null);
            if (button !== planClear) goTo(root);
        }));

        // Room links scroll to the room card and flash it briefly.
        Object.keys(linkFor).forEach((id) => linkFor[id].addEventListener('click', (event) => {
            event.preventDefault();
            const card = document.getElementById('room-category-' + id);
            if (!card || card.hidden) return;
            goTo(card);
            card.setAttribute('tabindex', '-1');
            card.focus({preventScroll: true});
            card.classList.remove('is-flash');
            void card.offsetWidth;
            card.classList.add('is-flash');
            window.setTimeout(() => card.classList.remove('is-flash'), 2000);
        }));

        // Opening the page with a saved choice in the address shows the same rooms again.
        const saved = new URLSearchParams(window.location.search);
        if (saved.has('adults')) {
            steppers.adults.put(saved.get('adults'));
            steppers.children.put(saved.get('children') || 0);
            const isoDate = /^\d{4}-\d{2}-\d{2}$/;
            if (isoDate.test(saved.get('checkin') || '') && isoDate.test(saved.get('checkout') || '')) {
                planIn.value = saved.get('checkin');
                planOut.min = dayAfter(planIn.value);
                planOut.value = saved.get('checkout');
                showNights();
            }
            let result = readForm();
            if (result.message) {
                planIn.value = '';
                planOut.value = '';
                planOut.min = tomorrow;
                showNights();
                result = readForm();
            }
            apply(result.wanted, false);
        }
    }
    sync();
})();
</script>
@endpush
@endonce
