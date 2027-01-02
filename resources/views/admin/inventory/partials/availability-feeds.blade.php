{{-- iCal availability calendars of a hotel record. Needs $item, $availabilityFeeds (keyed by room category id, 0 = whole property),
     $rental (or null) and, for hotels with room types, $roomCategories. Only used to CHECK availability; nothing is booked or changed through it. --}}
@php
    $feeds = $availabilityFeeds ?? collect();
    $categories = ($rental ?? null) ? collect() : collect($roomCategories ?? []);
    $nice = fn (?string $day) => $day ? \Carbon\Carbon::parse($day)->format('j M Y') : '';
    $when = fn (?string $stamp) => $stamp ? \Carbon\Carbon::parse($stamp)->timezone('Africa/Dar_es_Salaam')->format('j M Y, H:i') : 'never';
    $targets = collect([['id' => 0, 'label' => ($rental ?? null) ? 'Whole vacation rental' : 'Whole property', 'hint' => ($rental ?? null) ? 'Any booking in this calendar makes the rental unavailable for those nights.' : 'Any booking in this calendar makes the whole hotel unavailable for those nights. Use this only if the hotel keeps one calendar for everything.']]);
    foreach ($categories as $category) {
        $targets->push(['id' => (int) $category->id, 'label' => $category->name, 'hint' => 'Each booking in this calendar takes one room'.($category->units ? ' (this room type has '.$category->units.' room'.($category->units == 1 ? '' : 's').')' : ' (no room count is set, so one booking makes it unavailable)').'.']);
    }
@endphp
<section class="card-panel p-3 p-lg-4 mt-4" id="availability-calendars">
    <h2 class="h5 fw-bold mb-1">Availability calendars (iCal)</h2>
    <p class="small muted mb-3">
        Paste the iCal link the {{ ($rental ?? null) ? 'host' : 'hotel' }} gave you (it often starts with <code>https://</code> or <code>webcal://</code>). The site reads it to check that the dates are free.
        It is used <strong>only to check availability</strong>: bookings and prices are not sent to or changed in that calendar, and the team still confirms every booking by hand.
        The link is saved encrypted and only the website name is shown here. Calendars are read again automatically about every 15 minutes. If a calendar cannot be read for more than 24 hours, it is ignored and the dates are treated as "confirm by hand" instead of blocking sales.
    </p>

    @if(session('availability_status'))<div class="alert alert-success py-2 small">{{ session('availability_status') }}</div>@endif
    @if(session('availability_error'))<div class="alert alert-danger py-2 small">{{ session('availability_error') }}</div>@endif
    @if($errors->has('url') || $errors->has('room_category_id'))<div class="alert alert-danger py-2 small">{{ $errors->first('url') ?: $errors->first('room_category_id') }}</div>@endif

    @foreach($targets as $target)
        @php $feed = $feeds->get($target['id']); @endphp
        <div class="border rounded-3 p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <div class="fw-semibold">{{ $target['label'] }}</div>
                    <div class="small muted">{{ $target['hint'] }}</div>
                </div>
                @if($feed)
                    @if($feed->last_error)
                        <span class="pill pill-warning">Problem reading calendar</span>
                    @elseif($feed->trusted)
                        <span class="pill pill-success">Calendar connected</span>
                    @else
                        <span class="pill pill-warning">Out of date, not used</span>
                    @endif
                @else
                    <span class="pill">No calendar</span>
                @endif
            </div>

            @if($feed)
                <dl class="row small mt-3 mb-2">
                    <dt class="col-sm-3">Read from</dt><dd class="col-sm-9">{{ $feed->host ?: 'a saved address' }}</dd>
                    <dt class="col-sm-3">Last checked</dt><dd class="col-sm-9">{{ $when($feed->last_checked_at) }}</dd>
                    <dt class="col-sm-3">Last read successfully</dt><dd class="col-sm-9">{{ $when($feed->last_success_at) }}</dd>
                    <dt class="col-sm-3">Bookings found</dt><dd class="col-sm-9">{{ (int) $feed->events_count }}</dd>
                    <dt class="col-sm-3">Next blocked dates</dt>
                    <dd class="col-sm-9">
                        @forelse($feed->upcoming as $range)
                            <span class="d-inline-block me-2">{{ $nice($range[0]) }} to {{ $nice($range[1]) }} <span class="muted">(leaves that day)</span></span>
                        @empty
                            <span class="muted">None coming up.</span>
                        @endforelse
                    </dd>
                </dl>
                @if($feed->last_error)<div class="small text-danger mb-2">{{ $feed->last_error }} The last good reading is kept until it is 24 hours old.</div>@endif
                @if($feed->notice)<div class="small muted mb-2">{{ $feed->notice }}</div>@endif
                <div class="d-flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.inventory.availability-feeds.refresh', [$item->id, $feed->id]) }}">@csrf<button class="btn btn-sm btn-outline-dark" type="submit">Check again now</button></form>
                    <form method="POST" action="{{ route('admin.inventory.availability-feeds.destroy', [$item->id, $feed->id]) }}" onsubmit="return confirm('Remove this calendar? Dates will be confirmed by hand again.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Remove calendar</button></form>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.inventory.availability-feeds.store', $item->id) }}" class="row g-2 align-items-end mt-2">
                @csrf
                <input type="hidden" name="room_category_id" value="{{ $target['id'] }}">
                <div class="col-lg-9">
                    <label class="form-label small mb-1" for="ical-{{ $target['id'] }}">{{ $feed ? 'Replace the iCal link' : 'iCal link' }}</label>
                    <input class="form-control form-control-sm" id="ical-{{ $target['id'] }}" type="text" name="url" autocomplete="off" spellcheck="false" placeholder="https://…/calendar.ics" required>
                </div>
                <div class="col-lg-3 d-grid"><button class="btn btn-sm btn-primary" type="submit">{{ $feed ? 'Check and replace' : 'Check and save' }}</button></div>
            </form>
        </div>
    @endforeach

    <details class="small muted">
        <summary>How the dates are worked out</summary>
        <ul class="mt-2 mb-0">
            <li>A booking in the calendar blocks its nights. The day the guest leaves stays free for the next guest.</li>
            <li>Only dates are used (Tanzania time). Check-in and check-out times are ignored, and a booking that starts and ends on the same day still blocks that night.</li>
            <li>Cancelled events and events marked "free" are ignored.</li>
            <li>Repeating events are counted once only. If a calendar uses them, a note appears above.</li>
            <li>The link is checked by reading it before it is saved. If it cannot be read, nothing is saved.</li>
        </ul>
    </details>
</section>
