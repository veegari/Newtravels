@extends('layouts.admin')
@section('title', 'Administration dashboard')
@section('content')
<div class="container main">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <div class="eyebrow mb-2">Operations overview</div>
            <h1 class="page-title mb-1">Administration dashboard</h1>
            <p class="muted mb-0">A live overview of reservations, payments and fulfilment across the platform.</p>
        </div>
        <a href="{{ route('admin.bookings.index') }}" class="btn btn-primary px-4">Manage bookings</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Total bookings</div><div class="stat-value">{{ number_format($summary['total']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Payments received</div><div class="stat-value text-success">{{ number_format($summary['paid']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Awaiting payment</div><div class="stat-value">{{ number_format($summary['awaitingPayment']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Awaiting supplier</div><div class="stat-value">{{ number_format($summary['awaitingSupplier']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Supplier failures</div><div class="stat-value {{ $summary['supplierFailed'] ? 'text-danger' : '' }}">{{ number_format($summary['supplierFailed']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Open cancellations</div><div class="stat-value">{{ number_format($summary['cancellations']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Open refunds</div><div class="stat-value">{{ number_format($summary['refunds']) }}</div></div></div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-4">
            <section class="card-panel p-3 p-lg-4 h-100">
                <h2 class="h5 fw-bold mb-3">Bookings by service</h2>
                @foreach (['flights' => 'Flights', 'hotels' => 'Hotels', 'tours' => 'Tours', 'cars' => 'Cars'] as $key => $label)
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="muted">{{ $label }}</span><strong>{{ number_format($moduleCounts->get($key, 0)) }}</strong>
                    </div>
                @endforeach
            </section>
        </div>
        <div class="col-lg-8">
            <section class="card-panel p-3 p-lg-4 h-100">
                <div class="d-flex justify-content-between align-items-center gap-3 mb-3">
                    <div><h2 class="h5 fw-bold mb-1">Operational attention</h2><p class="small muted mb-0">Items that may need staff review.</p></div>
                    <a href="{{ route('admin.bookings.index') }}" class="small fw-semibold">Open booking manager</a>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span>Supplier failures</span><span class="pill {{ $summary['supplierFailed'] > 0 ? 'pill-warning' : 'pill-success' }}">{{ number_format($summary['supplierFailed']) }}</span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span>Awaiting supplier confirmation</span><span class="pill {{ $summary['awaitingSupplier'] > 0 ? 'pill-warning' : 'pill-success' }}">{{ number_format($summary['awaitingSupplier']) }}</span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span>Cancellation requests</span><span class="pill {{ $summary['cancellations'] > 0 ? 'pill-warning' : 'pill-success' }}">{{ number_format($summary['cancellations']) }}</span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span>Refunds requiring review</span><span class="pill {{ $summary['refunds'] > 0 ? 'pill-warning' : 'pill-success' }}">{{ number_format($summary['refunds']) }}</span>
                </div>
                <p class="small muted mt-3 mb-0">Counts cover all four legacy booking modules. Use the booking manager to filter and inspect individual records.</p>
            </section>
        </div>
    </div>

    <section class="card-panel p-2 p-lg-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-2">
            <div><h2 class="h5 fw-bold mb-1">Recent bookings</h2><p class="small muted mb-0">Latest reservations recorded by the platform.</p></div>
            <a href="{{ route('admin.bookings.index') }}" class="btn btn-outline-dark btn-sm">View all bookings</a>
        </div>
        <div class="d-none d-lg-block table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Reference / Date</th><th>Service</th><th>Customer</th><th>Booking</th><th>Payment</th><th>Supplier</th><th class="text-end">Total</th><th></th></tr></thead>
                <tbody>
                @forelse ($recentBookings as $booking)
                    @php
                        $data = $bookingDataFor($booking);
                        $user = is_array($booking->user_data) ? $booking->user_data : (json_decode($booking->user_data ?? '', true) ?: []);
                        $supplierStatus = $data['supplier_booking_status'] ?? 'not_recorded';
                        $module = $booking->booking_module;
                    @endphp
                    <tr>
                        <td><div class="fw-bold">{{ $booking->booking_ref_no }}</div><div class="small muted">{{ $booking->booking_date ?: '—' }}</div></td>
                        <td>{{ ucfirst($module) }}</td>
                        <td><div class="fw-semibold">{{ trim(($user['first_name'] ?? $booking->first_name ?? '').' '.($user['last_name'] ?? $booking->last_name ?? '')) ?: '—' }}</div><div class="small muted">{{ $user['email'] ?? $booking->email ?? '—' }}</div></td>
                        <td><span class="pill">{{ ucfirst($booking->booking_status ?? 'unknown') }}</span></td>
                        <td><span class="pill {{ ($booking->payment_status ?? '') === 'paid' ? 'pill-success' : 'pill-warning' }}">{{ ucfirst($booking->payment_status ?? 'unknown') }}</span></td>
                        <td><span class="pill {{ in_array($supplierStatus, ['failed','unknown'], true) ? 'pill-danger' : (in_array($supplierStatus, ['pending','processing'], true) ? 'pill-warning' : '') }}">{{ ucfirst(str_replace('_', ' ', $supplierStatus)) }}</span></td>
                        <td class="text-end text-nowrap fw-semibold">{{ $booking->currency_markup ?? '' }} {{ $booking->price_markup ?? '—' }}</td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-dark" href="{{ route('admin.bookings.show', [$module, $booking->booking_ref_no]) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-5 muted">No bookings have been recorded yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="d-lg-none d-grid gap-3">
            @forelse ($recentBookings as $booking)
                @php
                    $data = $bookingDataFor($booking);
                    $user = is_array($booking->user_data) ? $booking->user_data : (json_decode($booking->user_data ?? '', true) ?: []);
                    $supplierStatus = $data['supplier_booking_status'] ?? 'not_recorded';
                    $module = $booking->booking_module;
                @endphp
                <article class="border rounded-3 p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div><div class="small muted">{{ ucfirst($module) }} · {{ $booking->booking_date ?: 'Date unavailable' }}</div><div class="fw-bold">{{ $booking->booking_ref_no }}</div></div>
                        <div class="fw-semibold text-nowrap">{{ $booking->currency_markup ?? '' }} {{ $booking->price_markup ?? '—' }}</div>
                    </div>
                    <div class="small mb-2">{{ trim(($user['first_name'] ?? $booking->first_name ?? '').' '.($user['last_name'] ?? $booking->last_name ?? '')) ?: 'Customer unavailable' }}</div>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="pill">{{ ucfirst($booking->booking_status ?? 'unknown') }}</span>
                        <span class="pill {{ ($booking->payment_status ?? '') === 'paid' ? 'pill-success' : 'pill-warning' }}">{{ ucfirst($booking->payment_status ?? 'unknown') }}</span>
                        <span class="pill {{ in_array($supplierStatus, ['failed','unknown'], true) ? 'pill-danger' : (in_array($supplierStatus, ['pending','processing'], true) ? 'pill-warning' : '') }}">{{ ucfirst(str_replace('_', ' ', $supplierStatus)) }}</span>
                    </div>
                    <a class="btn btn-outline-dark w-100" href="{{ route('admin.bookings.show', [$module, $booking->booking_ref_no]) }}">Open booking</a>
                </article>
            @empty
                <p class="text-center py-4 muted mb-0">No bookings have been recorded yet.</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
