{{-- Pamoja AFCON 2027: a call to action and a small travel pack of links, shown from now until the final. --}}
@if (! empty($afcon))
    @php
        $live = $afcon['phase'] === 'live';
        $days = $afcon['days'];
        $packItems = [
            ['title' => 'Book your stay', 'text' => 'Hotels in the cities hosting the matches.', 'href' => route('travel.module', 'hotels'), 'icon' => '<path d="M3 19v-9a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v9M3 14h18M3 19v1.5M21 19v1.5"/><path d="M7 10V8.5h4V10"/>'],
            ['title' => 'Stay like a local', 'text' => 'Homes and apartments for fans, friends and families.', 'href' => route('travel.module', 'vacation-rentals'), 'icon' => '<path d="m3 11 9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/>'],
            ['title' => 'Add an experience', 'text' => 'Safaris and day trips for the days between matches.', 'href' => route('travel.module', 'tours'), 'icon' => '<circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5z"/>'],
            ['title' => 'Get around', 'text' => 'Rent a car to move between cities in your own time.', 'href' => '#search', 'icon' => '<path d="M4 15v-3l2-5h12l2 5v3"/><rect x="3" y="15" width="18" height="4" rx="1"/><path d="M7.5 17h.01M16.5 17h.01"/>'],
        ];
    @endphp
    <section class="afcon" id="afcon-2027" aria-labelledby="afcon-title" data-afcon-phase="{{ $afcon['phase'] }}" data-afcon-days="{{ $days }}">
        <div class="site-container">
            <div class="afcon-card">
                <span class="afcon-ring afcon-ring-one" aria-hidden="true"></span>
                <span class="afcon-ring afcon-ring-two" aria-hidden="true"></span>

                <div class="afcon-top">
                    <div class="afcon-copy">
                        <span class="afcon-badge">
                            <span class="afcon-ball" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m12 8 3.4 2.5-1.3 4H9.9l-1.3-4z"/><path d="M12 3v5M20.5 9.4l-5.1 1.1M17.4 19l-3.3-4.5M6.6 19l3.3-4.5M3.5 9.4l5.1 1.1"/></svg></span>
                            PAMOJA AFCON 2027
                        </span>
                        <h2 id="afcon-title">Come <em>together</em> for AFCON 2027</h2>
                        <p>Kenya, Tanzania and Uganda co-host the Africa Cup of Nations from {{ $afcon['start']->format('j F') }} to {{ $afcon['end']->format('j F Y') }}. Plan where you will stay, how you will get around and what you will explore, with Tanzania's host cities in reach.</p>
                        <div class="afcon-actions">
                            <a class="afcon-btn afcon-btn-primary" href="#search">Plan your trip <span aria-hidden="true">↗</span></a>
                            <a class="afcon-btn afcon-btn-ghost" href="{{ route('travel.module', 'hotels') }}">Browse hotels</a>
                        </div>
                        <div class="afcon-cities">
                            <span class="afcon-cities-label">Host cities in Tanzania</span>
                            <ul>
                                <li>Dar es Salaam</li>
                                <li>Arusha</li>
                                <li>Zanzibar</li>
                            </ul>
                        </div>
                    </div>

                    <div class="afcon-count">
                        @if ($live)
                            <strong class="afcon-live">On now</strong>
                            <span class="afcon-count-label">Pamoja AFCON 2027</span>
                            <span class="afcon-count-date"><small>Final</small>{{ $afcon['end']->format('j F Y') }}</span>
                        @else
                            <strong class="afcon-days">{{ $days }}</strong>
                            <span class="afcon-count-label">{{ $days === 1 ? 'day' : 'days' }} to go</span>
                            <span class="afcon-count-date"><small>Opening match</small>{{ $afcon['start']->format('j F Y') }}</span>
                        @endif
                    </div>
                </div>

                <div class="afcon-pack">
                    <div class="afcon-pack-head">
                        <span class="afcon-kicker">YOUR AFCON TRAVEL PACK</span>
                        <p>Everything for the trip, from where you sleep to how you get around.</p>
                    </div>
                    <div class="afcon-items">
                        @foreach ($packItems as $item)
                            <a class="afcon-item" href="{{ $item['href'] }}">
                                <span class="afcon-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">{!! $item['icon'] !!}</svg></span>
                                <span class="afcon-item-body">
                                    <strong>{{ $item['title'] }}</strong>
                                    <small>{{ $item['text'] }}</small>
                                </span>
                                <span class="afcon-item-go" aria-hidden="true">→</span>
                            </a>
                        @endforeach
                    </div>
                    <p class="afcon-note">Dates and venues are set by CAF and can change. Umepata does not sell match tickets; follow CAF's official announcements for tickets. Umepata is not affiliated with CAF or the tournament.</p>
                </div>
            </div>
        </div>
    </section>
@endif
