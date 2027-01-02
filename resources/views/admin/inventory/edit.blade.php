@extends('layouts.admin')
@section('title', 'Manage '.rtrim($module, 's'))

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const select = document.getElementById('accommodation-type');
    const wrap = document.getElementById('custom-accommodation-type-wrap');
    const input = document.getElementById('custom-accommodation-type');
    if (!select || !wrap || !input) return;
    const syncCustomType = () => {
        const show = select.value === 'Other';
        wrap.hidden = !show;
        input.required = show;
        if (!show) input.value = '';
    };
    select.addEventListener('change', syncCustomType);
    syncCustomType();
});
</script>
@endpush

@section('content')
<div class="container main">
    <div class="mb-4"><a href="{{ route('admin.inventory.index', $module) }}" class="small fw-semibold">← Back to {{ $module }}</a><div class="eyebrow mt-3 mb-2">Inventory record #{{ $item->id }}</div><h1 class="page-title mb-1">{{ $item->name }}</h1><p class="muted mb-0">Update this legacy record in place. Its ID and existing booking references remain unchanged.</p></div>
    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.inventory.update', [$module, $item->id]) }}" class="card-panel p-3 p-lg-4">
        @csrf @method('PUT')
        <h2 class="h5 fw-bold mb-3">Catalogue details</h2>
        <div class="row g-3">
            <div class="col-md-8"><label class="form-label">Name</label><input class="form-control" name="name" maxlength="250" value="{{ old('name', $item->name) }}" required></div>
            @if($module === 'tours')
        <section class="card-panel p-3 p-lg-4 mt-4">
            <h2 class="h5 fw-bold">Tour itinerary</h2><p class="small muted">Existing itinerary entries are preserved. Add new entries below; they will appear in the customer-facing tour details.</p>
            <ol class="mb-4">@forelse(DB::table('tours_itinerary')->where('tour_id',$item->id)->orderBy('id')->pluck('itinerary') as $entry)<li class="mb-2">{{ strip_tags($entry) }}</li>@empty<li class="muted">No itinerary entries yet.</li>@endforelse</ol>
            <form method="POST" action="{{ route('admin.inventory.tours.itinerary.store',$item->id) }}">
                @csrf
                <label class="form-label">Add itinerary entry</label><textarea class="form-control mb-3" rows="3" name="itinerary" maxlength="10000" required></textarea>
                <div class="text-end"><button class="btn btn-primary">Add itinerary entry</button></div>
            </form>
        </section>
    @endif

    @if($module === 'hotels')
                <div class="col-md-4"><label class="form-label">Stars</label><select class="form-select" name="stars"><option value="">Not set</option>@for($n=1;$n<=7;$n++)<option value="{{ $n }}" @selected((string)$item->stars===(string)$n)>{{ $n }} stars</option>@endfor</select></div>
                @php
                    $savedAccommodationType = old('accommodation_type', $item->accommodation_type ?? 'Hotel');
                    $isCustomAccommodationType = !in_array($savedAccommodationType, $accommodationTypes, true);
                    $selectedAccommodationType = $isCustomAccommodationType ? 'Other' : $savedAccommodationType;
                @endphp
                <div class="col-md-6">
                    <label class="form-label" for="accommodation-type">Type of accommodation</label>
                    <select class="form-select" id="accommodation-type" name="accommodation_type" required>
                        @foreach($accommodationTypes as $type)
                            <option value="{{ $type }}" @selected($selectedAccommodationType === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">You can change the accommodation type at any time. Select Other for a custom type.</div>
                </div>
                <div class="col-md-6" id="custom-accommodation-type-wrap" @if($selectedAccommodationType !== 'Other') hidden @endif>
                    <label class="form-label" for="custom-accommodation-type">Custom accommodation type</label>
                    <input class="form-control" id="custom-accommodation-type" name="custom_accommodation_type" value="{{ old('custom_accommodation_type', $isCustomAccommodationType ? $savedAccommodationType : '') }}" maxlength="100" placeholder="Enter accommodation type" @if($selectedAccommodationType === 'Other') required @endif>
                </div>
                <div class="col-md-6"><label class="form-label">City / destination</label><input class="form-control" name="location" value="{{ old('location',$item->location) }}"></div>
                <div class="col-md-6"><label class="form-label">Address</label><input class="form-control" name="address" value="{{ old('address',$item->address) }}"></div>
                <div class="col-md-4"><label class="form-label">Phone</label><input class="form-control" name="hotel_phone" value="{{ old('hotel_phone',$item->hotel_phone) }}"></div>
                <div class="col-md-4"><label class="form-label">Email</label><input class="form-control" type="email" name="hotel_email" value="{{ old('hotel_email',$item->hotel_email) }}"></div>
                <div class="col-md-4"><label class="form-label">Website</label><input class="form-control" name="hotel_website" value="{{ old('hotel_website',$item->hotel_website) }}"></div>
                <div class="col-md-4"><label class="form-label">Currency</label><select class="form-select" name="currency" required>@foreach($currencies as $currency)<option @selected($item->currency===$currency)>{{ $currency }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label">Check-in</label><input class="form-control" type="time" name="checkin" value="{{ $item->checkin }}"></div>
                <div class="col-md-4"><label class="form-label">Check-out</label><input class="form-control" type="time" name="checkout" value="{{ $item->checkout }}"></div>
            @elseif($module === 'tours')
                <div class="col-md-6"><label class="form-label">Destination / location</label><input class="form-control" name="location" value="{{ old('location',$item->location) }}"></div>
                <div class="col-md-6"><label class="form-label">Tour type</label><select class="form-select" name="tour_type"><option value="">Not set</option>@foreach($types as $type)<option value="{{ $type->id }}" @selected((string)$item->tour_type===(string)$type->id)>{{ $type->name }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label">Currency</label><select class="form-select" name="currency">@foreach($currencies as $currency)<option @selected($item->currency===$currency)>{{ $currency }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label">Days</label><input class="form-control" type="number" min="0" max="255" name="tour_days" value="{{ $item->tour_days }}"></div>
                <div class="col-md-4"><label class="form-label">Nights</label><input class="form-control" type="number" min="0" max="255" name="tour_nights" value="{{ $item->tour_nights }}"></div>
                <div class="col-md-4"><label class="form-label">Hours</label><input class="form-control" type="number" min="0" max="255" name="tour_hours" value="{{ $item->tour_hours }}"></div>
                <div class="col-md-4"><label class="form-label">Maximum adults</label><input class="form-control" type="number" min="1" max="100" name="tour_max_adults" value="{{ $item->tour_max_adults }}" required></div>
                <div class="col-md-4"><label class="form-label">Maximum children</label><input class="form-control" type="number" min="0" max="100" name="tour_max_child" value="{{ $item->tour_max_child }}" required></div>
                <div class="col-md-4"><label class="form-label">Maximum infants</label><input class="form-control" type="number" min="0" max="100" name="tour_max_infant" value="{{ $item->tour_max_infant }}" required></div>
                <div class="col-md-4"><label class="form-label">Adult price</label><input class="form-control" type="number" step="0.01" min="0" name="tour_adult_price" value="{{ $item->tour_adult_price }}" required></div>
                <div class="col-md-4"><label class="form-label">Child price</label><input class="form-control" type="number" step="0.01" min="0" name="tour_child_price" value="{{ $item->tour_child_price }}" required></div>
                <div class="col-md-4"><label class="form-label">Infant price</label><input class="form-control" type="number" step="0.01" min="0" name="tour_infant_price" value="{{ $item->tour_infant_price }}" required></div>
            @else
                <div class="col-md-4"><label class="form-label">Airport code</label><input class="form-control" name="airport_code" value="{{ $item->airport_code }}"></div>
                <div class="col-md-4"><label class="form-label">Passengers</label><input class="form-control" type="number" min="1" max="99" name="car_passengers" value="{{ $item->car_passengers }}"></div>
                <div class="col-md-4"><label class="form-label">Doors</label><input class="form-control" type="number" min="1" max="20" name="car_doors" value="{{ $item->car_doors }}"></div>
                <div class="col-md-4"><label class="form-label">Transmission</label><input class="form-control" name="car_transmission" value="{{ $item->car_transmission }}"></div>
                <div class="col-md-4"><label class="form-label">Baggage</label><input class="form-control" name="car_baggage" value="{{ $item->car_baggage }}"></div>
                <div class="col-md-4"><label class="form-label">Catalogue price</label><input class="form-control" type="number" min="0" name="price" value="{{ $item->price }}" required><div class="form-text">Preserves the existing catalogue price basis; no per-day assumption is applied.</div></div>
                <div class="col-md-4"><label class="form-label">Currency</label><select class="form-select" name="currency" required>@foreach($currencies as $currency)<option @selected($item->currency===$currency)>{{ $currency }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label">Address</label><input class="form-control" name="car_address" value="{{ $item->car_address }}"></div>
                <div class="col-md-4"><label class="form-label">City</label><input class="form-control" name="car_city" value="{{ $item->car_city }}"></div>
                <div class="col-md-4"><label class="form-label">Country</label><input class="form-control" name="car_country" value="{{ $item->car_country }}"></div>
            @endif
            @if($module === 'hotels')
                <div class="col-12"><label class="form-label">Property description</label><textarea class="form-control" rows="4" name="desc">{{ old('desc',$item->desc) }}</textarea></div>
                <div class="col-12"><label class="form-label">Property policy</label><textarea class="form-control" rows="3" name="policy">{{ old('policy',$item->policy) }}</textarea></div>
                <div class="col-12"><label class="form-label">Cancellation policy</label><textarea class="form-control" rows="3" name="cancellation">{{ old('cancellation',$item->cancellation) }}</textarea></div>
            @elseif($module === 'tours')
                <div class="col-12"><label class="form-label">Tour description</label><textarea class="form-control" rows="5" name="desc">{{ old('desc',$item->desc) }}</textarea></div>
                <div class="col-12"><label class="form-label">Tour policy</label><textarea class="form-control" rows="3" name="policy">{{ old('policy',$item->policy) }}</textarea></div>
            @else
                <div class="col-12"><label class="form-label">Vehicle description</label><textarea class="form-control" rows="4" name="desc">{{ old('desc',$item->desc) }}</textarea></div>
                <div class="col-12"><label class="form-label">Vehicle policy</label><textarea class="form-control" rows="3" name="policy">{{ old('policy',$item->policy) }}</textarea></div>
            @endif
            <div class="col-md-6"><label class="form-label">Replace main image (optional)</label><input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp"><div class="form-text">Existing legacy images are retained unless replaced with a newly uploaded file.</div></div>
            <div class="col-md-4"><label class="form-label">Catalogue status</label><select class="form-select" name="status" required><option value="1" @selected((string)$item->status==='1')>Published</option><option value="0" @selected((string)$item->status==='0')>Hidden</option></select></div>
            <div class="col-md-4"><label class="form-label">Featured</label><select class="form-select" name="featured" required><option value="0" @selected((string)$item->featured==='0')>No</option><option value="1" @selected((string)$item->featured==='1')>Yes</option></select></div>
            @if($module !== 'hotels')
                @if($module === 'tours')
                    <div class="col-md-4"><label class="form-label">Tour availability</label><select class="form-select" name="tour_status"><option value="Yes" @selected($item->tour_status==='Yes')>Available</option><option value="No" @selected($item->tour_status==='No')>Unavailable</option></select></div>
                @else
                    <div class="col-md-4"><label class="form-label">Vehicle availability</label><select class="form-select" name="car_status"><option value="Yes" @selected($item->car_status==='Yes')>Available</option><option value="No" @selected($item->car_status==='No')>Unavailable</option></select></div>
                @endif
            @endif
        </div>
        <div class="d-flex justify-content-end mt-4"><button class="btn btn-primary px-4" type="submit">Save changes</button></div>
    </form>

    @if($module === 'hotels' && empty($rental))
        <section class="card-panel p-3 p-lg-4 mt-4">
            <h2 class="h5 fw-bold">Managed room inventory</h2>
            @if($roomEditorReady ?? false)
                @include('admin.inventory.partials.room-editor')
            @endif
            <details class="border-top pt-3 mt-2" @if(! ($roomEditorReady ?? false) || $rooms->isNotEmpty()) open @endif>
            <summary class="fw-semibold">Night-by-night managed rooms (priced from rack-rate contracts)</summary>
            <p class="small muted mt-2">Only room categories explicitly marked as managed inventory appear here. Existing PHPTravel room records remain untouched.</p>
            @forelse($rooms as $room)
                <form method="POST" action="{{ route('admin.inventory.rooms.update', [$item->id,$room->id]) }}" class="row g-2 align-items-end border-top py-3">
                    @csrf @method('PUT')
                    <div class="col-md-5"><label class="form-label">Room category</label><select class="form-select" name="room_type_id">@foreach($roomTypes as $type)<option value="{{ $type->id }}" @selected($room->room_type_id==$type->id)>{{ $type->name }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">Physical rooms</label><input class="form-control" type="number" min="0" max="127" name="room_quantity" value="{{ $room->room_quantity }}"></div>
                    <div class="col-md-2"><label class="form-label">Status</label><select class="form-select" name="status"><option value="1" @selected($room->status==='1')>Active</option><option value="0" @selected($room->status==='0')>Hidden</option></select></div>
                    <div class="col-12"><label class="form-label">Room description</label><textarea class="form-control" name="description" rows="2" placeholder="Describe this room for guests">{{ $room->content->description ?? '' }}</textarea></div>
                    <div class="col-12"><label class="form-label">Room amenities</label><div class="row g-2">@foreach($roomAmenityOptions as $amenity)<div class="col-md-3"><label class="form-check"><input class="form-check-input" type="checkbox" name="amenities[]" value="{{ $amenity->id }}" @checked(in_array((int)$amenity->id, $room->amenity_ids, true))> <span class="form-check-label">{{ $amenity->name }}</span></label></div>@endforeach</div><div class="row g-2 mt-2"><div class="col-md-8"><input class="form-control form-control-sm" name="new_amenities[]" placeholder="Add a room amenity (e.g. Balcony, Sea view)"></div><div class="col-md-4 small muted align-self-center">New amenities are added to the reusable room amenity list.</div></div></div>
                    <div class="col-md-2"><button class="btn btn-outline-dark w-100">Save room</button></div>
                </form>
                <div class="border rounded-3 p-3 mb-3">
                    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.inventory.rooms.images.store', [$item->id, $room->id]) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-9"><label class="form-label small">Room photos (up to 12 per upload)</label><input class="form-control form-control-sm" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required></div>
                        <div class="col-md-3"><button class="btn btn-sm btn-primary w-100">Upload photos</button></div>
                    </form>
                    @if($room->photos->isNotEmpty())
                        <div class="row g-2 mt-2">@foreach($room->photos as $photo)
                            <div class="col-4 col-md-2"><img src="{{ asset('storage/'.$photo->img) }}" alt="{{ $room->room_name }}" class="img-fluid rounded border" style="height:90px;width:100%;object-fit:cover">
                                <form method="POST" action="{{ route('admin.inventory.rooms.images.destroy', [$item->id, $room->id, $photo->id]) }}" class="mt-1" onsubmit="return confirm('Remove this room photo?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger w-100">Remove</button></form>
                            </div>
                        @endforeach</div>
                    @else <p class="small muted mt-2 mb-0">No room photos uploaded yet.</p> @endif
                </div>
                <form method="POST" action="{{ route('admin.inventory.rooms.blocked-dates.store', [$item->id, $room->id]) }}" class="row g-2 align-items-end mb-3 ps-2">
                    @csrf
                    <div class="col-md-3"><label class="form-label small">Block from</label><input class="form-control form-control-sm" type="date" name="from_date" min="{{ now()->toDateString() }}" required></div>
                    <div class="col-md-3"><label class="form-label small">Through (inclusive)</label><input class="form-control form-control-sm" type="date" name="to_date" min="{{ now()->toDateString() }}" required></div>
                    <div class="col-md-4"><label class="form-label small">Reason</label><input class="form-control form-control-sm" name="reason" maxlength="255" placeholder="Maintenance / owner use"></div>
                    <div class="col-md-2"><button class="btn btn-sm btn-outline-dark w-100">Block dates</button></div>
                </form>
                <div class="d-flex flex-wrap gap-2 mb-3 ps-2">
                    @foreach($blockedDates->where('room_id', $room->id) as $blocked)
                        <form method="POST" action="{{ route('admin.inventory.rooms.blocked-dates.destroy', [$item->id, $room->id, $blocked->id]) }}" class="d-inline-flex align-items-center gap-1 border rounded px-2 py-1">
                            @csrf @method('DELETE')<span class="small">{{ $blocked->blocked_date }}{{ $blocked->reason ? ' · '.$blocked->reason : '' }}</span><button class="btn btn-sm btn-link text-danger p-0" aria-label="Unblock date">×</button>
                        </form>
                    @endforeach
                </div>
            @empty <p class="muted small mb-0">No managed room categories are set up for this property.</p> @endforelse
            <form method="POST" action="{{ route('admin.inventory.rooms.store',$item->id) }}" class="row g-2 align-items-end border-top pt-3 mt-2">
                @csrf
                <div class="col-md-5"><label class="form-label">Add room category</label><select class="form-select" name="room_type_id" required><option value="">Choose category</option>@foreach($roomTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label">Physical rooms</label><input class="form-control" type="number" min="0" max="127" name="room_quantity" value="1" required></div>
                <div class="col-md-2"><label class="form-label">Status</label><select class="form-select" name="status"><option value="1">Active</option><option value="0">Hidden</option></select></div>
                <div class="col-12"><label class="form-label">Room description</label><textarea class="form-control" name="description" rows="2" placeholder="Describe this room for guests"></textarea></div>
                <div class="col-12"><label class="form-label">Room amenities</label><div class="row g-2">@foreach($roomAmenityOptions as $amenity)<div class="col-md-3"><label class="form-check"><input class="form-check-input" type="checkbox" name="amenities[]" value="{{ $amenity->id }}"> <span class="form-check-label">{{ $amenity->name }}</span></label></div>@endforeach</div><div class="mt-2"><input class="form-control form-control-sm" name="new_amenities[]" placeholder="Add a new amenity (e.g. Balcony, Sea view)"></div></div>
                <div class="col-md-2"><button class="btn btn-primary w-100">Add room</button></div>
            </form>
            </details>
        </section>
        <section class="card-panel p-3 p-lg-4 mt-4">
            <h2 class="h5 fw-bold">Rack-rate contracts</h2>
            @if($roomEditorReady ?? false)
                @include('admin.inventory.partials.rate-sheets')
            @endif
            <details class="border-top pt-3" @if(! ($roomEditorReady ?? false) || $contracts->isNotEmpty() || $rates->isNotEmpty()) open @endif>
            <summary class="fw-semibold">Per-person contract lines (used to price the night-by-night managed rooms)</summary>
            <p class="small muted mt-2">Add seasonal rate lines to an existing active contract. Contract dates and rate labels must cover the stay dates used by the quote engine.</p>
            <div class="border rounded-3 p-3 mb-4">
                <h3 class="h6 fw-bold">Create a rate contract</h3>
                <p class="small muted">Create a supplier contract first, then add its seasonal rate lines below. Only active contracts can supply live quotes.</p>
                <form method="POST" action="{{ route('admin.inventory.contracts.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-4"><label class="form-label">Contract name</label><input class="form-control" name="contract_name" maxlength="190" required></div>
                    <div class="col-md-3"><label class="form-label">Supplier</label><input class="form-control" name="supplier_name" maxlength="255" required></div>
                    <div class="col-md-2"><label class="form-label">Year</label><input class="form-control" type="number" name="contract_year" min="2000" max="2100" value="{{ now()->year }}" required></div>
                    <div class="col-md-3"><label class="form-label">Currency</label><select class="form-select" name="currency" required>@foreach($currencies as $currency)<option>{{ $currency }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">Meal plan</label><input class="form-control" name="meal_plan" placeholder="Bed & breakfast"></div>
                    <div class="col-md-3"><label class="form-label">Contract status</label><select class="form-select" name="status"><option value="draft">Draft</option><option value="active">Active</option><option value="expired">Expired</option></select></div>
                    <div class="col-md-3"><label class="form-label">Taxes included?</label><select class="form-select" name="taxes_included"><option value="0">No</option><option value="1">Yes</option></select></div>
                    <div class="col-md-3"><label class="form-label">Supplier email</label><input class="form-control" type="email" name="supplier_email"></div>
                    <div class="col-md-3"><label class="form-label">Supplier phone</label><input class="form-control" name="supplier_phone"></div>
                    <div class="col-md-3"><label class="form-label">Check-in time</label><input class="form-control" type="time" name="checkin_time"></div>
                    <div class="col-md-3"><label class="form-label">Check-out time</label><input class="form-control" type="time" name="checkout_time"></div>
                    <div class="col-md-3"><label class="form-label">Source document</label><input class="form-control" name="source_document"></div>
                    <div class="col-12 text-end"><button class="btn btn-outline-dark">Create contract</button></div>
                </form>
            </div>
            <div class="table-responsive mb-4"><table class="table align-middle mb-0"><thead><tr><th>Contract</th><th>Supplier</th><th>Year</th><th>Currency</th><th>Status</th><th>Update</th></tr></thead><tbody>
            @forelse($contracts as $contract)<tr><td>{{ $contract->contract_name }}</td><td>{{ $contract->supplier_name }}</td><td>{{ $contract->contract_year }}</td><td>{{ $contract->currency }}</td><td><span class="pill {{ $contract->status === 'active' ? 'pill-success' : 'pill-warning' }}">{{ ucfirst($contract->status) }}</span></td><td><form method="POST" action="{{ route('admin.inventory.contracts.update',$contract->id) }}" class="d-flex gap-2">@csrf @method('PUT')<select class="form-select form-select-sm" name="status"><option value="draft" @selected($contract->status==='draft')>Draft</option><option value="active" @selected($contract->status==='active')>Active</option><option value="expired" @selected($contract->status==='expired')>Expired</option></select><button class="btn btn-sm btn-outline-dark">Save</button></form></td></tr>
            @empty<tr><td colspan="6" class="muted text-center py-3">No contracts created yet.</td></tr>@endforelse
            </tbody></table></div>
            <form method="POST" action="{{ route('admin.inventory.rates.store',$item->id) }}" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-4"><label class="form-label">Active contract</label><select class="form-select" name="contract_id" required><option value="">Select contract</option>@foreach($activeContracts as $contract)<option value="{{ $contract->id }}">{{ $contract->contract_name }} ({{ $contract->contract_year }})</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label">Season</label><input class="form-control" name="season_name" placeholder="High season" required></div>
                <div class="col-md-3"><label class="form-label">Period label</label><input class="form-control" name="period_label" placeholder="01 Jan - 31 Dec" pattern="[0-9]{1,2} [A-Za-z]{3} - [0-9]{1,2} [A-Za-z]{3}" required></div>
                <div class="col-md-2"><label class="form-label">Rate type</label><select class="form-select" name="rate_label"><option>Single room</option><option>Double sharing</option><option>Third person sharing</option></select></div>
                <div class="col-md-3"><label class="form-label">Rate amount</label><input class="form-control" type="number" min="0" step="0.01" name="rate_amount" required></div>
                <div class="col-md-3"><label class="form-label">Currency</label><select class="form-select" name="currency" required>@foreach($currencies as $currency)<option>{{ $currency }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label">Rate unit</label><input class="form-control" name="rate_unit" value="Per person per night" required></div>
                <div class="col-md-3"><label class="form-label">Notes</label><input class="form-control" name="notes"></div>
                <div class="col-12 text-end"><button class="btn btn-primary">Add rate line</button></div>
            </form>
            <div class="table-responsive mt-4"><table class="table align-middle mb-0"><thead><tr><th>Contract</th><th>Season / period</th><th>Rate type</th><th>Amount</th><th>Currency / unit</th><th>Save</th></tr></thead><tbody>
            @forelse($rates as $rate)<tr>
                <td>{{ $rate->contract_name }}<div class="small muted">{{ $rate->contract_year }} · {{ $rate->contract_status }}</div></td>
                <td colspan="4"><form method="POST" action="{{ route('admin.inventory.rates.update',[$item->id,$rate->id]) }}" id="rate-form-{{ $rate->id }}" class="row g-2">@csrf @method('PUT')
                    <div class="col-md-3"><input class="form-control form-control-sm" name="season_name" value="{{ $rate->season_name }}" required></div>
                    <div class="col-md-3"><input class="form-control form-control-sm" name="period_label" value="{{ $rate->period_label }}" pattern="[0-9]{1,2} [A-Za-z]{3} - [0-9]{1,2} [A-Za-z]{3}" required></div>
                    <div class="col-md-3"><select class="form-select form-select-sm" name="rate_label">@foreach(['Single room','Double sharing','Third person sharing'] as $label)<option @selected($rate->rate_label===$label)>{{ $label }}</option>@endforeach</select></div>
                    <div class="col-md-3"><input class="form-control form-control-sm" type="number" min="0" step="0.01" name="rate_amount" value="{{ $rate->rate_amount }}" required></div>
                    <div class="col-md-4"><input class="form-control form-control-sm" name="currency" value="{{ $rate->currency }}" maxlength="3" required></div>
                    <div class="col-md-4"><input class="form-control form-control-sm" name="rate_unit" value="{{ $rate->rate_unit }}" required></div>
                    <div class="col-md-4"><input class="form-control form-control-sm" name="notes" value="{{ $rate->notes }}"></div>
                </form></td><td><button form="rate-form-{{ $rate->id }}" class="btn btn-sm btn-outline-dark">Save</button></td>
            </tr>
            @empty<tr><td colspan="6" class="muted text-center py-3">No rack-rate lines configured.</td></tr>@endforelse
            </tbody></table></div>
            </details>
        </section>
    @endif

    @if($module === 'hotels' && ($rentalsReady ?? false))
        @include('admin.inventory.partials.vacation-rental')
    @endif

    @if($module === 'hotels' && ! empty($roomCategories) && $roomCategories->isNotEmpty())
        @include('admin.inventory.partials.room-category-photos')
    @endif

    @if($module === 'hotels' && ($availabilityReady ?? false))
        @include('admin.inventory.partials.availability-feeds')
    @endif

    @if($module === 'hotels')
        <section class="card-panel p-3 p-lg-4 mt-4">
            <h2 class="h5 fw-bold">Property amenities</h2>
            <form method="POST" action="{{ route('admin.inventory.hotels.amenities.update', $item->id) }}">
                @csrf @method('PUT')
                <div class="row g-2 mb-3">
                    @forelse($amenities as $amenity)
                        <div class="col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="amenities[]" value="{{ $amenity->id }}" @checked(in_array((int)$amenity->id, $selectedAmenities, true))> <span class="form-check-label">{{ $amenity->name }}</span></label></div>
                    @empty <p class="muted">No hotel amenities are configured in the legacy settings catalogue.</p> @endforelse
                </div>
                <div class="text-end"><button class="btn btn-primary">Save amenities</button></div>
            </form>
        </section>
    @elseif($module === 'tours')
        <section class="card-panel p-3 p-lg-4 mt-4">
            <h2 class="h5 fw-bold">Tour inclusions and exclusions</h2>
            <form method="POST" action="{{ route('admin.inventory.tours.lists.update', $item->id) }}">
                @csrf @method('PUT')
                <div class="row g-3">
                    <div class="col-md-6"><h3 class="h6 fw-semibold">Included</h3>
                        @foreach($inclusionOptions as $option)<label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="inclusions[]" value="{{ $option->inclusions_id }}" @checked(in_array((int)$option->inclusions_id, $selectedInclusions, true))> <span class="form-check-label">{{ $option->name }}</span></label>@endforeach
                        <label class="form-label mt-2">Add a new inclusion</label><input class="form-control" name="new_inclusion" maxlength="255" placeholder="e.g. Park fees">
                    </div>
                    <div class="col-md-6"><h3 class="h6 fw-semibold">Not included</h3>
                        @foreach($exclusionOptions as $option)<label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="exclusions[]" value="{{ $option->exclusions_id }}" @checked(in_array((int)$option->exclusions_id, $selectedExclusions, true))> <span class="form-check-label">{{ $option->name }}</span></label>@endforeach
                        <label class="form-label mt-2">Add a new exclusion</label><input class="form-control" name="new_exclusion" maxlength="255" placeholder="e.g. International flights">
                    </div>
                </div>
                <div class="text-end mt-3"><button class="btn btn-primary">Save inclusions and exclusions</button></div>
            </form>
        </section>
    @endif

    <section class="card-panel p-3 p-lg-4 mt-4">
        <h2 class="h5 fw-bold">Image gallery</h2>
        <p class="small muted">Upload up to 12 images per submission. The main listing image remains separate. Existing legacy gallery records are retained.</p>
        <form method="POST" enctype="multipart/form-data" action="{{ route('admin.inventory.gallery.store', [$module, $item->id]) }}" class="row g-3 align-items-end mb-4">
            @csrf
            <div class="col-md-9"><label class="form-label">Choose gallery images</label><input class="form-control" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required></div>
            <div class="col-md-3"><button class="btn btn-primary w-100">Upload images</button></div>
        </form>
        <div class="row g-3">
            @forelse($gallery as $image)
                <div class="col-6 col-md-3">
                    <img class="img-fluid rounded border" style="width:100%;height:150px;object-fit:cover" src="{{ str_starts_with((string)$image->img, 'inventory/') ? \Illuminate\Support\Facades\Storage::disk('public')->url($image->img) : asset('uploads/'.$image->img) }}" alt="Gallery image">
                    <form method="POST" action="{{ route('admin.inventory.gallery.destroy', [$module, $item->id, $image->id]) }}" class="mt-2" onsubmit="return confirm('Remove this gallery image?')">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger w-100">Remove image</button>
                    </form>
                </div>
            @empty <p class="muted">No gallery images uploaded.</p> @endforelse
        </div>
    </section>

    @if($module === 'hotels' && !empty($profitCalculator))
        <section class="card-panel p-3 p-lg-4 mt-4" id="profit-calculator">
            <h2 class="h5 fw-bold">Room profit calculator</h2>
            <p class="small muted mb-3">Current-season rates for every room category. Selling price is calculated as STO rate + the markup entered for that room category. The markup is added to each rate unit (per room or per person, according to the room's pricing basis).</p>
            <form method="POST" action="{{ route('admin.inventory.profit-markups.update', $item->id) }}">
                @csrf
                @method('PUT')
                @foreach($profitCalculator as $category)
                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <h3 class="h6 fw-bold mb-1">{{ $category['name'] }}</h3>
                                <div class="small muted">
                                    Current season: {{ $category['season'] ?: 'Not configured' }}
                                    @if($category['opens']) · Next season opens {{ $category['opens'] }} @endif
                                    · {{ $category['currency'] }} · {{ $category['pricing_basis'] === 'per_person' ? 'Priced per person' : 'Priced per room' }}
                                </div>
                            </div>
                            <div style="min-width:220px">
                                <label class="form-label fw-semibold" for="category-markup-{{ $category['id'] }}">Markup added to STO</label>
                                <div class="input-group">
                                    <span class="input-group-text">{{ $category['currency'] }}</span>
                                    <input class="form-control" id="category-markup-{{ $category['id'] }}" type="number" name="markup[{{ $category['id'] }}]" min="0" max="9999999.99" step="0.01" value="{{ old('markup.'.$category['id'], number_format($category['markup'], 2, '.', '')) }}" required>
                                </div>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr>
                                    <th>Occupancy</th><th>Meal plan</th>
                                    <th class="text-end">STO rate</th><th class="text-end">Rack rate</th>
                                    <th class="text-end">Rack − STO</th><th class="text-end">Selling rate</th>
                                </tr></thead>
                                <tbody>
                                    @forelse($category['rows'] as $rate)
                                        <tr>
                                            <td>{{ $rate['occupancy'] }}</td>
                                            <td>{{ $rate['board'] }}</td>
                                            <td class="text-end">{{ $rate['sto'] === null ? '—' : number_format($rate['sto'], 2) }}</td>
                                            <td class="text-end">{{ $rate['rack'] === null ? '—' : number_format($rate['rack'], 2) }}</td>
                                            <td class="text-end">{{ $rate['difference'] === null ? '—' : number_format($rate['difference'], 2) }}</td>
                                            <td class="text-end fw-semibold">{{ $rate['sto'] === null ? '—' : number_format($rate['sto'] + $category['markup'], 2) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="text-center muted py-3">No current-season rates found for this room category.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if(!$category['has_sto'])
                            <p class="small text-warning mt-2 mb-0">STO rates have not been uploaded for this category and season. Upload its STO rate sheet before using the calculator price.</p>
                        @endif
                    </div>
                @endforeach
                <div class="text-end"><button class="btn btn-primary">Save markups and update selling prices</button></div>
            </form>
        </section>
    @endif

    <section class="card-panel p-3 p-lg-4 mt-4">
        <h2 class="h5 fw-bold">Translations</h2>
        <p class="small muted">Translations are stored per enabled language. The storefront can display a translation with a matching two-letter language code, for example <code>?lang=sw</code>.</p>
        @forelse($languages as $language)
            @php($translation = $translations->firstWhere('language_id', $language->id))
            <form method="POST" action="{{ route('admin.inventory.translations.store', [$module, $item->id]) }}" class="border-top py-3">
                @csrf
                <input type="hidden" name="language_id" value="{{ $language->id }}">
                <h3 class="h6 fw-semibold">{{ $language->name }} ({{ $language->language_code }}) @if($language->default === '1')<span class="pill">Default</span>@endif</h3>
                <div class="row g-2">
                    <div class="col-12"><label class="form-label">Translated name</label><input class="form-control" name="name" maxlength="255" value="{{ $translation->name ?? '' }}"></div>
                    <div class="col-md-6"><label class="form-label">Translated description</label><textarea class="form-control" name="desc" rows="3">{{ $translation->desc ?? '' }}</textarea></div>
                    <div class="col-md-6"><label class="form-label">Translated policy</label><textarea class="form-control" name="policy" rows="3">{{ $translation->policy ?? '' }}</textarea></div>
                </div>
                <div class="text-end mt-2"><button class="btn btn-outline-dark btn-sm">Save {{ $language->name }}</button></div>
            </form>
        @empty <p class="muted">No enabled languages are configured.</p> @endforelse
    </section>

</div>
@endsection
