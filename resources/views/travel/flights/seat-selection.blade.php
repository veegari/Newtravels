@extends('layouts.storefront')

@section('title', 'Seats and extras | Umepata')

@php
    $backUrl = $quote['back_url'] ?? route('travel.module', 'flights');
    $names = $travellerNames ?? [];
    $travellerName = fn (int $index) => ($names[$index] ?? '') !== '' ? $names[$index] : 'Traveller '.($index + 1);
    $money = fn ($amount, int $decimals = 2) => number_format((float) $amount, $decimals);
    $groupTitle = fn (string $type) => match ($type) {
        'SEAT' => 'Choose your seats',
        'BAGGAGE' => 'Extra baggage',
        default => ucfirst(strtolower($type)).' options',
    };
    $groupIcon = fn (string $type) => match ($type) {
        'SEAT' => 'ck-seat',
        'BAGGAGE' => 'ck-bag',
        default => 'ck-ticket',
    };
@endphp

@section('content')
@include('travel.flights.partials.checkout-icons')
<main class="ck" data-ck>
    <div class="ck-wrap">
        @include('travel.flights.partials.checkout-head', ['step' => 4, 'title' => 'Seats & extras', 'quote' => $quote, 'expiresAt' => $expiresAt, 'backUrl' => $backUrl])

        <div class="ck-grid">
            <div class="ck-main">
                <div class="ck-intro">
                    <h2>Make the trip yours</h2>
                    <p>Seats and extras come straight from the airline and are optional. Skip them and the airline will assign a seat at check-in.</p>
                </div>

                @if($errors->has('services'))
                    <div class="ck-alert is-error" role="alert">
                        <svg class="ck-i" aria-hidden="true"><use href="#ck-alert"/></svg>
                        <div><strong>We could not add those extras.</strong><p>{{ $errors->first('services') }}</p></div>
                    </div>
                @endif

                <form method="POST" action="{{ route('customer.flights.nuitee.services') }}" class="ck-form" data-ck-form data-ck-extras-form>
                    @csrf
                    <input type="hidden" name="checkout_key" value="{{ $checkoutKey }}">

                    @foreach($serviceGroups as $groupIndex => $group)
                        @php
                            $groupType = strtoupper((string) data_get($group, 'type', 'EXTRA'));
                            $segment = collect($quote['segments'] ?? [])->firstWhere('segment_key', data_get($group, 'segmentKey'));
                            $services = collect(data_get($group, 'services', []))->values();
                            $map = $groupType === 'SEAT' ? \App\Support\FlightSeatMap::build($services->all(), $currency) : null;
                            try { $segmentDate = $segment && ! empty($segment['departure']) ? \Carbon\CarbonImmutable::parse($segment['departure'])->format('D, j M') : null; } catch (\Throwable) { $segmentDate = null; }
                        @endphp
                        @continue($services->isEmpty())

                        <section class="ck-card ck-extras" data-ck-group="{{ $groupIndex }}" aria-labelledby="group-{{ $groupIndex }}-title">
                            <header class="ck-card-head">
                                <span class="ck-badge" aria-hidden="true"><svg class="ck-i"><use href="#{{ $groupIcon($groupType) }}"/></svg></span>
                                <div>
                                    <h2 id="group-{{ $groupIndex }}-title">{{ $groupTitle($groupType) }}</h2>
                                    @if($segment)
                                        <p class="ck-route"><span>{{ $segment['from'] }}</span><svg class="ck-i" aria-hidden="true"><use href="#ck-arrow-right"/></svg><span>{{ $segment['to'] }}</span>@if($segmentDate)<em>{{ $segmentDate }}</em>@endif</p>
                                    @endif
                                </div>
                            </header>

                            {{-- One hidden field per traveller carries the chosen service back to the server. --}}
                            @for($passenger = 0; $passenger < $passengerCount; $passenger++)
                                @if($map) <input type="hidden" name="services[{{ $groupIndex }}][{{ $passenger }}]" value="" data-ck-input="{{ $passenger }}"> @endif
                            @endfor

                            @if($map)
                                <div class="ck-seatpicker" data-ck-seats data-pax="{{ $passengerCount }}">
                                    <div class="ck-tabs" role="tablist" aria-label="Choose a seat for">
                                        @for($passenger = 0; $passenger < $passengerCount; $passenger++)
                                            <button type="button" role="tab" class="ck-tab {{ $passenger === 0 ? 'is-active' : '' }}" data-ck-tab="{{ $passenger }}" aria-selected="{{ $passenger === 0 ? 'true' : 'false' }}">
                                                <span class="ck-tab-num">{{ $passenger + 1 }}</span>
                                                <span class="ck-tab-text"><strong>{{ $travellerName($passenger) }}</strong><em data-ck-tab-seat>Choose a seat</em></span>
                                            </button>
                                        @endfor
                                    </div>

                                    <div class="ck-seat-layout">
                                        <div class="ck-plane-scroll">
                                            <div class="ck-plane" style="--cols: {{ count($map['columns']) }}">
                                                <p class="ck-plane-front"><svg class="ck-i" aria-hidden="true"><use href="#ck-plane"/></svg>Front of the plane</p>
                                                <div class="ck-cols" aria-hidden="true">
                                                    <span class="ck-rn"></span>
                                                    <div class="ck-seatrow">
                                                        @php $col = 0; @endphp
                                                        @foreach($map['blocks'] as $blockIndex => $blockSize)
                                                            @if($blockIndex > 0)<i class="ck-aisle"></i>@endif
                                                            @for($k = 0; $k < $blockSize; $k++)<b>{{ $map['columns'][$col++] ?? '' }}</b>@endfor
                                                        @endforeach
                                                    </div>
                                                    <span class="ck-rn"></span>
                                                </div>

                                                @foreach($map['rows'] as $row)
                                                    <div class="ck-row {{ $row['exit'] ? 'is-exit' : '' }}" data-ck-row="{{ $row['number'] }}">
                                                        <i class="ck-win" aria-hidden="true"></i><i class="ck-win is-right" aria-hidden="true"></i>
                                                        <span class="ck-rn">{{ $row['number'] }}</span>
                                                        <div class="ck-seatrow">
                                                            @php $col = 0; @endphp
                                                            @foreach($map['blocks'] as $blockIndex => $blockSize)
                                                                @if($blockIndex > 0)<i class="ck-aisle"></i>@endif
                                                                @for($k = 0; $k < $blockSize; $k++)
                                                                    @php
                                                                        $letter = $map['columns'][$col++] ?? '';
                                                                        $seat = $row['seats'][$letter] ?? null;
                                                                        $traits = collect([$seat['kind'] ?? null, ($seat['exit'] ?? false) ? 'exit row' : null, ($seat['legroom'] ?? false) ? 'extra legroom' : null])->filter()->implode(', ');
                                                                    @endphp
                                                                    @if($seat && $seat['available'])
                                                                        <button type="button" class="ck-seat" data-ck-seat data-id="{{ $seat['id'] }}" data-label="{{ $seat['label'] }}" data-price="{{ $seat['price'] ?? 0 }}" data-currency="{{ $seat['currency'] }}" data-traits="{{ $traits }}" data-r="{{ $row['number'] }}" data-c="{{ $col - 1 }}" data-tier="{{ $seat['tier'] }}" aria-pressed="false" aria-label="Seat {{ $seat['label'] }}, {{ $traits }}, {{ $seat['price'] ? $seat['currency'].' '.$money($seat['price']) : 'no extra charge' }}">{{ $letter }}</button>
                                                                    @else
                                                                        <span class="ck-seat is-taken" aria-label="Seat {{ $row['number'] }}{{ $letter }} is not available"><svg class="ck-i" aria-hidden="true"><use href="#ck-x"/></svg></span>
                                                                    @endif
                                                                @endfor
                                                            @endforeach
                                                        </div>
                                                        <span class="ck-rn">{{ $row['number'] }}</span>
                                                        @if($row['exit'])<span class="ck-exit-tag" aria-label="Exit row"><svg class="ck-i" aria-hidden="true"><use href="#ck-exit"/></svg>Exit</span>@endif
                                                    </div>
                                                @endforeach
                                                <p class="ck-plane-back">Back of the plane</p>
                                            </div>
                                        </div>

                                        <div class="ck-seat-side">
                                            <div class="ck-seat-info" data-ck-seat-info aria-live="polite">Tap a seat to see what it offers.</div>
                                            <ul class="ck-legend" aria-label="Seat colours">
                                                @if($map['hasFree'])<li><i class="ck-key" data-tier="0"></i>No extra charge</li>@endif
                                                @foreach($map['tiers'] as $tier)
                                                    <li><i class="ck-key" data-tier="{{ $tier['tier'] }}"></i>{{ $currency }} {{ $money($tier['from'], 0) }}@if($tier['to'] > $tier['from'])–{{ $money($tier['to'], 0) }}@endif</li>
                                                @endforeach
                                                <li><i class="ck-key is-selected"></i>Your pick</li>
                                                <li><i class="ck-key is-taken"></i>Taken</li>
                                            </ul>
                                            <ul class="ck-chosen" data-ck-chosen aria-label="Your seats">
                                                @for($passenger = 0; $passenger < $passengerCount; $passenger++)
                                                    <li data-ck-chosen-row="{{ $passenger }}">
                                                        <span class="ck-tab-num">{{ $passenger + 1 }}</span>
                                                        <div><strong>{{ $travellerName($passenger) }}</strong><em data-ck-chosen-text>No seat yet</em></div>
                                                        <b data-ck-chosen-price></b>
                                                        <button type="button" class="ck-clear" data-ck-clear="{{ $passenger }}" hidden aria-label="Remove seat for {{ $travellerName($passenger) }}"><svg class="ck-i" aria-hidden="true"><use href="#ck-x"/></svg></button>
                                                    </li>
                                                @endfor
                                            </ul>
                                        </div>
                                    </div>
                                    <noscript><p class="ck-note">Choosing a seat needs JavaScript. You can still continue without one.</p></noscript>
                                </div>
                            @else
                                @for($passenger = 0; $passenger < $passengerCount; $passenger++)
                                    <fieldset class="ck-options">
                                        <legend><span class="ck-tab-num">{{ $passenger + 1 }}</span>{{ $travellerName($passenger) }}</legend>
                                        <div class="ck-option-grid">
                                            <label class="ck-option">
                                                <input type="radio" name="services[{{ $groupIndex }}][{{ $passenger }}]" value="" checked data-ck-extra data-price="0" data-currency="{{ $currency }}">
                                                <span class="ck-option-card"><strong>None</strong><em>Keep what is already in your fare</em><b>Free</b></span>
                                            </label>
                                            @foreach($services as $service)
                                                @php
                                                    $servicePrice = data_get($service, 'pricing.display.amount');
                                                    $serviceCurrency = strtoupper((string) data_get($service, 'pricing.display.currency', $currency));
                                                @endphp
                                                @if(data_get($service, 'metadata.seat.available', true) !== false)
                                                    <label class="ck-option">
                                                        <input type="radio" name="services[{{ $groupIndex }}][{{ $passenger }}]" value="{{ data_get($service, 'serviceId') }}" data-ck-extra data-price="{{ is_numeric($servicePrice) ? $servicePrice : 0 }}" data-currency="{{ $serviceCurrency }}">
                                                        <span class="ck-option-card">
                                                            <strong>{{ data_get($service, 'name', 'Extra') }}</strong>
                                                            @if(data_get($service, 'description'))<em>{{ data_get($service, 'description') }}</em>@endif
                                                            <b>{{ is_numeric($servicePrice) && (float) $servicePrice > 0 ? '+ '.$serviceCurrency.' '.$money($servicePrice) : 'Free' }}</b>
                                                        </span>
                                                    </label>
                                                @endif
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endfor
                            @endif
                        </section>
                    @endforeach

                    <div class="ck-bar">
                        <div class="ck-bar-total">
                            <span>Estimated total</span>
                            <strong data-ck-bar-total>{{ $currency }} {{ $money($baseAmount) }}</strong>
                        </div>
                        <button type="submit" name="skip" value="1" class="ck-btn ck-btn-light" data-ck-skip formnovalidate>Skip extras</button>
                        <button type="submit" class="ck-btn ck-btn-primary" data-ck-submit data-busy-label="Adding to your booking…">
                            Continue <svg class="ck-i" aria-hidden="true"><use href="#ck-arrow-right"/></svg>
                        </button>
                    </div>
                    <p class="ck-fine">Seat and extra prices are set by the airline and can change until they confirm them on the next step.</p>
                </form>
            </div>

            @include('travel.flights.partials.checkout-aside', ['quote' => $quote, 'currency' => $currency, 'fareTotal' => $baseAmount, 'live' => true])
        </div>
    </div>
</main>
@endsection
