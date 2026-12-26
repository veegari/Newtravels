{{-- The chosen flight and fare as a ticket. Needs: $quote. --}}
@php
    $minutesText = function ($minutes): ?string {
        if (! is_numeric($minutes) || (int) $minutes <= 0) return null;
        $minutes = (int) $minutes;
        return intdiv($minutes, 60).'h'.($minutes % 60 ? ' '.($minutes % 60).'m' : '');
    };
    $when = function (?string $iso) {
        if (! $iso) return null;
        try { return \Carbon\CarbonImmutable::parse($iso); } catch (\Throwable) { return null; }
    };
    $airline = (string) ($quote['flight']['airline'] ?? 'Airline');
    $logo = (string) ($quote['flight']['logo'] ?? '');
    $logo = str_starts_with($logo, 'https://') ? $logo : null;
    $initials = collect(preg_split('/\s+/', trim($airline)))->filter()->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->take(2)->implode('');
    $fareFamily = $quote['fare']['family'] ?? null;
    $bags = collect($quote['baggage'] ?? [])->unique(fn ($bag) => ($bag['bagType'] ?? '').'|'.($bag['pieces'] ?? '').'|'.($bag['weightKg'] ?? ''))->values();
    $seatsLeft = $quote['fare']['seats_remaining'] ?? null;
@endphp
<section class="ck-ticket" aria-label="Your flight and fare">
    <div class="ck-ticket-trip">
        <div class="ck-airline">
            <span class="ck-airline-mark" aria-hidden="true">
                <span>{{ $initials ?: '✈' }}</span>
                @if($logo)<img src="{{ $logo }}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">@endif
            </span>
            <div>
                <strong>{{ $airline }}</strong>
                <span>{{ count($quote['flight']['slices'] ?? []) > 1 ? 'Return trip' : 'One way' }} · {{ $quote['travellers'] }} {{ (int) $quote['travellers'] === 1 ? 'traveller' : 'travellers' }}</span>
            </div>
        </div>

        @foreach($quote['flight']['slices'] ?? [] as $slice)
            @php
                $departs = $when($slice['departure'] ?? null);
                $arrives = $when($slice['arrival'] ?? null);
                $stops = $slice['stops'] ?? null;
                $duration = $minutesText($slice['duration'] ?? null);
                $dayShift = $departs && $arrives ? (int) $departs->startOfDay()->diffInDays($arrives->startOfDay(), false) : 0;
            @endphp
            <div class="ck-leg">
                <p class="ck-leg-label">
                    <span>{{ $slice['label'] ?? 'Flight' }}</span>
                    @if($departs)<time datetime="{{ $departs->format('Y-m-d') }}">{{ $departs->format('D, j M Y') }}</time>@endif
                </p>
                <div class="ck-leg-line">
                    <div class="ck-leg-end">
                        <strong>{{ $departs?->format('H:i') ?? '—' }}</strong>
                        <span>{{ $slice['from'] }}</span>
                    </div>
                    <div class="ck-leg-path" aria-hidden="true">
                        <em>{{ $duration }}</em>
                        <i><b></b><svg class="ck-i"><use href="#ck-plane"/></svg><b></b></i>
                    </div>
                    <div class="ck-leg-end is-end">
                        <strong>{{ $arrives?->format('H:i') ?? '—' }}@if($dayShift !== 0)<sup>{{ $dayShift > 0 ? '+' : '' }}{{ $dayShift }}</sup>@endif</strong>
                        <span>{{ $slice['to'] }}</span>
                    </div>
                </div>
                @if($stops !== null)
                    <p class="ck-leg-stops {{ (int) $stops === 0 ? 'is-direct' : '' }}">{{ (int) $stops === 0 ? 'Non-stop' : $stops.' '.(((int) $stops === 1) ? 'stop' : 'stops') }}</p>
                @endif
            </div>
        @endforeach
    </div>

    <div class="ck-ticket-fare">
        <p class="ck-eyebrow">Your fare</p>
        <h2>{{ $fareFamily ?: 'Verified fare' }}</h2>
        <ul class="ck-chips">
            @forelse($bags as $bag)
                @php
                    $type = (string) ($bag['bagType'] ?? 'baggage');
                    $isChecked = str_contains(strtolower($type), 'check') || str_contains(strtolower($type), 'hold');
                    $label = $isChecked ? 'checked bag' : (str_contains(strtolower($type), 'cabin') || str_contains(strtolower($type), 'carry') ? 'cabin bag' : strtolower(str_replace('_', ' ', $type)));
                    $pieces = (int) ($bag['pieces'] ?? 0);
                @endphp
                <li class="{{ $pieces === 0 ? 'is-no' : '' }}">
                    <svg class="ck-i" aria-hidden="true"><use href="#{{ $isChecked ? 'ck-bag' : 'ck-cabin' }}"/></svg>
                    {{ $pieces === 0 ? 'No '.$label : $pieces.' × '.$label }}@if(! empty($bag['weightKg']) && $pieces > 0) · {{ $bag['weightKg'] }} kg @endif
                </li>
            @empty
                <li class="is-no"><svg class="ck-i" aria-hidden="true"><use href="#ck-info"/></svg>Baggage not stated by the airline</li>
            @endforelse
            @if($seatsLeft)
                <li class="{{ (int) $seatsLeft <= 4 ? 'is-warn' : '' }}"><svg class="ck-i" aria-hidden="true"><use href="#ck-seat"/></svg>{{ $seatsLeft }} {{ (int) $seatsLeft === 1 ? 'seat' : 'seats' }} left at this fare</li>
            @endif
        </ul>
    </div>
</section>
