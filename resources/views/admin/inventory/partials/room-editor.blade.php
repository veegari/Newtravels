{{-- Rooms of a hotel that publishes room rates: a room name, then as many guest-count categories as needed with their
     prices per meal plan and season. Saved in the tables the hotel page reads. Needs $item, $roomCategories, $roomStates,
     $newRoomState and $currencies. --}}
<div id="managed-rooms" class="mb-4">
    <h3 class="h6 fw-bold">Rooms shown on the hotel page</h3>
    <p class="small muted">Give each room a name (for example Garden View Rooms), then add as many categories as it has: a guest count such as Single, Double or Triple, each with its price for every meal plan and season. Save the room, then add the next one. The hotel page shows the prices of the season that applies today.</p>

    @foreach($roomCategories as $category)
        @php($state = $roomStates[$category->id])
        <details class="border rounded-3 mb-2 hre-room" id="room-{{ $category->id }}"@if((string) old('_room_form') === (string) $category->id) open @endif>
            <summary class="p-3 d-flex flex-wrap align-items-center gap-2">
                <strong>{{ $category->name }}</strong>
                <span class="pill">{{ count($state['categories']) }} {{ count($state['categories']) === 1 ? 'category' : 'categories' }}</span>
                @if($category->units)<span class="pill">{{ $category->units }} {{ (int) $category->units === 1 ? 'room' : 'rooms' }}</span>@endif
                <span class="pill">{{ $category->photos->count() }} {{ $category->photos->count() === 1 ? 'photo' : 'photos' }}</span>
            </summary>
            <div class="p-3 pt-1 border-top">
                @include('admin.inventory.partials.room-form', [
                    'formId' => $category->id,
                    'action' => route('admin.inventory.room-categories.update', [$item->id, $category->id]),
                    'method' => 'PUT',
                    'state' => $state,
                    'room' => $category,
                    'button' => 'Save room',
                ])
                <form method="POST" action="{{ route('admin.inventory.room-categories.destroy', [$item->id, $category->id]) }}" class="mt-2 text-end" onsubmit="return confirm('Remove {{ e(addslashes($category->name)) }} with all its rates and photos? This cannot be undone.')">
                    @csrf @method('DELETE')
                    <button class="btn btn-sm btn-outline-danger" type="submit">Remove this room</button>
                </form>
            </div>
        </details>
    @endforeach

    <details class="border rounded-3 hre-room" id="room-new"@if($roomCategories->isEmpty() || (string) old('_room_form') === 'new') open @endif>
        <summary class="p-3"><strong>Add a room</strong> <span class="muted small ms-1">name, categories and prices, then save</span></summary>
        <div class="p-3 pt-1 border-top">
            @include('admin.inventory.partials.room-form', [
                'formId' => 'new',
                'action' => route('admin.inventory.room-categories.store', $item->id),
                'method' => 'POST',
                'state' => $newRoomState,
                'room' => null,
                'button' => 'Save room',
            ])
        </div>
    </details>
</div>

<datalist id="hre-guest-counts">
    <option value="Single"></option>
    <option value="Double"></option>
    <option value="Triple (3 adults)"></option>
    <option value="Triple (2 adults + 1 child 5-11 yrs)"></option>
    <option value="Triple (1 adult + 2 children 5-11 yrs)"></option>
    <option value="Quad (4 adults)"></option>
    <option value="Quad (3 adults + 1 child 5-11 yrs)"></option>
    <option value="Quad (2 adults + 2 children 5-11 yrs)"></option>
</datalist>

