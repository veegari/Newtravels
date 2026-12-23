{{-- Fill the rack and STO rates of a hotel from a spreadsheet. Needs $item, $stoReady, $stoOverview, $canSeeSto
     and $rateCurrency. Rack rates become the rooms shown on the hotel page; STO rates are kept for staff only. --}}
<div id="rate-sheets" class="border rounded-3 p-3 mb-4">
    <h3 class="h6 fw-bold">Fill rates from a spreadsheet</h3>
    <p class="small muted">Rack rates and STO rates can be uploaded as one spreadsheet each (CSV or Excel .xlsx). You will see every price on the next page before anything is saved. Rack rates become the rooms and prices on the hotel page. STO rates are kept for staff only and are never shown on the website.</p>

    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.inventory.rate-sheets.preview', $item->id) }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-12">
            <label class="form-label d-block mb-1">Which rates are in the file?</label>
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="rate_type" id="rate-type-rack" value="rack" checked>
                <label class="form-check-label" for="rate-type-rack">Rack rates <span class="muted small">(shown on the hotel page)</span></label>
            </div>
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="rate_type" id="rate-type-sto" value="sto" @disabled(! $stoReady)>
                <label class="form-check-label" for="rate-type-sto">STO rates <span class="muted small">(staff only, never shown)</span></label>
            </div>
            @unless($stoReady)
                <div class="small text-warning-emphasis mt-1">STO rates can be uploaded once the table for them has been added to this site.</div>
            @endunless
        </div>
        <div class="col-md-7">
            <label class="form-label" for="rate-sheet-file">Rate sheet file</label>
            <input class="form-control" id="rate-sheet-file" type="file" name="sheet" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="rate-sheet-currency">Currency</label>
            <input class="form-control text-uppercase" id="rate-sheet-currency" name="currency" maxlength="3" value="{{ old('currency', $rateCurrency) }}" required>
        </div>
        <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Check the file</button></div>
    </form>

    <div class="d-flex flex-wrap gap-3 small mt-3">
        <a href="{{ route('admin.inventory.rate-sheets.template', [$item->id, 'type' => 'rack']) }}">Download the rack rates now saved (CSV)</a>
        @if($stoReady)
            <a href="{{ route('admin.inventory.rate-sheets.template', [$item->id, 'type' => 'sto']) }}">Download the STO rates (CSV)</a>
        @endif
    </div>
    <p class="small muted mb-0 mt-1">A download is also the template: change the prices, upload it again, and the page shows what changed. For a new hotel, the download is an empty sheet with the column names.</p>

    <details class="mt-3">
        <summary class="small fw-semibold">How the sheet is laid out</summary>
        <div class="small mt-2">
            <p class="mb-2">The first row has the column names. Every other row is one room, in one season, with one meal plan:</p>
            <ul class="mb-2">
                <li><strong>Room</strong>: the name shown on the hotel page, for example Garden View Rooms. A room that already exists is updated; a new name adds a room.</li>
                <li><strong>Units</strong>: how many rooms of that kind there are (optional).</li>
                <li><strong>Season</strong> and <strong>Season dates</strong>: for example Peak and 1 Jan - 29 Feb, 1 Jul - 31 Aug. Write a season with the same dates on each of its rows. Leave the dates empty for a season that applies all year.</li>
                <li><strong>Meal plan</strong>: for example Bed &amp; Breakfast.</li>
                <li>Then <strong>one column for each guest count</strong> (Single, Double, Triple (3 adults) and so on) holding the price. Leave a cell empty when that guest count is not offered.</li>
            </ul>
            <p class="mb-0">Rooms that are not in the file are left as they are. A room's photos, description and guest note are never changed by an upload. Prices must be plain numbers such as 368 or 368.50.</p>
        </div>
    </details>

    @if($canSeeSto && $stoReady)
        <details class="mt-3 border-top pt-3" id="sto-rates">
            <summary class="fw-semibold">STO rates saved for this hotel <span class="pill">staff only</span></summary>
            @forelse($stoOverview as $room)
                <div class="mt-3">
                    <div class="fw-semibold mb-1">{{ $room['name'] }}</div>
                    @include('admin.inventory.partials.rate-grid', ['grid' => $room['grid'], 'marks' => false])
                </div>
            @empty
                <p class="small muted mt-2 mb-0">No STO rates are saved yet. Upload an STO sheet above.</p>
            @endforelse
        </details>
    @endif
</div>
