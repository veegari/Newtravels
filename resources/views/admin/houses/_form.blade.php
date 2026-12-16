@php
    $old = session()->hasOldInput();
    $value = fn (string $key, $default = '') => old($key, $house?->{$key} ?? $default);
    $chosen = $old ? (array) old('features', []) : $features;
    $featured = $old ? (bool) old('featured') : (bool) ($house?->featured ?? false);
    $purpose = $value('purpose', 'rent');
@endphp
<div class="row g-3">
    <div class="col-12"><label class="form-label" for="h-title">Title</label><input class="form-control" id="h-title" name="title" value="{{ $value('title') }}" maxlength="150" required placeholder="e.g. 3 bedroom family house in Njiro"></div>
    <div class="col-md-4">
        <label class="form-label" for="h-purpose">Offer</label>
        <select class="form-select" id="h-purpose" name="purpose" required>@foreach(\App\Services\HouseCatalogue::PURPOSES as $key => $label)<option value="{{ $key }}" @selected($purpose === $key)>{{ $label }}</option>@endforeach</select>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="h-type">Property type</label>
        <select class="form-select" id="h-type" name="property_type" required>@foreach(\App\Services\HouseCatalogue::KINDS as $kind)<option value="{{ $kind }}" @selected($value('property_type', 'House') === $kind)>{{ $kind }}</option>@endforeach</select>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="h-status">Visibility</label>
        <select class="form-select" id="h-status" name="status" required>@foreach(\App\Services\HouseCatalogue::STATUSES as $key => $label)<option value="{{ $key }}" @selected($value('status', 'draft') === $key)>{{ $label }}</option>@endforeach</select>
        <div class="form-text">Only published houses appear on the website.</div>
    </div>

    <div class="col-md-4"><label class="form-label" for="h-price">Price</label><input class="form-control" id="h-price" type="number" name="price" min="0" step="0.01" value="{{ $value('price') }}" required><div class="form-text">Rent is shown per month. Sale is the asking price.</div></div>
    <div class="col-md-2"><label class="form-label" for="h-currency">Currency</label><select class="form-select" id="h-currency" name="currency" required>@foreach(['TZS', 'USD'] as $code)<option value="{{ $code }}" @selected($value('currency', 'TZS') === $code)>{{ $code }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label" for="h-beds">Bedrooms</label><input class="form-control" id="h-beds" type="number" name="bedrooms" min="0" max="50" value="{{ $value('bedrooms', 1) }}" required><div class="form-text">0 for a studio.</div></div>
    <div class="col-md-2"><label class="form-label" for="h-baths">Bathrooms</label><input class="form-control" id="h-baths" type="number" name="bathrooms" min="0" max="50" value="{{ $value('bathrooms', 1) }}" required></div>
    <div class="col-md-2"><label class="form-label" for="h-parking">Parking spaces</label><input class="form-control" id="h-parking" type="number" name="parking_spaces" min="0" max="100" value="{{ $value('parking_spaces', 0) }}"></div>

    <div class="col-md-4"><label class="form-label" for="h-floor">Floor area (m²)</label><input class="form-control" id="h-floor" type="number" name="floor_area_sqm" min="0" step="0.01" value="{{ $value('floor_area_sqm') }}"></div>
    <div class="col-md-4"><label class="form-label" for="h-plot">Plot size (m²)</label><input class="form-control" id="h-plot" type="number" name="plot_area_sqm" min="0" step="0.01" value="{{ $value('plot_area_sqm') }}"></div>
    <div class="col-md-4" data-for="rent"><label class="form-label" for="h-furnishing">Furnishing (rent)</label><select class="form-select" id="h-furnishing" name="furnishing"><option value="">Not set</option>@foreach(\App\Services\HouseCatalogue::FURNISHING as $key => $label)<option value="{{ $key }}" @selected($value('furnishing') === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="col-md-4" data-for="sale"><label class="form-label" for="h-title-status">Title or ownership (sale)</label><input class="form-control" id="h-title-status" name="title_status" maxlength="80" value="{{ $value('title_status') }}" placeholder="e.g. Granted right of occupancy"></div>
    <div class="col-md-4" data-for="rent"><label class="form-label" for="h-available">Available from (rent)</label><input class="form-control" id="h-available" type="date" name="available_from" value="{{ $value('available_from') ? substr((string) $value('available_from'), 0, 10) : '' }}"></div>

    <div class="col-md-4"><label class="form-label" for="h-city">City</label><input class="form-control" id="h-city" name="city" list="h-cities" maxlength="100" value="{{ $value('city') }}" required><datalist id="h-cities">@foreach($cities as $city)<option value="{{ $city }}">@endforeach</datalist></div>
    <div class="col-md-4"><label class="form-label" for="h-area">Area or neighbourhood</label><input class="form-control" id="h-area" name="area" maxlength="150" value="{{ $value('area') }}" placeholder="e.g. Njiro"></div>
    <div class="col-md-4"><label class="form-label" for="h-address">Street or address</label><input class="form-control" id="h-address" name="address" maxlength="255" value="{{ $value('address') }}"></div>

    <div class="col-12"><label class="form-label" for="h-description">Description</label><textarea class="form-control" id="h-description" rows="5" name="description" maxlength="10000">{{ $value('description') }}</textarea></div>

    <div class="col-12">
        <div class="form-label">Features</div>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-1">
            @foreach(\App\Services\HouseCatalogue::FEATURES as $number => $feature)
                <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="features[]" value="{{ $feature }}" id="h-feature-{{ $number }}" @checked(in_array($feature, $chosen, true))><label class="form-check-label" for="h-feature-{{ $number }}">{{ $feature }}</label></div></div>
            @endforeach
        </div>
    </div>

    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="featured" value="1" id="h-featured" @checked($featured)><label class="form-check-label" for="h-featured">Featured (shown first in search results)</label></div></div>

    <div class="col-12">
        <label class="form-label" for="h-images">{{ $house ? 'Add photos' : 'Photos' }}</label>
        <input class="form-control" id="h-images" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple>
        <div class="form-text">Up to 12 photos at a time, JPG, PNG or WebP, 5 MB each. The first photo becomes the cover.</div>
    </div>
</div>
@push('scripts')
<script>
    (function () {
        var offer = document.getElementById('h-purpose');
        function show() {
            document.querySelectorAll('[data-for]').forEach(function (el) { el.hidden = el.dataset.for !== offer.value; });
        }
        offer.addEventListener('change', show);
        show();
    })();
</script>
@endpush
