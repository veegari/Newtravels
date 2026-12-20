{{-- Reusable hotel room-category rate sheet and guest booking request UI. --}}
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
    $policy = $noteLines($item->policy ?? '');
    $cancellation = $noteLines($item->cancellation ?? '');
    $countryOptions = DB::table('countries')->orderBy('nicename')->get(['id','nicename','phonecode']);
    // Defensive defaults: keep template variables defined even if a row has incomplete data.
    $adultCount = 0;
    $childCount = 0;
    $ageLabels = '';
@endphp
<section class="hrc" id="rooms" aria-labelledby="hrc-title">
    <h2 id="hrc-title">Rooms and rates</h2>
    <p class="hrc-lead">Rates in {{ $currency }}, per room per night. Select your room and meal plan to request a booking.</p>
    @if ($opens)<p class="hrc-closed">The hotel is closed until {{ $opens }}. These are the rates from that day.</p>@endif

    <div class="hrc-list">
        @foreach ($categories as $category)
            <article class="hrc-card" id="room-category-{{ $category->id }}">
                @if (!empty($category->photos))
                    <div class="hrc-photos hrc-photos-{{ min(count($category->photos), 4) }}">
                        @foreach (array_slice($category->photos, 0, 4) as $number => $photo)
                            <img src="{{ $photo }}" alt="{{ $category->name }}, photo {{ $number + 1 }}" @if($number > 0) loading="lazy" @endif>
                        @endforeach
                    </div>
                @endif
                <div class="hrc-body">
                    <div class="hrc-head"><h3>{{ $category->name }}</h3></div>
                    @if ($category->summary)<p class="hrc-summary">{{ $category->summary }}</p>@endif
                    @if ($category->guest_note)<p class="hrc-note">{{ $category->guest_note }}</p>@endif
                    @if (!empty($category->rows))
                        <div class="hrc-scroll">
                            <table class="hrc-table">
                                <caption class="hrc-sr">{{ $category->name }}: {{ $currency }} per room per night</caption>
                                <thead><tr><th scope="col">Occupancy</th>@foreach ($category->boards as $board)
                                    @php($plan = preg_match('/^(.*?)\\s*\\((.+)\\)$/u', $board, $match) ? [$match[1], $match[2]] : [$board, null])
                                    <th scope="col">{{ $plan[0] }}@if($plan[1])<span class="hrc-plan-note">{{ $plan[1] }}</span>@endif</th>
                                @endforeach</tr></thead>
                                <tbody>
                                @foreach (collect($category->rows ?? [])->values() as $rowIndex => $occupancyRow)
                                    @php
                                        $occupancyLabel = (string) data_get($occupancyRow, 'label', '');
                                        $rowAmounts = (array) data_get($occupancyRow, 'amounts', []);
                                        $adultMatches = [];
                                        $childMatches = [];
                                        preg_match_all('/(\\d+)\\s*adult/i', $occupancyLabel, $adultMatches);
                                        preg_match_all('/(\\d+)\\s*child(?:ren)?(?:\\s*(\\d{1,2})\\s*[-–]\\s*(\\d{1,2})\\s*(?:yrs?|years?)?)?/i', $occupancyLabel, $childMatches, PREG_SET_ORDER);
                                        $adultCount = array_sum(array_map('intval', $adultMatches[1] ?? []));
                                        $childCount = array_sum(array_map(fn ($match) => (int) ($match[1] ?? 0), $childMatches));
                                        $ageLabels = collect($childMatches)->map(function ($match) {
                                            $ageFrom = $match[2] ?? null;
                                            $ageTo = $match[3] ?? null;
                                            return ($ageFrom !== null && $ageFrom !== '' && $ageTo !== null && $ageTo !== '')
                                                ? $ageFrom.'–'.$ageTo.' yrs'
                                                : 'age to be confirmed';
                                        })->unique()->implode(', ');
                                    @endphp
                                    <tr>
                                        <th scope="row">
                                            <span class="hrc-people" aria-label="{{ $adultCount ?? 0 }} adults, {{ $childCount ?? 0 }} children">
                                                @for($i = 0; $i < ($adultCount ?? 0); $i++)<span title="Adult" aria-hidden="true">👤</span>@endfor
                                                @for($i = 0; $i < ($childCount ?? 0); $i++)<span title="Child" aria-hidden="true">🧒</span>@endfor
                                            </span>
                                            <span class="hrc-occupancy-label">{{ $occupancyLabel }}</span>
                                            @if(($childCount ?? 0) > 0)<small class="hrc-child-ages">{{ $ageLabels ?? '' }}</small>@endif
                                        </th>
                                        @foreach ($rowAmounts as $index => $amount)
                                            @php($board = $category->boards[$index] ?? '')
                                            <td>
                                                @if($amount === null)<span aria-label="not offered">&ndash;</span>
                                                @else
                                                    <strong>{{ $money($amount) }} {{ $currency }}</strong>
                                                    <form class="hrc-request-form" method="POST" action="{{ route('customer.bookings.room-categories.store') }}" data-occupancy="{{ $occupancyLabel }}" data-adults="{{ $adultCount ?? 0 }}" data-children="{{ $childCount ?? 0 }}" data-max-quantity="{{ $category->units ?: 20 }}">
                                                        @csrf
                                                        <input type="hidden" name="hotel_id" value="{{ $item->id }}">
                                                        <input type="hidden" name="category_id" value="{{ $category->id }}">
                                                        <input type="hidden" name="board" value="{{ $board }}">
                                                        <input type="hidden" name="occupancy" value="{{ $occupancyLabel }}">
                                                        <div class="hrc-stepper" aria-label="Room quantity">
                                                            <button type="button" data-quantity-minus aria-label="Decrease rooms">−</button>
                                                            <output data-quantity>1</output>
                                                            <input type="hidden" name="quantity" value="1">
                                                            <button type="button" data-quantity-plus aria-label="Increase rooms">+</button>
                                                        </div>
                                                        <button type="button" class="hrc-book-button" data-open-booking>Book</button>
                                                        <div class="hrc-booking-panel" hidden>
                                                            <h4>Stay dates</h4>
                                                            <label>Check-in<input type="date" name="checkin" min="{{ now()->toDateString() }}" required></label>
                                                            <label>Check-out<input type="date" name="checkout" min="{{ now()->addDay()->toDateString() }}" required></label>
                                                            <h4>Contact details</h4>
                                                            <label>First name<input name="contact[first_name]" maxlength="50" required></label>
                                                            <label>Last name<input name="contact[last_name]" maxlength="50" required></label>
                                                            <label>Email<input type="email" name="contact[email]" maxlength="225" required></label>
                                                            <label>Country<input name="contact[country]" maxlength="100" required></label>
                                                            <label>Phone country code<select name="contact[phone_country_code]" required><option value="">Select code</option>@foreach($countryOptions as $countryOption)<option value="{{ $countryOption->id }}">{{ $countryOption->nicename }} (+{{ $countryOption->phonecode }})</option>@endforeach</select></label>
                                                            <label>Phone number<input name="contact[phone]" maxlength="25" required></label>
                                                            <label>Address<input name="contact[address]" maxlength="500" required></label>
                                                            <h4>Traveller names</h4>
                                                            <div class="hrc-guest-fields" data-guest-fields></div>
                                                            <label>Additional notes (optional)<textarea name="notes" maxlength="1000" rows="2"></textarea></label>
                                                            <p class="hrc-booking-disclaimer">This is a booking request, not an instant confirmation. We will check availability with the hotel before arranging payment. No payment is taken now.</p>
                                                            <button type="submit" class="hrc-book-button">Send booking request</button>
                                                        </div>
                                                    </form>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
    @if (!empty($policy))
        <h3 class="hrc-subtitle">Good to know</h3><ul class="hrc-notes">@foreach($policy as $line)<li>@if($line['label'])<strong>{{ $line['label'] }}</strong> @endif{{ $line['text'] }}</li>@endforeach</ul>
    @endif
    @if (!empty($cancellation))
        <h3 class="hrc-subtitle">Cancellation</h3><ul class="hrc-notes">@foreach($cancellation as $line)<li>@if($line['label'])<strong>{{ $line['label'] }}</strong> @endif{{ $line['text'] }}</li>@endforeach</ul>
    @endif
