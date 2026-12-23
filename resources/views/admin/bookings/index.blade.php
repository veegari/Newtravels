@extends('layouts.admin')
@section('title', 'Booking management')
@section('content')
<div class="container main">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div><div class="eyebrow mb-2">Operations</div><h1 class="page-title mb-1">Booking management</h1><p class="muted mb-0">Monitor customer payments and supplier fulfilment across all booking modules.</p></div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Matching bookings</div><div class="stat-value">{{ number_format($summary['total']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Payments received</div><div class="stat-value">{{ number_format($summary['paid']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Awaiting supplier</div><div class="stat-value">{{ number_format($summary['awaitingSupplier']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Supplier failures</div><div class="stat-value text-danger">{{ number_format($summary['supplierFailed']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Open cancellations</div><div class="stat-value">{{ number_format($summary['cancellationOpen']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat"><div class="muted small">Open refunds</div><div class="stat-value">{{ number_format($summary['refundOpen']) }}</div></div></div>
    </div>

    <section class="card-panel p-3 p-lg-4 mb-4">
        <form method="GET" action="{{ route('admin.bookings.index') }}" class="row g-3">
            <div class="col-md-4"><label class="form-label">Booking reference</label><input class="form-control" name="reference" value="{{ $filters['reference'] ?? '' }}" placeholder="Search reference"></div>
            <div class="col-md-2"><label class="form-label">Module</label><select class="form-select" name="module"><option value="">All modules</option>@foreach (['flights','hotels','tours','cars'] as $value)<option value="{{ $value }}" @selected(($filters['module'] ?? '') === $value)>{{ ucfirst($value) }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Booking status</label><select class="form-select" name="booking_status"><option value="">All</option>@foreach (['pending','confirmed','cancelled','failed'] as $value)<option value="{{ $value }}" @selected(($filters['booking_status'] ?? '') === $value)>{{ ucfirst($value) }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Payment status</label><select class="form-select" name="payment_status"><option value="">All</option>@foreach (['paid','unpaid','refunded','failed'] as $value)<option value="{{ $value }}" @selected(($filters['payment_status'] ?? '') === $value)>{{ ucfirst($value) }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Supplier status</label><select class="form-select" name="supplier_booking_status"><option value="">All</option>@foreach (['not_recorded','not_required','awaiting_payment','processing','pending','confirmed','cancelled','failed','unknown'] as $value)<option value="{{ $value }}" @selected(($filters['supplier_booking_status'] ?? '') === $value)>{{ ucfirst(str_replace('_',' ',$value)) }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Cancellation status</label><select class="form-select" name="cancellation_status"><option value="">All</option>@foreach (['not_requested','requested','pending_supplier','confirmed','rejected','unknown'] as $value)<option value="{{ $value }}" @selected(($filters['cancellation_status'] ?? '') === $value)>{{ ucfirst(str_replace('_',' ',$value)) }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Refund status</label><select class="form-select" name="refund_status"><option value="">All</option>@foreach (['not_requested','eligible','processing','succeeded','failed','unknown','not_required'] as $value)<option value="{{ $value }}" @selected(($filters['refund_status'] ?? '') === $value)>{{ ucfirst(str_replace('_',' ',$value)) }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Supplier</label><input class="form-control" name="supplier" value="{{ $filters['supplier'] ?? '' }}" placeholder="Supplier code"></div>
            <div class="col-md-3"><label class="form-label">Booking date</label><input class="form-control" type="date" name="booking_date" value="{{ $filters['booking_date'] ?? '' }}"></div>
            <div class="col-md-6 d-flex align-items-end gap-2"><button class="btn btn-primary px-4" type="submit">Apply filters</button><a class="btn btn-outline-secondary" href="{{ route('admin.bookings.index') }}">Clear</a></div>
        </form>
    </section>

    <section class="card-panel p-2 p-lg-3">
        <div class="d-none d-lg-block table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Reference / Date</th><th>Module / Supplier</th><th>Customer</th><th>Booking</th><th>Payment</th><th>Supplier fulfilment</th><th>Cancellation</th><th>Refund</th><th class="text-end">Total</th><th></th></tr></thead>
                <tbody>
                @forelse ($bookings as $booking)
                    @php
                        $data = is_array($booking->booking_data) ? $booking->booking_data : (json_decode($booking->booking_data ?? '', true) ?: []);
                        $user = is_array($booking->user_data) ? $booking->user_data : (json_decode($booking->user_data ?? '', true) ?: []);
                        $supplierState = $data['supplier_booking_status'] ?? 'not_recorded';
                        $cancellationState = $data['cancellation_status'] ?? 'not_requested';
                        $refundState = $data['refund_status'] ?? 'not_requested';
                        $stateClass = in_array($supplierState, ['failed','unknown'], true) ? 'pill-danger' : (in_array($supplierState, ['pending','processing'], true) ? 'pill-warning' : (in_array($supplierState, ['confirmed','not_required'], true) ? 'pill-success' : ''));
                        $module = $booking->booking_module;
                    @endphp
                    <tr>
                        <td><div class="fw-bold">{{ $booking->booking_ref_no }}</div><div class="small muted">{{ $booking->booking_date ?: '—' }}</div></td>
                        <td><div class="fw-semibold">{{ ucfirst($module) }}</div><div class="small muted">{{ $booking->supplier ?: '—' }}</div></td>
                        <td><div class="fw-semibold">{{ trim(($user['first_name'] ?? $booking->first_name ?? '').' '.($user['last_name'] ?? $booking->last_name ?? '')) ?: '—' }}</div><div class="small muted">{{ $user['email'] ?? $booking->email ?? '—' }}</div></td>
                        <td><span class="pill">{{ ucfirst($booking->booking_status ?? 'unknown') }}</span></td>
                        <td><span class="pill {{ ($booking->payment_status ?? '') === 'paid' ? 'pill-success' : 'pill-warning' }}">{{ ucfirst($booking->payment_status ?? 'unknown') }}</span></td>
                        <td><span class="pill {{ $stateClass }}">{{ ucfirst(str_replace('_',' ',$supplierState)) }}</span></td>
                        <td><span class="pill {{ in_array($cancellationState, ['requested','pending_supplier','unknown'], true) ? 'pill-warning' : ($cancellationState === 'confirmed' ? 'pill-success' : '') }}">{{ ucfirst(str_replace('_',' ',$cancellationState)) }}</span></td>
                        <td><span class="pill {{ in_array($refundState, ['processing','unknown','eligible'], true) ? 'pill-warning' : ($refundState === 'succeeded' ? 'pill-success' : ($refundState === 'failed' ? 'pill-danger' : '')) }}">{{ ucfirst(str_replace('_',' ',$refundState)) }}</span></td>
                        <td class="text-end text-nowrap fw-semibold">{{ $booking->currency_markup ?? '' }} {{ $booking->price_markup ?? '—' }}</td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-dark" href="{{ route('admin.bookings.show', [$module, $booking->booking_ref_no]) }}">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center py-5 muted">No bookings match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>

        </div>
        <div class="d-lg-none d-grid gap-3 p-2">
            @forelse ($bookings as $booking)
                @php
                    $data = is_array($booking->booking_data) ? $booking->booking_data : (json_decode($booking->booking_data ?? '', true) ?: []);
                    $user = is_array($booking->user_data) ? $booking->user_data : (json_decode($booking->user_data ?? '', true) ?: []);
                    $supplierState = $data['supplier_booking_status'] ?? 'not_recorded';
                    $cancellationState = $data['cancellation_status'] ?? 'not_requested';
                    $refundState = $data['refund_status'] ?? 'not_requested';
                    $module = $booking->booking_module;
                @endphp
                <article class="border rounded-3 p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div><div class="small muted">{{ ucfirst($module) }} · {{ $booking->booking_date ?: 'Date unavailable' }}</div><div class="fw-bold">{{ $booking->booking_ref_no }}</div></div>
                        <div class="fw-semibold text-nowrap">{{ $booking->currency_markup ?? '' }} {{ $booking->price_markup ?? '—' }}</div>
                    </div>
                    <div class="small mb-3">{{ trim(($user['first_name'] ?? $booking->first_name ?? '').' '.($user['last_name'] ?? $booking->last_name ?? '')) ?: 'Customer unavailable' }}<div class="muted">{{ $user['email'] ?? $booking->email ?? '' }}</div></div>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="pill">{{ ucfirst($booking->booking_status ?? 'unknown') }}</span>
                        <span class="pill {{ ($booking->payment_status ?? '') === 'paid' ? 'pill-success' : 'pill-warning' }}">{{ ucfirst($booking->payment_status ?? 'unknown') }}</span>
                        <span class="pill {{ in_array($supplierState, ['failed','unknown'], true) ? 'pill-danger' : (in_array($supplierState, ['pending','processing'], true) ? 'pill-warning' : '') }}">Supplier: {{ ucfirst(str_replace('_',' ',$supplierState)) }}</span>
                    </div>
                    <div class="small muted mb-3">Cancellation: {{ ucfirst(str_replace('_',' ',$cancellationState)) }} · Refund: {{ ucfirst(str_replace('_',' ',$refundState)) }}</div>
                    <a class="btn btn-outline-dark w-100" href="{{ route('admin.bookings.show', [$module, $booking->booking_ref_no]) }}">Manage booking</a>
                </article>
            @empty
                <p class="text-center py-4 muted mb-0">No bookings match these filters.</p>
            @endforelse
        </div>
        <div class="p-3">{{ $bookings->links() }}</div>
    </section>
</div>
@endsection
