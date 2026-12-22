@extends('layouts.admin')
@section('title', ucfirst($module).' inventory')
@section('content')
<div class="container main">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div><div class="eyebrow mb-2">Managed inventory</div><h1 class="page-title mb-1">{{ ucfirst($module) }}</h1><p class="muted mb-0">Manage existing catalogue records without changing their legacy identifiers.</p></div>
        <div class="d-flex align-items-center gap-2"><span class="pill">{{ number_format($rows->total()) }} records</span><a class="btn btn-primary" href="{{ route('admin.inventory.create', $module) }}">Create listing</a></div>
    </div>
    @if($rentalsReady ?? false)
        <ul class="nav nav-pills mb-3 gap-1">
            <li class="nav-item"><a class="nav-link py-1 {{ $type === null ? 'active' : '' }}" href="{{ route('admin.inventory.index', $module) }}">All</a></li>
            <li class="nav-item"><a class="nav-link py-1 {{ $type === 'hotels' ? 'active' : '' }}" href="{{ route('admin.inventory.index', [$module, 'type' => 'hotels']) }}">Hotels</a></li>
            <li class="nav-item"><a class="nav-link py-1 {{ $type === 'vacation-rentals' ? 'active' : '' }}" href="{{ route('admin.inventory.index', [$module, 'type' => 'vacation-rentals']) }}">Vacation rentals (bnb)</a></li>
        </ul>
    @endif
    <section class="card-panel p-2 p-lg-3">
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>ID</th><th>Name</th><th>Location / details</th><th>Price / currency</th>@if($module === 'hotels')<th>Room setup</th>@endif<th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>#{{ $row->id }}</td>
                    <td class="fw-bold">{{ $row->name }}@if(isset($rentalRates[$row->id])) <span class="pill ms-1">bnb</span>@endif</td>
                    <td>{{ $row->location ?? $row->airport_code ?? $row->car_city ?? '—' }}</td>
                    <td>
                        @if($module === 'cars') {{ $row->price }} {{ $row->currency }}
                        @elseif($module === 'tours') {{ $row->tour_adult_price }} {{ $row->currency }}
                        @elseif(isset($rentalRates[$row->id])) {{ $row->currency }} {{ rtrim(rtrim(number_format((float) $rentalRates[$row->id], 2, '.', ''), '0'), '.') }} / night
                        @else {{ $row->currency }} @endif
                    </td>
                    @if($module === 'hotels')
                        <td>
                            @if(isset($rentalRates[$row->id]))
                                <span class="pill">Vacation rental</span>
                            @else
                                <span class="pill {{ (int) ($roomCounts[$row->id] ?? 0) > 0 ? 'pill-success' : 'pill-warning' }}">{{ (int) ($roomCounts[$row->id] ?? 0) > 0 ? ($roomCounts[$row->id].' room types') : 'Add room details' }}</span>
                            @endif
                        </td>
                    @endif
                    <td><span class="pill {{ (string) $row->status === '1' ? 'pill-success' : 'pill-warning' }}">{{ (string) $row->status === '1' ? 'Published' : 'Hidden' }}</span></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-dark" href="{{ route('admin.inventory.edit', [$module, $row->id]) }}">Manage</a></td>
                </tr>
            @empty
                <tr><td colspan="{{ $module === 'hotels' ? 7 : 6 }}" class="text-center py-5 muted">No inventory records found.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="p-3">{{ $rows->links() }}</div>
    </section>
</div>
@endsection
