@extends('layouts.customer')
@section('title', 'Booking invoice')
@section('content')
<div class="container pt-main">
    <div class="row g-4">
        <div class="col-lg-3">@include('customer.partials.sidebar')</div>
        <div class="col-lg-9">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div><div class="pt-eyebrow mb-2">Payment document</div><h1 class="pt-title mb-1">Invoice</h1><p class="pt-muted mb-0">Reference {{ $booking->booking_ref_no }}</p></div>
                <button type="button" class="btn btn-primary" onclick="window.print()">Print invoice</button>
            </div>
            <section class="pt-card pt-content" id="invoice">
                <div class="d-flex justify-content-between flex-wrap gap-3 border-bottom pb-4 mb-4">
                    <div><img src="{{ asset('assets/img/umepata-logo.png') }}" alt="Umepata" style="display:block;width:190px;max-width:100%;height:auto;margin-bottom:8px"><div class="pt-muted small">Booking invoice</div></div>
                    <div class="text-sm-end"><div class="pt-muted small">Invoice reference</div><div class="fw-bold">{{ $booking->booking_ref_no }}</div><div class="pt-muted small mt-2">Date: {{ $booking->booking_date ? \Illuminate\Support\Carbon::parse($booking->booking_date)->format('d M Y') : '—' }}</div></div>
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-sm-6"><div class="pt-muted small">Service</div><div class="fw-semibold">{{ ucfirst($module) }}</div></div>
                    <div class="col-sm-6"><div class="pt-muted small">Booking status</div><div class="fw-semibold">{{ ucfirst($booking->booking_status ?? 'Pending') }}</div></div>
                    <div class="col-sm-6"><div class="pt-muted small">Payment status</div><div class="fw-semibold">{{ ucfirst($booking->payment_status ?? 'Unknown') }}</div></div>
                    <div class="col-sm-6"><div class="pt-muted small">Supplier</div><div class="fw-semibold">{{ $booking->supplier ?: '—' }}</div></div>
                </div>
                <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Description</th><th class="text-end">Amount</th></tr></thead><tbody><tr><td>{{ ucfirst($module) }} reservation ({{ $booking->booking_ref_no }})</td><td class="text-end text-nowrap">{{ $booking->currency_markup ?? $booking->currency_original ?? '' }} {{ $booking->price_markup ?? '—' }}</td></tr></tbody><tfoot><tr><th class="text-end">Total</th><th class="text-end text-nowrap">{{ $booking->currency_markup ?? $booking->currency_original ?? '' }} {{ $booking->price_markup ?? '—' }}</th></tr></tfoot></table></div>
                <p class="pt-muted small mt-4 mb-0">This invoice reflects the booking amount stored by the reservation system. It is not proof of successful payment; payment status is shown separately above.</p>
            </section>
            <a class="btn btn-link px-0 mt-3" href="{{ route('customer.bookings.show', [$module, $booking->booking_ref_no]) }}">← Back to booking details</a>
        </div>
    </div>
</div>
@push('head')
<style>@media print { .pt-navbar, .pt-footer, .pt-sidebar, .btn, a { display:none !important } body { background:#fff !important } .pt-main { padding:0 !important } .pt-card { border:0 !important; box-shadow:none !important } }</style>
@endpush
@endsection
