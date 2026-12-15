{{-- Vacation rental (bnb) details of a hotel record. Needs $item, $rental (or null) and $kinds. --}}
@php
    $value = fn (string $field, $default = null) => old($field, $rental->{$field} ?? $default);
@endphp
<section class="card-panel p-3 p-lg-4 mt-4" id="vacation-rental">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h2 class="h5 fw-bold mb-1">{{ $rental ? 'Vacation rental (bnb) details' : 'Make this a vacation rental (bnb)' }}</h2>
            <p class="small muted mb-3">
                @if($rental)
                    This listing is shown under Vacation Rentals (bnb). It is left out of Hotels, and the safari room and rack-rate tools do not apply to it.
                @else
                    Adding these details moves this listing from Hotels to Vacation Rentals (bnb). The name, photos, amenities and contact details stay as they are.
                @endif
            </p>
        </div>
        @if($rental)<span class="pill pill-success">Vacation rental</span>@endif
    </div>
    <form method="POST" action="{{ route('admin.inventory.vacation-rental.update', $item->id) }}" @unless($rental) onsubmit="return confirm('Move this listing from Hotels to Vacation Rentals (bnb)?')" @endunless>
        @csrf @method('PUT')
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Property type</label><select class="form-select" name="property_kind">@foreach($kinds as $kind)<option value="{{ $kind }}" @selected($value('property_kind', 'Apartment') === $kind)>{{ $kind }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Price per night ({{ $item->currency }})</label><input class="form-control" type="number" name="nightly_rate" min="0" step="0.01" value="{{ $value('nightly_rate') }}" required></div>
            <div class="col-md-4"><label class="form-label">Cleaning fee per stay</label><input class="form-control" type="number" name="cleaning_fee" min="0" step="0.01" value="{{ $value('cleaning_fee', 0) }}"></div>
            <div class="col-md-3"><label class="form-label">Bedrooms</label><input class="form-control" type="number" name="bedrooms" min="0" max="50" value="{{ $value('bedrooms', 1) }}" required><div class="form-text">0 for a studio.</div></div>
            <div class="col-md-3"><label class="form-label">Beds</label><input class="form-control" type="number" name="beds" min="0" max="100" value="{{ $value('beds', 1) }}"></div>
            <div class="col-md-3"><label class="form-label">Bathrooms</label><input class="form-control" type="number" name="bathrooms" min="0" max="50" value="{{ $value('bathrooms', 1) }}" required></div>
            <div class="col-md-3"><label class="form-label">Maximum guests</label><input class="form-control" type="number" name="max_guests" min="1" max="100" value="{{ $value('max_guests', 2) }}" required></div>
            <div class="col-md-3"><label class="form-label">Minimum nights</label><input class="form-control" type="number" name="min_nights" min="1" max="365" value="{{ $value('min_nights', 1) }}" required></div>
            <div class="col-md-3"><label class="form-label">Maximum nights</label><input class="form-control" type="number" name="max_nights" min="1" max="365" value="{{ $value('max_nights') }}"><div class="form-text">Leave empty for no limit.</div></div>
            <div class="col-12"><label class="form-label">House rules</label><textarea class="form-control" rows="3" name="house_rules">{{ $value('house_rules') }}</textarea></div>
        </div>
        <div class="d-flex justify-content-end mt-3"><button class="btn btn-primary px-4" type="submit">{{ $rental ? 'Save rental details' : 'Make this a vacation rental' }}</button></div>
    </form>
    @if($rental)
        <form method="POST" action="{{ route('admin.inventory.vacation-rental.destroy', $item->id) }}" class="mt-3 pt-3 border-top" onsubmit="return confirm('Turn this back into a regular hotel? The vacation rental details will be removed.')">
            @csrf @method('DELETE')
            <button class="btn btn-sm btn-outline-danger" type="submit">Turn back into a regular hotel</button>
            <span class="small muted ms-2">Removes only the rental details. The listing itself is kept.</span>
        </form>
    @endif
</section>
