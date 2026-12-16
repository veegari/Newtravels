@extends('layouts.storefront')

@section('title', 'Flights '.strtoupper($criteria['origin']).' to '.strtoupper($criteria['destination']))
@section('description', 'Compare flight options for your journey.')

@section('content')
@php
    $origin = strtoupper($criteria['origin']);
    $destination = strtoupper($criteria['destination']);
    $travellers = (int) $criteria['travellers'];
    $party = $travellers.' '.($travellers === 1 ? 'adult' : 'adults');
    $cabins = ['economy' => 'Economy', 'premium_economy' => 'Premium Economy', 'business' => 'Business', 'first' => 'First Class'];
    $departDate = date_create_immutable($criteria['departure_date']);
    $returnDate = empty($criteria['return_date']) ? null : date_create_immutable($criteria['return_date']);

    $flights = is_array($flights) ? $flights : $flights->all();
    $outbound = $flights[0]['slices'][0] ?? null;
    $fromCity = $outbound['from_city'] ?? $origin;
    $toCity = $outbound['to_city'] ?? $destination;

    $duration = fn (?int $minutes): string => $minutes === null ? '—' : intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';

    // Cheapest and fastest fares, airline and stop filters.
    $best = $flights[0] ?? null;
    $cheapest = null;
    $fastest = null;
    $cheapestAt = null;
    $fastestAt = null;
    $airlines = [];
    $stopGroups = [];
    foreach ($flights as $position => $flight) {
        if ($cheapest === null || $flight['amount'] < $cheapest['amount']) {
            $cheapest = $flight;
            $cheapestAt = $position;
        }
        if ($flight['duration'] !== null && ($fastest === null || [$flight['duration'], $flight['amount']] < [$fastest['duration'], $fastest['amount']])) {
            $fastest = $flight;
            $fastestAt = $position;
        }
        $airlines[$flight['airline']] = min($airlines[$flight['airline']] ?? INF, $flight['amount']);
        $group = min($flight['stops'], 2);
        $stopGroups[$group] = min($stopGroups[$group] ?? INF, $flight['amount']);
    }
    asort($airlines);
    ksort($stopGroups);
    $stopNames = [0 => 'Non-stop', 1 => '1 stop', 2 => '2 or more stops'];
    $currency = $best['currency'] ?? '';
    $suppliers = [];
    $currencies = [];
    foreach ($flights as $flight) {
        $suppliers[$flight['supplier']] = min($suppliers[$flight['supplier']] ?? INF, $flight['amount']);
        $currencies[$flight['currency']] = true;
    }
    $supplierNames = ['duffel' => 'Duffel', 'flightota' => 'FlightOTA'];
    $isStaff = auth()->check() && auth()->user()->user_type !== 'Customer';
    $warnings = $warnings ?? [];
@endphp

<svg class="fr-sprite" aria-hidden="true" focusable="false">
    <symbol id="fr-arrow" viewBox="0 0 24 24"><path d="M4 12h16M14 6l6 6-6 6"/></symbol>
    <symbol id="fr-swap" viewBox="0 0 24 24"><path d="M4 8h16M16 4l4 4-4 4M20 16H4M8 12l-4 4 4 4"/></symbol>
    <symbol id="fr-plane" viewBox="0 0 24 24"><path d="M10.500 13.500 3 11v-2l7.500 1V4.500a1.500 1.500 0 0 1 3 0V10l7.500-1v2l-7.500 2.500V18l2.500 2v1.500L12 20.500l-4 1V20l2.500-2z"/></symbol>
    <symbol id="fr-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
    <symbol id="fr-bag" viewBox="0 0 24 24"><rect x="4" y="8" width="16" height="12" rx="2.500"/><path d="M9 8V5.500A1.500 1.500 0 0 1 10.500 4h3A1.500 1.500 0 0 1 15 5.500V8"/></symbol>
    <symbol id="fr-check" viewBox="0 0 24 24"><path d="m5 12.500 4.500 4.500L19 7.500"/></symbol>
    <symbol id="fr-filter" viewBox="0 0 24 24"><path d="M4 7h16M7 12h10M10 17h4"/></symbol>
    <symbol id="fr-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.500h.01"/></symbol>
