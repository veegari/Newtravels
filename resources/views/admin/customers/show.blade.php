@extends('layouts.admin')
@section('title', 'Customer account')
@section('content')
<div class="container main">
    <div class="mb-4"><a class="small fw-semibold" href="{{ route('admin.customers.index') }}">← Back to customers</a><div class="eyebrow mt-3 mb-2">Customer account</div><h1 class="page-title mb-1">{{ trim($customer->first_name.' '.$customer->last_name) }}</h1><p class="muted mb-0">{{ $customer->email }} · {{ $customer->user_id }}</p></div>

    <div class="row g-4">
        <div class="col-lg-7">
            <section class="card-panel p-3 p-lg-4">
                <div class="d-flex justify-content-between align-items-center gap-3 mb-4"><h2 class="h5 fw-bold mb-0">Account information</h2><span class="pill {{ (string) $customer->status === '1' ? 'pill-success' : 'pill-warning' }}">{{ (string) $customer->status === '1' ? 'Active' : 'Inactive' }}</span></div>
                <div class="row g-3">
                    <div class="col-sm-6"><div class="detail-label">First name</div><div class="detail-value">{{ $customer->first_name }}</div></div>
                    <div class="col-sm-6"><div class="detail-label">Last name</div><div class="detail-value">{{ $customer->last_name }}</div></div>
                    <div class="col-sm-6"><div class="detail-label">Email</div><div class="detail-value">{{ $customer->email }}</div></div>
                    <div class="col-sm-6"><div class="detail-label">Phone</div><div class="detail-value">{{ $customer->phone ?: '—' }} @if($customer->phone_country_code) <span class="muted fw-normal">({{ $customer->phone_country_code }})</span> @endif</div></div>
                    <div class="col-sm-6"><div class="detail-label">Country / region</div><div class="detail-value">{{ $customer->country_code ?: '—' }}</div></div>
                    <div class="col-sm-6"><div class="detail-label">City</div><div class="detail-value">{{ $customer->city ?: '—' }}</div></div>
                    <div class="col-sm-6"><div class="detail-label">Currency</div><div class="detail-value">{{ $customer->currency_id ?: '—' }}</div></div>
                    <div class="col-sm-6"><div class="detail-label">Joined</div><div class="detail-value">{{ $customer->created_at ?: '—' }}</div></div>
                    <div class="col-12"><div class="detail-label">Address</div><div class="detail-value">{{ collect([$customer->address1, $customer->address2, $customer->state, $customer->postal_code])->filter()->implode(', ') ?: '—' }}</div></div>
                </div>
            </section>
        </div>
        <div class="col-lg-5">
            <section class="card-panel p-3 p-lg-4 mb-4">
                <h2 class="h5 fw-bold mb-2">Account access</h2>
                <p class="small muted">Deactivating an account prevents the customer from signing in. It does not delete the account or alter existing bookings.</p>
                <form method="POST" action="{{ route('admin.customers.status', $customer->user_id) }}" onsubmit="return confirm('Change this customer account status?')">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="{{ (string) $customer->status === '1' ? '0' : '1' }}">
                    <button class="btn {{ (string) $customer->status === '1' ? 'btn-outline-danger' : 'btn-primary' }} w-100" type="submit">{{ (string) $customer->status === '1' ? 'Deactivate customer' : 'Activate customer' }}</button>
                </form>
            </section>
            <section class="card-panel p-3 p-lg-4">
                <div class="muted small">Booking history</div><div class="stat-value">{{ number_format($bookingCount) }}</div><p class="small muted mb-0">Bookings across flights, hotels, tours and cars.</p>
            </section>
        </div>
    </div>

    <section class="card-panel p-2 p-lg-3 mt-4">
        <div class="p-2"><h2 class="h5 fw-bold mb-1">Recent bookings</h2><p class="small muted mb-0">Most recent customer reservations.</p></div>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Reference</th><th>Service</th><th>Date</th><th>Booking status</th><th>Payment</th><th></th></tr></thead><tbody>
        @forelse($bookings as $booking)
            <tr><td class="fw-bold">{{ $booking->booking_ref_no }}</td><td>{{ ucfirst($booking->booking_module) }}</td><td>{{ $booking->booking_date ?: '—' }}</td><td>{{ ucfirst($booking->booking_status ?: 'unknown') }}</td><td>{{ ucfirst($booking->payment_status ?: 'unknown') }}</td><td class="text-end"><a class="btn btn-sm btn-outline-dark" href="{{ route('admin.bookings.show', [$booking->booking_module, $booking->booking_ref_no]) }}">Open</a></td></tr>
        @empty
            <tr><td colspan="6" class="text-center py-4 muted">This customer has no bookings yet.</td></tr>
        @endforelse
        </tbody></table></div>
    </section>
</div>
@endsection
