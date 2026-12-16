{{-- Featured listings on the homepage: one section per module, in the order of $featured. --}}
@php
    $sections = [
        'vacation-rentals' => ['eyebrow' => 'Stay like a local', 'title' => 'Featured vacation rentals', 'lead' => 'Entire homes and apartments by the night, hosted across Tanzania.', 'icon' => 'ts-stays', 'none' => 'No vacation rentals listed yet.', 'all' => 'View all rentals', 'mode' => 'city'],
        'houses' => ['eyebrow' => 'Find your next home', 'title' => 'Featured houses', 'lead' => 'Houses to rent by the month or to buy, handpicked by our team.', 'icon' => 'ts-stays', 'none' => 'No houses listed yet.', 'all' => 'View all houses', 'mode' => 'purpose'],
        'hotels' => ['eyebrow' => 'Find your stay', 'title' => 'Featured hotels', 'lead' => 'Top-rated hotels in popular cities, at great rates.', 'icon' => 'ts-stays', 'none' => 'No hotels listed yet.', 'all' => 'View all hotels', 'mode' => 'city'],
        'tours' => ['eyebrow' => 'Make it memorable', 'title' => 'Featured tours', 'lead' => 'Day trips, safaris and experiences worth the journey.', 'icon' => 'ts-compass', 'none' => 'No tours listed yet.', 'all' => 'View all tours', 'mode' => 'flat'],
        'cars' => ['eyebrow' => 'Take the road', 'title' => 'Cars for your journey', 'lead' => 'Choose a vehicle and request a rental quote.', 'icon' => 'ts-car', 'none' => 'No cars listed yet.', 'all' => 'Search cars', 'mode' => 'flat'],
    ];
    $limit = 8;
@endphp

<div id="featured">
@foreach($sections as $key => $section)
    @php
        $data = $featured[$key] ?? [];
        // Grouped modules arrive as city => cards; flat ones as a list. Make every section a list of [group, card].
        $items = [];
        if ($section['mode'] === 'flat') {
            foreach ($data as $card) { $items[] = ['', $card]; }
        } else {
            foreach ($data as $city => $cards) {
                foreach ($cards as $card) { $items[] = [$section['mode'] === 'purpose' ? $card->badge_tone : $city, $card]; }
            }
        }
        $total = count($items);
        $groups = [];
        foreach ($items as [$groupName]) { $groups[$groupName] = ($groups[$groupName] ?? 0) + 1; }
        // The chip that starts selected: All for cities; For rent (or For sale if there is no rent) for houses.
        $start = $section['mode'] === 'purpose' ? (($groups['rent'] ?? 0) > 0 ? 'rent' : 'sale') : 'all';
        $shown = 0;
    @endphp
    {{-- Cars have no page of their own, so that section only appears when there are cars. --}}
    @if(! ($key === 'cars' && $total === 0))
    <section class="mp hp-section{{ $loop->even ? ' is-tint' : '' }}" id="featured-{{ $key }}" aria-labelledby="featured-{{ $key }}-title"@if($total > 0 && $section['mode'] !== 'flat') data-featured data-limit="{{ $limit }}"@endif>
        <div class="site-container">
            <div class="hp-head">
                <div>
                    <span class="mp-eyebrow">{{ $section['eyebrow'] }}</span>
                    <h2 id="featured-{{ $key }}-title">{{ $section['title'] }}</h2>
                    <p>{{ $section['lead'] }}</p>
                </div>
                <a class="hp-viewall" href="{{ $key === 'cars' ? route('home').'#search' : route('travel.module', $key) }}">{{ $section['all'] }} <span aria-hidden="true">→</span></a>
            </div>

            @if($total === 0)
                <div class="mp-empty hp-empty">
                    <svg class="ts-icon" aria-hidden="true"><use href="#{{ $section['icon'] }}"/></svg>
                    <h3>{{ $section['none'] }}</h3>
                    <p>New listings will appear here as soon as they are added.</p>
                </div>
            @else
                @if($section['mode'] === 'city' && count($groups) > 1)
                    <div class="hp-chips" role="group" aria-label="Show {{ strtolower($section['title']) }} in">
                        <button type="button" class="hp-chip" data-filter="all" aria-pressed="true">All <span>{{ $total }}</span></button>
                        @foreach($groups as $city => $count)
                            <button type="button" class="hp-chip" data-filter="{{ $city }}" aria-pressed="false">{{ $city }} <span>{{ $count }}</span></button>
                        @endforeach
                    </div>
                @elseif($section['mode'] === 'purpose')
                    <div class="hp-chips is-tabs" role="group" aria-label="Show houses for">
                        <button type="button" class="hp-chip" data-filter="rent" data-none="No houses for rent listed yet." aria-pressed="{{ $start === 'rent' ? 'true' : 'false' }}">For rent <span>{{ $groups['rent'] ?? 0 }}</span></button>
                        <button type="button" class="hp-chip" data-filter="sale" data-none="No houses for sale listed yet." aria-pressed="{{ $start === 'sale' ? 'true' : 'false' }}">For sale <span>{{ $groups['sale'] ?? 0 }}</span></button>
                    </div>
                @endif

                <div class="mp-grid hp-grid">
                    @foreach($items as [$group, $card])
                        @php
                            $show = $start === 'all' || $group === $start;
                            $show = $show && $shown < $limit;
                            if ($show) { $shown++; }
                        @endphp
                        @include('travel.partials.module-card', ['card' => $card, 'icon' => $section['icon'], 'group' => $group, 'hidden' => ! $show])
                    @endforeach
                </div>
                @if($section['mode'] !== 'flat')
                    <p class="hp-none" data-featured-none hidden></p>
                @endif
            @endif
        </div>
    </section>
    @endif
@endforeach
</div>
