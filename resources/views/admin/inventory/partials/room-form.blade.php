{{-- One room of a hotel: its name, details, guest-count categories and their prices. The meal plans, seasons and the
     price table are built by the script in room-editor.blade.php from data-state. Needs $formId ("new" or the room id),
     $action, $method, $state, $room (or null), $button, $currencies and $item. --}}
@php
    $isOld = (string) old('_room_form') === (string) $formId;
    $value = fn (string $field, $fallback = '') => $isOld ? old($field, $fallback) : $fallback;
    $currentCurrency = $isOld ? old('currency') : ($room->currency ?? null);
    $currentCurrency = $currentCurrency ?: ($item->currency ?: 'USD');
@endphp
<form method="POST" enctype="multipart/form-data" action="{{ $action }}" class="hre" data-hre data-state='@json($state)' autocomplete="off">
    @csrf
    @if($method !== 'POST') @method($method) @endif
    <input type="hidden" name="_room_form" value="{{ $formId }}">
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <label class="form-label fw-semibold" for="hre-name-{{ $formId }}">Room name</label>
            <input class="form-control" id="hre-name-{{ $formId }}" name="name" maxlength="150" placeholder="e.g. Garden View Rooms" value="{{ $value('name', $room->name ?? '') }}" required>
            <div class="form-text">The name guests see on the room's card, for example Beachfront Rooms or Sea View Suites with Private Pool.</div>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label fw-semibold" for="hre-units-{{ $formId }}">Rooms of this kind</label>
            <input class="form-control" id="hre-units-{{ $formId }}" type="number" min="1" max="999" name="units" value="{{ $value('units', $room->units ?? '') }}">
            <div class="form-text">Limits how many a guest can ask for.</div>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label fw-semibold" for="hre-currency-{{ $formId }}">Currency</label>
            <select class="form-select" id="hre-currency-{{ $formId }}" name="currency">
                @foreach(collect($currencies)->push($currentCurrency)->unique() as $currencyOption)
                    <option value="{{ $currencyOption }}" @selected($currencyOption === $currentCurrency)>{{ $currencyOption }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label fw-semibold" for="hre-pricing-basis-{{ $formId }}">Price basis</label>
            @php $currentPricingBasis = $value('pricing_basis', $room->pricing_basis ?? 'per_room'); @endphp
            <select class="form-select" id="hre-pricing-basis-{{ $formId }}" name="pricing_basis">
                <option value="per_room" @selected($currentPricingBasis === 'per_room')>Per room, per night</option>
                <option value="per_person" @selected($currentPricingBasis === 'per_person')>Per person, per night</option>
            </select>
            <div class="form-text">Applies to all occupancy and meal-plan rates in this room.</div>
        </div>
        @if($room)
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold" for="hre-order-{{ $formId }}">Order on page</label>
                <input class="form-control" id="hre-order-{{ $formId }}" type="number" min="0" max="999" name="sort_order" value="{{ $value('sort_order', $room->sort_order ?? 0) }}">
                <div class="form-text">Smallest number first.</div>
            </div>
        @endif
        <div class="col-12">
            <label class="form-label fw-semibold" for="hre-summary-{{ $formId }}">Description</label>
            <textarea class="form-control" id="hre-summary-{{ $formId }}" rows="3" maxlength="2000" name="summary">{{ $value('summary', $room->summary ?? '') }}</textarea>
        </div>
        <div class="col-12">
            <label class="form-label fw-semibold" for="hre-note-{{ $formId }}">Guest note <span class="muted fw-normal">(optional)</span></label>
            <input class="form-control" id="hre-note-{{ $formId }}" name="guest_note" maxlength="255" placeholder="e.g. Maximum 3 adults or 2 adults and 2 children" value="{{ $value('guest_note', $room->guest_note ?? '') }}">
        </div>
    </div>

    <div class="mb-3">
        <label class="form-label fw-semibold">Room amenities</label>
        <div class="row g-2">
            @foreach($roomAmenityOptions as $amenity)
                <div class="col-6 col-md-4 col-lg-3">
                    <label class="form-check">
                        <input class="form-check-input" type="checkbox" name="amenities[]" value="{{ $amenity->id }}" @checked(in_array((int) $amenity->id, $room->amenity_ids ?? [], true))>
                        <span class="form-check-label">{{ $amenity->name }}</span>
                    </label>
                </div>
            @endforeach
        </div>
        <div class="row g-2 mt-2">
            <div class="col-md-8"><input class="form-control form-control-sm" name="new_amenities[]" maxlength="100" placeholder="Add a new room amenity (e.g. Private pool, Sea view)"></div>
            <div class="col-md-4 form-text align-self-center">New amenities are saved to the reusable room amenity list.</div>
        </div>
    </div>

    @if($room && $room->imported_from_rack_rates)
        <div class="mb-3">
            <label class="form-label fw-semibold">Meal plans included in imported rack rates</label>
            <div class="d-flex flex-wrap gap-3">
                @foreach(($room->board_plans ?? []) as $boardLabel => $included)
                    <label class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" disabled @checked($included)>
                        <span class="form-check-label">{{ $boardLabel }}</span>
                    </label>
                @endforeach
            </div>
            <div class="form-text">These ticks are read from the uploaded rack-rate meal-plan rows. Uploading updated rack rates refreshes them automatically.</div>
        </div>
    @endif

    <div class="mb-3">
        <label class="form-label fw-semibold" for="hre-main-photo-{{ $formId }}">Main room category image</label>
        <input class="form-control" id="hre-main-photo-{{ $formId }}" type="file" name="main_room_image" accept="image/jpeg,image/png,image/webp">
        <div class="form-text">This image appears beside the room category on the hotel page. Uploading a new one makes it the main image; existing gallery photos are kept.</div>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold" for="hre-photos-{{ $formId }}">Additional room gallery photos</label>
        <input class="form-control" id="hre-photos-{{ $formId }}" type="file" name="room_images[]" accept="image/jpeg,image/png,image/webp" multiple>
        <div class="form-text">Upload up to 12 additional JPG, PNG or WebP photos (5 MB each). These appear in the room's shared photo gallery.</div>
        @if($room && $room->photos->isNotEmpty())
            <div class="d-flex flex-wrap gap-2 mt-2">
                @foreach($room->photos as $photo)
                    <img src="{{ \App\Services\HotelRoomCategories::imageUrl($photo->img) }}" alt="{{ $room->name }} photo" style="width:76px;height:60px;object-fit:cover;border-radius:6px;border:1px solid #ddd">
                @endforeach
            </div>
            <div class="form-text">To remove an existing photo, use the room photos section below.</div>
        @endif
    </div>

    <div class="hre-builder" data-hre-builder></div>
    <noscript><p class="alert alert-warning small">JavaScript is needed to edit the categories and prices of a room.</p></noscript>

    <div class="d-flex flex-wrap justify-content-end gap-2 mt-3">
        <button class="btn btn-primary px-4" type="submit">{{ $button }}</button>
    </div>
</form>
