@extends('layouts.admin')
@section('title', 'Houses')
@section('content')
<div class="container main">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div><div class="eyebrow mb-2">Houses</div><h1 class="page-title mb-1">Houses for rent and sale</h1><p class="muted mb-0">Add and manage the houses shown on the website.</p></div>
        <div class="d-flex align-items-center gap-2">
            @if($houses)<span class="pill">{{ number_format($houses->total()) }} houses</span>@endif
            @if($canAdd)<a class="btn btn-primary" href="{{ route('admin.houses.create') }}">Add a house</a>@endif
        </div>
    </div>

    @if(! $ready)
        <div class="alert alert-warning">The houses tables have not been created in the database yet. The Houses tab on the website shows "opening soon" until your developer runs the houses migration.</div>
    @else
        <form method="GET" action="{{ route('admin.houses.index') }}" class="card-panel p-3 mb-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-4"><label class="form-label" for="f-q">Search</label><input class="form-control" id="f-q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Title, city or area" maxlength="150"></div>
                <div class="col-md-3"><label class="form-label" for="f-purpose">Offer</label><select class="form-select" id="f-purpose" name="purpose"><option value="">All</option>@foreach(\App\Services\HouseCatalogue::PURPOSES as $key => $label)<option value="{{ $key }}" @selected(($filters['purpose'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label" for="f-status">Visibility</label><select class="form-select" id="f-status" name="status"><option value="">All</option>@foreach(\App\Services\HouseCatalogue::STATUSES as $key => $label)<option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-2 d-grid"><button class="btn btn-outline-dark" type="submit">Filter</button></div>
            </div>
        </form>

        <section class="card-panel p-2 p-lg-3">
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>ID</th><th>House</th><th>Offer</th><th>Location</th><th>Price</th><th>Visibility</th><th></th></tr></thead>
                <tbody>
                @forelse($houses as $house)
                    <tr>
                        <td>#{{ $house->id }}</td>
                        <td class="fw-bold">{{ $house->title }}@if($house->featured) <span class="pill ms-1">Featured</span>@endif<div class="small muted fw-normal">{{ $house->property_type }} · {{ (int) $house->bedrooms }} bed</div></td>
                        <td>{{ \App\Services\HouseCatalogue::PURPOSES[$house->purpose] ?? $house->purpose }}</td>
                        <td>{{ trim(implode(', ', array_filter([$house->area, $house->city]))) }}</td>
                        <td>{{ \App\Services\HouseCatalogue::money($house->price, $house->currency) }}{{ $house->purpose === 'rent' ? ' / month' : '' }}</td>
                        <td><span class="pill {{ $house->status === 'published' ? 'pill-success' : 'pill-warning' }}">{{ \App\Services\HouseCatalogue::STATUSES[$house->status] ?? $house->status }}</span></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-dark" href="{{ route('admin.houses.edit', $house->id) }}">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center py-5 muted">No houses found.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="p-3">{{ $houses->links() }}</div>
        </section>
    @endif
</div>
@endsection
