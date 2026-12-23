{{-- Stay planner for a hotel that publishes room categories: jump links to each room, check-in and check-out,
     adults and children. "Apply changes" filters the room cards (the script is in hotel-room-categories.blade.php,
     which also moves this card to the top of the room list on phones). Styles are in resources/css/hotel-rooms.css. --}}
@php
    $planCurrency = $item->room_categories->first()->currency ?? 'USD';
    $planMoney = fn (float $amount): string => number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    $planMaxAdults = 1;
    $planMaxChildren = 0;
    $planRooms = $item->room_categories->map(function ($category) use (&$planMaxAdults, &$planMaxChildren) {
        $rows = collect($category->rows ?? []);
        foreach ($rows as $row) {
            $found = \App\Support\RoomOccupancy::parse((string) data_get($row, 'label', ''));
            $planMaxAdults = max($planMaxAdults, $found['adults']);
            $planMaxChildren = max($planMaxChildren, $found['children']);
        }
        $amounts = $rows->flatMap(fn ($row) => (array) data_get($row, 'amounts', []))->filter(fn ($amount) => $amount !== null)->map(fn ($amount) => (float) $amount);
        return ['id' => $category->id, 'name' => $category->name, 'from' => $amounts->isEmpty() ? null : $amounts->min()];
    });
    $planToday = now('Africa/Dar_es_Salaam');
@endphp
<div class="hrp-stack">
    {{-- The planner sits in a holder so it can stay in view while the page scrolls, without covering the contact card below. --}}
    <div class="hrp-hold">
    <section class="hrp" data-hrp data-today="{{ $planToday->toDateString() }}" aria-labelledby="hrp-title">
        <header class="hrp-head">
            <span class="hrp-badge" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18M9 15l2 2 4-4"/></svg></span>
            <div>
                <h2 class="hrp-title" id="hrp-title">Plan your stay</h2>
                <p class="hrp-lead">Choose your dates and who is sharing a room, then apply to see the rooms that fit.</p>
            </div>
        </header>

        <div class="hrp-body">
            <nav class="hrp-jump" aria-label="Rooms at {{ $item->name }}">
                <p class="hrp-label">Jump to a room</p>
                <ul class="hrp-rooms" data-hrp-rooms>
                    @foreach ($planRooms as $room)
                        <li>
                            <a class="hrp-room" href="#room-category-{{ $room['id'] }}" data-hrp-room="{{ $room['id'] }}">
                                <span class="hrp-room-text">
                                    <span class="hrp-room-name">{{ $room['name'] }}</span>
                                    <span class="hrp-room-sub" data-hrp-sub @if ($room['from'] !== null) data-from="from {{ $planMoney($room['from']) }} {{ $planCurrency }}" @endif>@if ($room['from'] !== null)from {{ $planMoney($room['from']) }} {{ $planCurrency }}@endif</span>
                                </span>
                                <svg class="hrp-go" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M6 13l6 6 6-6"/></svg>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <form class="hrp-form" method="get" action="{{ url()->current() }}#rooms" data-hrp-form novalidate>
                <div class="hrp-dates">
                    <label class="hrp-field"><span>Check-in</span><input type="date" name="checkin" min="{{ $planToday->toDateString() }}" data-hrp-checkin></label>
                    <label class="hrp-field"><span>Check-out</span><input type="date" name="checkout" min="{{ $planToday->copy()->addDay()->toDateString() }}" data-hrp-checkout></label>
                </div>
                <p class="hrp-nights" data-hrp-nights hidden></p>

                <p class="hrp-label hrp-guests-label" id="hrp-guests-label">Guests in one room</p>
                <div class="hrp-guests" role="group" aria-labelledby="hrp-guests-label">
                    <div class="hrp-step" data-hrp-step="adults" data-min="1" data-max="{{ $planMaxAdults }}">
                        <span class="hrp-step-name" id="hrp-adults-name">Adults</span>
                        <div class="hrp-stepper">
                            <button type="button" class="hrp-step-btn" data-dec aria-label="Fewer adults" aria-describedby="hrp-adults-name"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12"/></svg></button>
                            <output class="hrp-step-val" data-val aria-labelledby="hrp-adults-name">2</output>
                            <button type="button" class="hrp-step-btn" data-inc aria-label="More adults" aria-describedby="hrp-adults-name"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg></button>
                        </div>
                        <input type="hidden" name="adults" value="2" data-hrp-adults>
                    </div>
                    <div class="hrp-step" data-hrp-step="children" data-min="0" data-max="{{ $planMaxChildren }}">
                        <span class="hrp-step-name" id="hrp-children-name">Children</span>
                        <div class="hrp-stepper">
                            <button type="button" class="hrp-step-btn" data-dec aria-label="Fewer children" aria-describedby="hrp-children-name"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12"/></svg></button>
                            <output class="hrp-step-val" data-val aria-labelledby="hrp-children-name">0</output>
                            <button type="button" class="hrp-step-btn" data-inc aria-label="More children" aria-describedby="hrp-children-name"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg></button>
                        </div>
                        <input type="hidden" name="children" value="0" data-hrp-children>
                    </div>
                </div>
                <p class="hrp-hint">Rates are per room, so count only the guests who will share one room.</p>

                <p class="hrp-error" data-hrp-error role="alert" hidden></p>
                <button type="submit" class="hrp-apply"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>Apply changes</button>
                <button type="button" class="hrp-clear" data-hrc-clear hidden>Show all rooms</button>
            </form>
        </div>
    </section>
    </div>

    @include('travel.partials.hotel-enquiry')
</div>