</section>

@once
@push('styles')
<style>
.hrc-people{display:flex;gap:2px;align-items:center;white-space:nowrap}.hrc-people span{font-size:15px}.hrc-occupancy-label{display:block;font-size:12px;font-weight:500}.hrc-child-ages{display:block;font-size:11px;font-weight:400;color:#64748b}
.hrc-request-form{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:8px}.hrc-stepper{display:inline-flex;align-items:center;border:1px solid #d8dee5;border-radius:7px;overflow:hidden}.hrc-stepper button{border:0;background:#f3f5f6;padding:4px 9px;font-size:18px}.hrc-stepper output{min-width:24px;text-align:center;font-weight:600}.hrc-book-button{border:0;border-radius:7px;background:#083e27;color:#fff;padding:7px 12px;font-weight:600}.hrc-booking-panel{min-width:250px;max-width:320px;white-space:normal;background:#f8f7f2;border:1px solid #dfe5dc;border-radius:10px;padding:12px;margin-top:8px}.hrc-booking-panel h4{font-size:13px;font-weight:700;margin:10px 0 6px}.hrc-booking-panel label{display:block;font-size:12px;margin:6px 0}.hrc-booking-panel input,.hrc-booking-panel select,.hrc-booking-panel textarea{display:block;width:100%;padding:7px;border:1px solid #ccd4ce;border-radius:6px;font-size:13px}.hrc-booking-panel .hrc-guest-fields{display:grid;grid-template-columns:1fr 1fr;gap:5px}.hrc-booking-disclaimer{font-size:11px;color:#52645a;white-space:normal;margin:10px 0}.hrc-request-form td{vertical-align:top}
</style>
@endpush
@push('scripts')
<script>
document.querySelectorAll('.hrc-request-form').forEach((form) => {
    const quantityInput = form.querySelector('[name="quantity"]');
    const output = form.querySelector('[data-quantity]');
    const adults = Number(form.dataset.adults || 0);
    const children = Number(form.dataset.children || 0);
    const maxQuantity = Math.max(1, Number(form.dataset.maxQuantity || 20));
    const panel = form.querySelector('.hrc-booking-panel');
    const renderGuestFields = () => {
        const fields = panel.querySelector('[data-guest-fields]');
        fields.replaceChildren();
        const perRoom = adults + children;
        const count = perRoom * Number(quantityInput.value);
        for (let i = 0; i < count; i++) {
            const category = (i % perRoom) < adults ? 'Adult' : 'Child';
            for (const part of ['first_name', 'last_name']) {
                const label = document.createElement('label');
                label.textContent = category + ' ' + (i + 1) + (part === 'first_name' ? ' first name' : ' last name');
                const input = document.createElement('input');
                input.name = 'guests[' + i + '][' + part + ']';
                input.required = true;
                input.maxLength = 100;
                label.append(input);
                fields.append(label);
            }
        }
    };
    form.querySelector('[data-quantity-minus]').addEventListener('click', () => {
        const next = Math.max(1, Number(quantityInput.value) - 1);
        quantityInput.value = next;
        output.textContent = next;
        if (!panel.hidden) renderGuestFields();
    });
    form.querySelector('[data-quantity-plus]').addEventListener('click', () => {
        const next = Math.min(maxQuantity, Number(quantityInput.value) + 1);
        quantityInput.value = next;
        output.textContent = next;
        if (!panel.hidden) renderGuestFields();
    });
    form.querySelector('[data-open-booking]').addEventListener('click', () => {
        panel.hidden = !panel.hidden;
        if (!panel.hidden) {
            renderGuestFields();
            panel.scrollIntoView({behavior:'smooth', block:'nearest'});
        }
    });
    form.addEventListener('submit', () => {
        const submit = form.querySelector('button[type="submit"]');
        if (submit) { submit.disabled = true; submit.textContent = 'Sending request…'; }
    });
});
</script>
@endpush
@endonce