<style>
    .hre-room > summary{cursor:pointer;list-style:none}.hre-room > summary::-webkit-details-marker{display:none}
    .hre-room > summary::before{content:"▸";display:inline-block;margin-right:.5rem;color:var(--muted)}.hre-room[open] > summary::before{content:"▾"}
    .hre-block{border:1px solid var(--line);border-radius:12px;padding:1rem;margin-bottom:1rem;background:#fbfcff}
    .hre-block h4{font-size:.95rem;font-weight:700;margin:0 0 .25rem}
    .hre-chips{display:flex;flex-wrap:wrap;gap:.5rem;margin:.5rem 0}
    .hre-chips .input-group{width:290px;max-width:100%}
    .hre-season{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.5rem;align-items:center}
    .hre-season .hre-season-name{width:170px}.hre-season .hre-season-dates{flex:1 1 280px}
    .hre-grid{width:100%;border-collapse:separate;border-spacing:0;font-size:.875rem}
    .hre-grid th,.hre-grid td{padding:.35rem .4rem;border-bottom:1px solid var(--line);vertical-align:middle}
    .hre-grid thead th{background:#f3f5fd;text-align:center;font-weight:700;white-space:nowrap}
    .hre-grid .hre-boardhead{font-weight:600;font-size:.78rem;color:var(--muted);max-width:150px;overflow:hidden;text-overflow:ellipsis}
    .hre-grid th:first-child,.hre-grid td:first-child{position:sticky;left:0;background:#fff;z-index:1;min-width:250px;text-align:left}
    .hre-grid thead th:first-child{background:#f3f5fd}
    .hre-grid .hre-price{width:96px;text-align:right}
    .hre-grid .hre-seasoncell{border-left:2px solid var(--line)}
    @media (max-width:576px){.hre-grid th:first-child,.hre-grid td:first-child{min-width:165px}}
</style>

@once
@push('scripts')
<script>
(function () {
    // Builds the meal plan, season and price controls of every room form from its data-state, and keeps them in step.
    function el(tag, attrs, kids) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) {
            if (key === 'text') node.textContent = attrs[key];
            else if (key === 'class') node.className = attrs[key];
            else if (attrs[key] !== null && attrs[key] !== undefined && attrs[key] !== false) node.setAttribute(key, attrs[key] === true ? '' : attrs[key]);
        });
        (kids || []).forEach(function (kid) { if (kid) node.appendChild(kid); });
        return node;
    }

    function init(form) {
        var host = form.querySelector('[data-hre-builder]');
        var state;
        try { state = JSON.parse(form.getAttribute('data-state')); } catch (e) { state = null; }
        if (!host || !state) return;

        // Make the shape safe: every category has a price slot for every season and meal plan.
        function normalise() {
            state.seasons = state.seasons && state.seasons.length ? state.seasons : [{ name: 'All year', dates: '' }];
            state.boards = state.boards && state.boards.length ? state.boards : ['Bed & Breakfast'];
            state.categories = state.categories || [];
            state.categories.forEach(function (category) {
                category.prices = category.prices || [];
                state.seasons.forEach(function (season, i) {
                    category.prices[i] = category.prices[i] || [];
                    state.boards.forEach(function (board, j) {
                        if (category.prices[i][j] === undefined || category.prices[i][j] === null) category.prices[i][j] = '';
                    });
                });
            });
        }
        normalise();

        var focusSelector = null;
        var mainImages = {};
        try { mainImages = JSON.parse(form.getAttribute('data-main-images') || '{}'); } catch (e) { mainImages = {}; }

        function removeButton(label, disabled, onClick) {
            var button = el('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary', 'aria-label': label, title: label, text: '×' });
            if (disabled) button.disabled = true;
            button.addEventListener('click', onClick);
            return button;
        }

        function addButton(label, disabled, onClick) {
            var button = el('button', { type: 'button', class: 'btn btn-sm btn-outline-dark', text: label });
            if (disabled) button.disabled = true;
            button.addEventListener('click', onClick);
            return button;
        }

        function boardsBlock() {
            var chips = el('div', { class: 'hre-chips' });
            state.boards.forEach(function (board, j) {
                var input = el('input', { class: 'form-control form-control-sm', name: 'boards[' + j + ']', value: board, maxlength: 60, 'aria-label': 'Meal plan ' + (j + 1), 'data-board': j });
                input.addEventListener('input', function () {
                    state.boards[j] = input.value;
                    form.querySelectorAll('[data-board-head="' + j + '"]').forEach(function (cell) { cell.textContent = input.value || 'Meal plan ' + (j + 1); });
                });
                chips.appendChild(el('div', { class: 'input-group input-group-sm' }, [input, removeButton('Remove meal plan', state.boards.length < 2, function () {
                    state.boards.splice(j, 1);
                    state.categories.forEach(function (category) { category.prices.forEach(function (row) { row.splice(j, 1); }); });
                    render();
                })]));
            });
            return el('div', { class: 'hre-block' }, [
                el('h4', { text: 'Meal plans' }),
                el('div', { class: 'form-text', text: 'The plans each category is priced for, for example Bed & Breakfast and Half Board. Name the cheapest plan Bed & Breakfast: the "From" price on the hotels list is taken from it.' }),
                chips,
                addButton('+ Add meal plan', state.boards.length >= 4, function () {
                    state.boards.push('');
                    state.categories.forEach(function (category) { category.prices.forEach(function (row) { row.push(''); }); });
                    focusSelector = '[name="boards[' + (state.boards.length - 1) + ']"]';
                    render();
                })
            ]);
        }

        function seasonsBlock() {
            var block = el('div', { class: 'hre-block' }, [
                el('h4', { text: 'Seasons' }),
                el('div', { class: 'form-text mb-2', text: 'Give each season its dates as day and month, for example 1 Jan - 28 Feb, 1 Jul - 31 Aug, 14 Dec - 31 Dec. Use 29 Feb as the end date if the season should include a leap day. Leave the dates empty for a season that applies all year. Days that no season covers count as closed: the hotel page then says when the hotel reopens.' })
            ]);
            state.seasons.forEach(function (season, i) {
                var name = el('input', { class: 'form-control form-control-sm hre-season-name', name: 'seasons[' + i + '][name]', value: season.name, maxlength: 40, placeholder: 'Season name', 'aria-label': 'Season ' + (i + 1) + ' name' });
                var dates = el('input', { class: 'form-control form-control-sm hre-season-dates', name: 'seasons[' + i + '][dates]', value: season.dates, maxlength: 255, placeholder: 'Dates, e.g. 1 Mar - 10 Apr (empty = all year)', 'aria-label': 'Season ' + (i + 1) + ' dates' });
                name.addEventListener('input', function () {
                    state.seasons[i].name = name.value;
                    form.querySelectorAll('[data-season-head="' + i + '"]').forEach(function (cell) { cell.textContent = name.value || 'Season ' + (i + 1); });
                });
                dates.addEventListener('input', function () { state.seasons[i].dates = dates.value; });
                block.appendChild(el('div', { class: 'hre-season' }, [name, dates, removeButton('Remove season', state.seasons.length < 2, function () {
                    state.seasons.splice(i, 1);
                    state.categories.forEach(function (category) { category.prices.splice(i, 1); });
                    render();
                })]));
            });
            block.appendChild(addButton('+ Add season', state.seasons.length >= 8, function () {
                state.seasons.push({ name: '', dates: '' });
                state.categories.forEach(function (category) { category.prices.push(state.boards.map(function () { return ''; })); });
                focusSelector = '[name="seasons[' + (state.seasons.length - 1) + '][name]"]';
                render();
            }));
            return block;
        }

        function gridBlock() {
            var head1 = el('tr', {}, [el('th', { rowspan: 2, text: 'Category (guest count)' })]);
            var head2 = el('tr');
            state.seasons.forEach(function (season, i) {
                head1.appendChild(el('th', { colspan: state.boards.length, class: 'hre-seasoncell', 'data-season-head': i, text: season.name || 'Season ' + (i + 1) }));
                state.boards.forEach(function (board, j) {
                    head2.appendChild(el('th', { class: 'hre-boardhead' + (j === 0 ? ' hre-seasoncell' : ''), 'data-board-head': j, text: board || 'Meal plan ' + (j + 1) }));
                });
            });
            head1.appendChild(el('th', { rowspan: 2, text: '' }));

            var body = el('tbody');
            state.categories.forEach(function (category, k) {
                var label = el('input', { class: 'form-control form-control-sm', name: 'categories[' + k + '][label]', value: category.label, maxlength: 80, list: 'hre-guest-counts', placeholder: 'e.g. Triple (2 adults + 1 child 5-11 yrs)', 'aria-label': 'Category ' + (k + 1) });
                label.addEventListener('input', function () { state.categories[k].label = label.value; });
                var photoInput = el('input', { class: 'form-control form-control-sm mt-2', type: 'file', name: 'occupancy_images[' + k + ']', accept: 'image/jpeg,image/png,image/webp', 'aria-label': 'Main image for ' + (category.label || 'category ' + (k + 1)) });
                var photoHelp = el('div', { class: 'form-text', text: 'Main image for this option. Opens the shared room gallery.' });
                var originalLabel = category.label;
                var existingPhoto = mainImages[category.label] ? el('img', { src: mainImages[category.label], alt: category.label + ' main image', style: 'display:block;width:76px;height:56px;object-fit:cover;border-radius:6px;margin-top:6px' }) : null;
                label.addEventListener('input', function () {
                    state.categories[k].label = label.value;
                    photoInput.setAttribute('aria-label', 'Main image for ' + (label.value || 'category ' + (k + 1)));
                    if (existingPhoto) existingPhoto.hidden = label.value !== originalLabel;
                });
                var categoryCell = el('td', {}, [label, photoInput, photoHelp]);
                if (existingPhoto) categoryCell.appendChild(existingPhoto);
                var row = el('tr', {}, [categoryCell]);
                state.seasons.forEach(function (season, i) {
                    state.boards.forEach(function (board, j) {
                        var price = el('input', { class: 'form-control form-control-sm hre-price', type: 'text', inputmode: 'decimal', name: 'categories[' + k + '][prices][' + i + '][' + j + ']', value: category.prices[i][j], placeholder: '–', 'aria-label': (category.label || 'Category ' + (k + 1)) + ', ' + (season.name || 'season ' + (i + 1)) + ', ' + (board || 'meal plan ' + (j + 1)) });
                        price.addEventListener('input', function () { state.categories[k].prices[i][j] = price.value; });
                        row.appendChild(el('td', { class: j === 0 ? 'hre-seasoncell' : '' }, [price]));
                    });
                });
                row.appendChild(el('td', {}, [removeButton('Remove category', state.categories.length < 2, function () { state.categories.splice(k, 1); render(); })]));
                body.appendChild(row);
            });

            return el('div', { class: 'hre-block' }, [
                el('h4', { text: 'Categories and prices' }),
                el('div', { class: 'form-text mb-2', text: 'One row for each guest count. Enter the price per room per night for each season and meal plan; leave a price empty when that guest count is not offered. Write children\'s ages in the name, for example Triple (2 adults + 1 child 5-11 yrs): the hotel page shows the guest icons and ages from it.' }),
                el('div', { class: 'table-responsive mb-2' }, [el('table', { class: 'hre-grid' }, [el('thead', {}, [head1, head2]), body])]),
                addButton('+ Add category', state.categories.length >= 20, function () {
                    state.categories.push({ label: '', prices: state.seasons.map(function () { return state.boards.map(function () { return ''; }); }) });
                    focusSelector = '[name="categories[' + (state.categories.length - 1) + '][label]"]';
                    render();
                })
            ]);
        }

        function render() {
            normalise();
            host.textContent = '';
            host.appendChild(boardsBlock());
            host.appendChild(seasonsBlock());
            host.appendChild(gridBlock());
            if (focusSelector) {
                var target = host.querySelector(focusSelector);
                focusSelector = null;
                if (target) target.focus();
            }
        }

        render();
    }

    document.querySelectorAll('form[data-hre]').forEach(init);
})();
</script>
@endpush
@endonce
