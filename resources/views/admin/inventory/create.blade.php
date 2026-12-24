@extends('layouts.admin')
@section('title', 'Create '.rtrim($module, 's'))
@section('content')
<div class="container main">
    <div class="mb-4">
        <a href="{{ route('admin.inventory.index', $module) }}" class="small fw-semibold">← Back to {{ $module }}</a>
        <div class="eyebrow mt-3 mb-2">Managed inventory</div>
        <h1 class="page-title mb-1">Create {{ rtrim($module, 's') }}</h1>
        <p class="muted mb-0">New listings are assigned to your staff account using the legacy ownership fields. Existing catalogue records are not changed.</p>
        @if($module === 'hotels')
            <p class="small muted mt-2 mb-0">After creating a hotel, open its management page to add room types, guest categories, seasonal prices, meal plans and room photos. Every hotel uses the same room setup and guest-facing layout.</p>
        @endif
    </div>
    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.inventory.store', $module) }}" class="card-panel p-3 p-lg-4">
        @csrf
        <div class="row g-3">
            <div class="col-md-8"><label class="form-label">Listing name</label><input class="form-control" name="name" value="{{ old('name') }}" maxlength="250" required></div>
            <div class="col-md-4"><label class="form-label">Currency</label><select class="form-select" name="currency" required>@foreach($currencies as $currency)<option value="{{ $currency }}" @selected(old('currency')===$currency)>{{ $currency }}</option>@endforeach</select></div>
            @if($module === 'hotels')
                @if($rentalsReady)
                    <div class="col-md-6">
                        <label class="form-label" for="listing-type">Listing type</label>
                        <select class="form-select" id="listing-type" name="listing_type">
                            <option value="hotel" @selected(old('listing_type', 'hotel') === 'hotel')>Hotel or safari camp</option>
                            <option value="vacation-rental" @selected(old('listing_type') === 'vacation-rental')>Vacation rental (bnb)</option>
                        </select>
                        <div class="form-text">A vacation rental is shown under Vacation Rentals (bnb) and is left out of Hotels.</div>
                    </div>
                    <div class="col-md-6 d-none d-md-block"></div>
                    <div class="col-12" data-bnb-only hidden><h2 class="h6 fw-bold mb-0 mt-2">Vacation rental details</h2><div class="form-text">Prices are in the currency chosen above.</div></div>
                    <div class="col-md-4" data-bnb-only hidden><label class="form-label">Property type</label><select class="form-select" name="property_kind">@foreach($kinds as $kind)<option value="{{ $kind }}" @selected(old('property_kind', 'Apartment') === $kind)>{{ $kind }}</option>@endforeach</select></div>
                    <div class="col-md-4" data-bnb-only hidden><label class="form-label">Price per night</label><input class="form-control" type="number" name="nightly_rate" min="0" step="0.01" value="{{ old('nightly_rate') }}" required></div>
                    <div class="col-md-4" data-bnb-only hidden><label class="form-label">Cleaning fee (per stay)</label><input class="form-control" type="number" name="cleaning_fee" min="0" step="0.01" value="{{ old('cleaning_fee', 0) }}"></div>
                    <div class="col-md-3" data-bnb-only hidden><label class="form-label">Bedrooms</label><input class="form-control" type="number" name="bedrooms" min="0" max="50" value="{{ old('bedrooms', 1) }}" required><div class="form-text">0 for a studio.</div></div>
                    <div class="col-md-3" data-bnb-only hidden><label class="form-label">Beds</label><input class="form-control" type="number" name="beds" min="0" max="100" value="{{ old('beds', 1) }}"></div>
                    <div class="col-md-3" data-bnb-only hidden><label class="form-label">Bathrooms</label><input class="form-control" type="number" name="bathrooms" min="0" max="50" value="{{ old('bathrooms', 1) }}" required></div>
                    <div class="col-md-3" data-bnb-only hidden><label class="form-label">Maximum guests</label><input class="form-control" type="number" name="max_guests" min="1" max="100" value="{{ old('max_guests', 2) }}" required></div>
                    <div class="col-md-3" data-bnb-only hidden><label class="form-label">Minimum nights</label><input class="form-control" type="number" name="min_nights" min="1" max="365" value="{{ old('min_nights', 1) }}" required></div>
                    <div class="col-md-3" data-bnb-only hidden><label class="form-label">Maximum nights</label><input class="form-control" type="number" name="max_nights" min="1" max="365" value="{{ old('max_nights') }}"><div class="form-text">Leave empty for no limit.</div></div>
                    <div class="col-12" data-bnb-only hidden><label class="form-label">House rules</label><textarea class="form-control" rows="3" name="house_rules">{{ old('house_rules') }}</textarea></div>
                @endif
                <div class="col-md-6">
                    <label class="form-label" for="accommodation-type">Type of accommodation</label>
                    <select class="form-select" id="accommodation-type" name="accommodation_type" required>
                        @foreach($accommodationTypes as $type)
                            <option value="{{ $type }}" @selected(old('accommodation_type', 'Hotel') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Choose the property’s accommodation type. Select Other to enter a type not listed.</div>
                </div>
                <div class="col-md-6" id="custom-accommodation-type-wrap" @if(old('accommodation_type', 'Hotel') !== 'Other') hidden @endif>
                    <label class="form-label" for="custom-accommodation-type">Custom accommodation type</label>
                    <input class="form-control" id="custom-accommodation-type" name="custom_accommodation_type" value="{{ old('custom_accommodation_type') }}" maxlength="100" placeholder="Enter accommodation type" @if(old('accommodation_type', 'Hotel') === 'Other') required @endif>
                </div>
                <div class="col-md-6"><label class="form-label">City / destination</label><input class="form-control" name="location" value="{{ old('location') }}" required></div>
                <div class="col-md-6"><label class="form-label">Address</label><input class="form-control" name="address" value="{{ old('address') }}"></div>
                <div class="col-md-4"><label class="form-label">Stars</label><select class="form-select" name="stars"><option value="">Not set</option>@for($n=1;$n<=7;$n++)<option value="{{ $n }}">{{ $n }} stars</option>@endfor</select></div>
                <div class="col-md-4"><label class="form-label">Phone</label><input class="form-control" name="hotel_phone"></div>
                <div class="col-md-4"><label class="form-label">Email</label><input class="form-control" type="email" name="hotel_email"></div>
                <div class="col-md-6"><label class="form-label">Website</label><input class="form-control" type="url" name="hotel_website"></div>
                <div class="col-md-3"><label class="form-label">Check-in</label><input class="form-control" type="time" name="checkin"></div>
                <div class="col-md-3"><label class="form-label">Check-out</label><input class="form-control" type="time" name="checkout"></div>
                <div class="col-md-4"><label class="form-label">Minimum guest age</label><input class="form-control" type="number" name="booking_age_requirement" min="0" max="120" value="{{ old('booking_age_requirement',18) }}" required></div>
                <div class="col-12"><label class="form-label">Description</label><textarea class="form-control" rows="4" name="desc">{{ old('desc') }}</textarea></div>
                <div class="col-12"><label class="form-label">Property policy</label><textarea class="form-control" rows="3" name="policy">{{ old('policy') }}</textarea></div>
                <div class="col-12"><label class="form-label">Cancellation policy</label><textarea class="form-control" rows="3" name="cancellation">{{ old('cancellation') }}</textarea></div>
            @elseif($module === 'tours')
                <div class="col-md-8"><label class="form-label">Destination / location</label><input class="form-control" name="location" value="{{ old('location') }}" required></div>
                <div class="col-md-4"><label class="form-label">Tour type</label><select class="form-select" name="tour_type"><option value="">Not set</option>@foreach($types as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label">Days</label><input class="form-control" type="number" min="0" max="255" name="tour_days"></div>
                <div class="col-md-4"><label class="form-label">Nights</label><input class="form-control" type="number" min="0" max="255" name="tour_nights"></div>
                <div class="col-md-4"><label class="form-label">Hours</label><input class="form-control" type="number" min="0" max="255" name="tour_hours"></div>
                <div class="col-md-4"><label class="form-label">Max adults</label><input class="form-control" type="number" min="1" max="100" name="tour_max_adults" value="6" required></div>
                <div class="col-md-4"><label class="form-label">Max children</label><input class="form-control" type="number" min="0" max="100" name="tour_max_child" value="0" required></div>
                <div class="col-md-4"><label class="form-label">Max infants</label><input class="form-control" type="number" min="0" max="100" name="tour_max_infant" value="0" required></div>
                <div class="col-md-4"><label class="form-label">Adult price</label><input class="form-control" type="number" step="0.01" min="0" name="tour_adult_price" value="0" required></div>
                <div class="col-md-4"><label class="form-label">Child price</label><input class="form-control" type="number" step="0.01" min="0" name="tour_child_price" value="0" required></div>
                <div class="col-md-4"><label class="form-label">Infant price</label><input class="form-control" type="number" step="0.01" min="0" name="tour_infant_price" value="0" required></div>
                <div class="col-md-12"><label class="form-label">Description</label><textarea class="form-control" rows="4" name="desc"></textarea></div>
                <div class="col-md-12"><label class="form-label">Tour policy</label><textarea class="form-control" rows="3" name="policy"></textarea></div>
                <div class="col-md-4"><label class="form-label">Tour availability</label><select class="form-select" name="tour_status"><option value="Yes">Available</option><option value="No">Unavailable</option></select></div>
            @else
                <div class="col-md-4"><label class="form-label">Airport code</label><input class="form-control" name="airport_code"></div>
                <div class="col-md-4"><label class="form-label">Passengers</label><input class="form-control" type="number" min="1" max="99" name="car_passengers"></div>
                <div class="col-md-4"><label class="form-label">Doors</label><input class="form-control" type="number" min="1" max="20" name="car_doors"></div>
                <div class="col-md-4"><label class="form-label">Transmission</label><input class="form-control" name="car_transmission"></div>
                <div class="col-md-4"><label class="form-label">Baggage</label><input class="form-control" name="car_baggage"></div>
                <div class="col-md-4"><label class="form-label">Catalogue price</label><input class="form-control" type="number" min="0" name="price" required><div class="form-text">No per-day pricing assumption is applied.</div></div>
                <div class="col-md-4"><label class="form-label">City</label><input class="form-control" name="car_city" required></div>
                <div class="col-md-4"><label class="form-label">Country</label><input class="form-control" name="car_country" required></div>
                <div class="col-md-4"><label class="form-label">Address</label><input class="form-control" name="car_address"></div>
                <div class="col-12"><label class="form-label">Description</label><textarea class="form-control" rows="4" name="desc"></textarea></div>
                <div class="col-12"><label class="form-label">Vehicle policy</label><textarea class="form-control" rows="3" name="policy"></textarea></div>
                <div class="col-md-4"><label class="form-label">Vehicle availability</label><select class="form-select" name="car_status"><option value="Yes">Available</option><option value="No">Unavailable</option></select></div>
            @endif
            <div class="col-md-6"><label class="form-label">Main image (JPG, PNG or WebP; max 5 MB)</label><input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp"></div>
            <div class="col-md-3"><label class="form-label">Catalogue status</label><select class="form-select" name="status"><option value="0" selected>Hidden until reviewed</option><option value="1">Published</option></select></div>
            <div class="col-md-3"><label class="form-label">Featured</label><select class="form-select" name="featured"><option value="0" selected>No</option><option value="1">Yes</option></select></div>
        </div>
        <div class="d-flex justify-content-end mt-4"><button class="btn btn-primary px-4" type="submit">Create listing</button></div>
    </form>
</div>
@if($module === 'hotels' && $rentalsReady)
<script>
(() => {
    const select = document.getElementById('listing-type');
    if (!select) return;
    const accommodationType = document.getElementById('accommodation-type');
    const customWrap = document.getElementById('custom-accommodation-type-wrap');
    const customInput = document.getElementById('custom-accommodation-type');
    const syncCustomType = () => {
        const isOther = accommodationType && accommodationType.value === 'Other';
        if (customWrap) customWrap.hidden = !isOther;
        if (customInput) {
            customInput.disabled = !isOther;
            customInput.required = !!isOther;
        }
    };
    accommodationType?.addEventListener('change', syncCustomType);
    syncCustomType();
    const blocks = document.querySelectorAll('[data-bnb-only]');
    const sync = () => {
        const on = select.value === 'vacation-rental';
        blocks.forEach((block) => {
            block.hidden = !on;
            block.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = !on; });
        });
    };
    select.addEventListener('change', sync);
    sync();
})();
</script>
@endif
@endsection
