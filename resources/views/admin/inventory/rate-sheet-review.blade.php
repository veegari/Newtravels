@extends('layouts.admin')
@section('title', 'Check rate sheet')
@section('content')
@php($isSto = $plan['type'] === 'sto')
@php($back = route('admin.inventory.edit', ['hotels', $item->id]).'#rate-sheets')
<div class="container main">
    <div class="mb-4">
        <a href="{{ $back }}" class="small fw-semibold">← Back to {{ $item->name }}</a>
        <div class="eyebrow mt-3 mb-2">Nothing is saved yet</div>
        <h1 class="page-title mb-1">Check the {{ $isSto ? 'STO' : 'rack' }} rates</h1>
        <p class="muted mb-0">{{ $item->name }} · file "{{ $file }}" · prices in {{ $plan['currency'] }}</p>
    </div>

    @if($isSto)
        <div class="alert alert-info">STO rates are for staff only. They are saved apart from the rates the hotel page reads and are never shown on the website.</div>
    @endif

    @if($plan['errors'] !== [])
        <section class="card-panel p-3 p-lg-4 border border-danger-subtle">
            <h2 class="h5 fw-bold text-danger">The file cannot be saved yet</h2>
            <p class="small muted">Correct these in the spreadsheet, then upload it again. Nothing was changed.</p>
            <ul class="mb-3">@foreach($plan['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
            <a class="btn btn-outline-dark" href="{{ $back }}">Back to upload</a>
        </section>
    @else
        @php($totals = $plan['totals'])
        @php($added = collect($plan['rooms'])->where('action', 'create')->count())
        @php($updated = collect($plan['rooms'])->where('action', 'update')->count())
        <section class="card-panel p-3 p-lg-4 mb-3">
            <h2 class="h5 fw-bold">What will be saved</h2>
            <div class="d-flex flex-wrap gap-2 mb-2">
                @if($added)<span class="pill pill-success">{{ $added }} {{ $added === 1 ? 'room' : 'rooms' }} added</span>@endif
                <span class="pill">{{ $updated }} {{ $updated === 1 ? 'room' : 'rooms' }} {{ $isSto ? 'with STO rates saved' : 'updated' }}</span>
                @if($totals['new'])<span class="pill pill-success">{{ $totals['new'] }} new {{ $totals['new'] === 1 ? 'price' : 'prices' }}</span>@endif
                @if($totals['changed'])<span class="pill pill-warning">{{ $totals['changed'] }} changed</span>@endif
                @if($totals['removed'])<span class="pill pill-warning">{{ $totals['removed'] }} removed</span>@endif
                <span class="pill">{{ $totals['same'] }} unchanged</span>
            </div>
            @if($plan['warnings'] !== [])
                <div class="alert alert-warning mt-3 mb-0">
                    <div class="fw-semibold mb-1">Please look at these. They do not stop the upload.</div>
                    <ul class="mb-0">@foreach($plan['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
                </div>
            @endif
            @if($plan['untouched'] !== [])
                <p class="small muted mt-3 mb-0">Not in this file, so left as they are: {{ implode(', ', $plan['untouched']) }}.</p>
            @endif
        </section>

        @foreach($plan['rooms'] as $room)
            @php($c = $room['counts'])
            @php($unchanged = $c['new'] + $c['changed'] + $c['removed'] === 0)
            <section class="card-panel p-3 p-lg-4 mb-3">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <h2 class="h6 fw-bold mb-0">{{ $room['name'] }}</h2>
                    @if($room['action'] === 'create')<span class="pill pill-success">new room</span>@endif
                    @if($room['units'])<span class="pill">{{ $room['units'] }} {{ (int) $room['units'] === 1 ? 'room' : 'rooms' }}</span>@endif
                    @if($room['action'] === 'update')
                        @if($unchanged)
                            <span class="pill">no price changes</span>
                        @else
                            @if($c['changed'])<span class="pill pill-warning">{{ $c['changed'] }} changed</span>@endif
                            @if($c['new'])<span class="pill pill-success">{{ $c['new'] }} new</span>@endif
                            @if($c['removed'])<span class="pill pill-warning">{{ $c['removed'] }} removed</span>@endif
                        @endif
                    @endif
                </div>
                @include('admin.inventory.partials.rate-grid', ['grid' => $room['grid'], 'marks' => $room['action'] === 'update'])
            </section>
        @endforeach

        <form method="POST" action="{{ route('admin.inventory.rate-sheets.confirm', [$item->id, $token]) }}" class="d-flex flex-wrap gap-2 justify-content-end">
            @csrf
            <a class="btn btn-outline-dark" href="{{ $back }}">Cancel, save nothing</a>
            <button class="btn btn-primary px-4" type="submit">Save these {{ $isSto ? 'STO' : 'rack' }} rates</button>
        </form>
    @endif
</div>
@endsection