</svg>

<main class="fr" data-flight-results>
    <header class="fr-hero">
        <div class="fr-wrap">
            <a class="fr-back" href="{{ route('travel.module', 'flights') }}">← Back to search</a>
            <div class="fr-hero-row">
                <div>
                    <h1 class="fr-route">
                        <span>{{ $origin }}</span>
                        <svg class="fr-icon" role="img" aria-label="{{ $returnDate ? 'and back from' : 'to' }}"><use href="#{{ $returnDate ? 'fr-swap' : 'fr-arrow' }}"/></svg>
                        <span>{{ $destination }}</span>
                    </h1>
                    <ul class="fr-trip">
                        @if($fromCity !== $origin || $toCity !== $destination)
                            <li class="fr-cities">{{ $fromCity }} to {{ $toCity }}</li>
                        @endif
                        <li>{{ $departDate->format('D j M') }}{{ $returnDate ? ' – '.$returnDate->format('D j M') : '' }}</li>
                        <li>{{ $returnDate ? 'Round trip' : 'One way' }}</li>
                        <li>{{ $party }}</li>
                        <li>{{ $cabins[$criteria['cabin']] ?? 'Economy' }}</li>
                    </ul>
                </div>

                <details class="fr-modify">
                    <summary>Modify search<svg class="fr-icon" aria-hidden="true"><use href="#fr-chevron"/></svg></summary>
                    <form action="{{ route('travel.search', 'flights') }}" method="GET">
                        <label><span>From</span><input name="origin" value="{{ $origin }}" pattern="[A-Za-z]{3}" maxlength="3" required></label>
                        <label><span>To</span><input name="destination" value="{{ $destination }}" pattern="[A-Za-z]{3}" maxlength="3" required></label>
                        <label><span>Departure</span><input type="date" name="departure_date" value="{{ $criteria['departure_date'] }}" min="{{ date('Y-m-d') }}" required></label>
                        <label><span>Return (optional)</span><input type="date" name="return_date" value="{{ $criteria['return_date'] ?? '' }}" min="{{ date('Y-m-d') }}"></label>
                        <label><span>Passengers</span>
                            <select name="travellers">
                                @for($count = 1; $count <= 9; $count++)
                                    <option value="{{ $count }}" {{ $count === $travellers ? 'selected' : '' }}>{{ $count }}</option>
                                @endfor
                            </select>
                        </label>
                        <label><span>Cabin</span>
                            <select name="cabin">
                                @foreach($cabins as $value => $name)
                                    <option value="{{ $value }}" {{ $value === $criteria['cabin'] ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit">Search</button>
                    </form>
                </details>
            </div>
        </div>
    </header>

    <div class="fr-wrap fr-body">
        @if($flights !== [])
            <p class="fr-test-note">
                <svg class="fr-icon" aria-hidden="true"><use href="#fr-info"/></svg>
                <span><strong>Test fares only.</strong> These results come from supplier test environments, so prices are not real and flights cannot be booked yet.</span>
            </p>
            @if(count($currencies) > 1)
                <p class="fr-test-note fr-note-quiet">
                    <svg class="fr-icon" aria-hidden="true"><use href="#fr-info"/></svg>
                    <span>Fares come in more than one currency and are not converted, so sorting by price is only approximate.</span>
                </p>
            @endif
        @endif

        @if($isStaff && $warnings !== [])
            <p class="fr-test-note fr-note-quiet">
                <svg class="fr-icon" aria-hidden="true"><use href="#fr-info"/></svg>
                <span><strong>Staff only:</strong> {{ implode(' ', $warnings) }}</span>
            </p>
        @endif

        @if($flights === [])
            <section class="fr-empty">
                <svg class="fr-icon" aria-hidden="true"><use href="#fr-plane"/></svg>
                @if($failed)
                    <h2>Flight search is unavailable right now</h2>
                    <p>We could not reach the airline system. Please try again in a moment.</p>
                @else
                    <h2>No flights found</h2>
                    <p>Try another date or a nearby airport.</p>
                @endif
                <a class="fr-button" href="{{ route('travel.module', 'flights') }}">Change search</a>
            </section>
        @else
            <div class="fr-layout">
                <aside class="fr-filters" aria-label="Filter flights">
                    <button type="button" class="fr-filters-toggle" aria-expanded="false" aria-controls="fr-filter-body" data-filter-toggle>
                        <svg class="fr-icon" aria-hidden="true"><use href="#fr-filter"/></svg>Filters<span data-filter-count></span>
                    </button>
                    <div class="fr-filter-body" id="fr-filter-body">
                        <div class="fr-filter-head">
                            <h2>Filters</h2>
                            <button type="button" data-filter-reset disabled>Reset</button>
                        </div>

                        <fieldset>
                            <legend>Stops</legend>
                            @foreach($stopGroups as $group => $from)
                                <label><input type="checkbox" data-filter="stops" value="{{ $group }}"><span>{{ $stopNames[$group] }}</span><small>from {{ number_format($from) }}</small></label>
                            @endforeach
                        </fieldset>

                        <fieldset>
                            <legend>Departure time</legend>
                            <label><input type="checkbox" data-filter="time" value="morning"><span>Before 12:00</span></label>
                            <label><input type="checkbox" data-filter="time" value="afternoon"><span>12:00 – 17:59</span></label>
                            <label><input type="checkbox" data-filter="time" value="evening"><span>18:00 or later</span></label>
                        </fieldset>

                        @if(count($suppliers) > 1)
                            <fieldset>
                                <legend>Source</legend>
                                @foreach($suppliers as $key => $from)
                                    <label><input type="checkbox" data-filter="supplier" value="{{ $key }}"><span>{{ $supplierNames[$key] ?? ucfirst($key) }}</span><small>from {{ number_format($from) }}</small></label>
                                @endforeach
                            </fieldset>
                        @endif

                        <fieldset>
                            <legend>Airlines</legend>
                            @foreach($airlines as $name => $from)
                                <label><input type="checkbox" data-filter="airline" value="{{ $name }}"><span>{{ $name }}</span><small>from {{ number_format($from) }}</small></label>
                            @endforeach
                        </fieldset>

                        <p class="fr-filter-note">“From” is the lowest total fare for that choice.</p>
                    </div>
                </aside>

                <section class="fr-results" aria-label="Flight options">
                    <div class="fr-sort" role="group" aria-label="Sort flights">
                        @foreach(['best' => ['Best', $best], 'cheapest' => ['Cheapest', $cheapest], 'fastest' => ['Fastest', $fastest]] as $key => [$name, $pick])
                            @if($pick)
                                <button type="button" data-sort="{{ $key }}" aria-pressed="{{ $key === 'best' ? 'true' : 'false' }}">
                                    <span>{{ $name }}</span>
                                    <strong>{{ $pick['currency'] }} {{ number_format($pick['amount'], 2) }}</strong>
                                    <small>{{ $pick['duration'] !== null ? $duration($pick['duration']) : 'Travel time not supplied' }}</small>
                                </button>
                            @endif
                        @endforeach
                    </div>

                    <p class="fr-count" role="status" data-count>{{ count($flights) }} {{ count($flights) === 1 ? 'flight' : 'flights' }}</p>

                    <div class="fr-list" data-list>
                        @foreach($flights as $rank => $flight)
                            @include('travel.partials.flight-card', [
                                'flight' => $flight,
                                'rank' => $rank,
                                'party' => $party,
                                'sourceName' => $supplierNames[$flight['supplier']] ?? ucfirst($flight['supplier']),
                                'duration' => $duration,
                                'badges' => array_keys(array_filter([
                                    'Best' => $rank === 0,
                                    'Cheapest' => $rank === $cheapestAt,
                                    'Fastest' => $rank === $fastestAt,
                                ])),
                            ])
                        @endforeach
                    </div>

                    <div class="fr-empty" data-no-match hidden>
                        <h2>No flights match these filters</h2>
                        <p>Remove a filter to see more options.</p>
                        <button type="button" class="fr-button" data-filter-reset>Reset filters</button>
                    </div>

                    <button type="button" class="fr-more" data-more hidden>Show more flights</button>
                    <p class="fr-footnote">All times are local to each airport.</p>
                </section>
            </div>
        @endif
    </div>
</main>
@endsection
