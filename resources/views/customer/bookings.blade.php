@extends('layouts.customer')
@section('title', 'My bookings')
@section('content')
<div class="container pt-main">
    <div class="row g-4">
        <div class="col-lg-3">@include('customer.partials.sidebar')</div>
        <div class="col-lg-9">
            <div class="mb-4"><div class="pt-eyebrow mb-2">Travel history</div><h1 class="pt-title mb-1">My bookings</h1><p class="pt-muted mb-0">View the status of your travel reservations.</p></div>
            <section class="pt-card pt-content">
                @if ($bookings->isEmpty())
                    <div class="text-center py-5"><div class="display-5 mb-3">▤</div><h2 class="h5 fw-bold">No bookings yet</h2><p class="pt-muted mb-0">When you make a reservation, it will appear here.</p></div>
                @else
                    <div class="d-none d-lg-block table-responsive"><table class="table align-middle mb-0">
                        <thead><tr><th>Reference</th><th>Service</th><th>Date</th><th>Booking status</th><th>Payment</th><th>Supplier</th><th class="text-end">Amount</th><th></th></tr></thead>
                        <tbody>@foreach ($bookings as $booking)
                            @php($module = $booking->getTable() === 'flights_bookings' ? 'flights' : ($booking->getTable() === 'hotels_bookings' ? 'hotels' : ($booking->getTable() === 'tours_bookings' ? 'tours' : 'cars')))
                            @php($bookingData = is_array($booking->booking_data) ? $booking->booking_data : (json_decode($booking->booking_data ?? '', true) ?: []))
                            @php($supplierStatus = $bookingData['supplier_booking_status'] ?? 'not recorded')
                            <tr>
                                <td class="fw-bold">{{ $booking->booking_ref_no ?? '—' }}</td><td>{{ ucfirst($module) }}</td>
                                <td class="text-nowrap">{{ $booking->booking_date ? \Illuminate\Support\Carbon::parse($booking->booking_date)->format('d M Y') : '—' }}</td>
                                <td><span class="badge-soft">{{ ucfirst($booking->booking_status ?? 'Pending') }}</span></td>
                                <td><span class="badge-soft">{{ ucfirst($booking->payment_status ?? 'Unknown') }}</span></td>
                                <td><span class="badge-soft">{{ ucfirst(str_replace('_', ' ', $supplierStatus)) }}</span></td>
                                <td class="text-end text-nowrap fw-semibold">{{ $booking->currency_markup ?? '' }} {{ $booking->price_markup ?? '—' }}</td>
                                <td class="text-end text-nowrap"><a href="{{ route('customer.bookings.show', [$module, $booking->booking_ref_no]) }}" class="btn btn-sm btn-outline-dark">Details</a></td>
                            </tr>
                        @endforeach</tbody>
                    </table></div>
                    <div class="d-lg-none d-grid gap-3">
                        @foreach ($bookings as $booking)
                            @php($module = $booking->getTable() === 'flights_bookings' ? 'flights' : ($booking->getTable() === 'hotels_bookings' ? 'hotels' : ($booking->getTable() === 'tours_bookings' ? 'tours' : 'cars')))
                            @php($bookingData = is_array($booking->booking_data) ? $booking->booking_data : (json_decode($booking->booking_data ?? '', true) ?: []))
                            @php($supplierStatus = $bookingData['supplier_booking_status'] ?? 'not recorded')
                            <article class="border rounded-3 p-3">
                                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                    <div><div class="small pt-muted">{{ ucfirst($module) }} · {{ $booking->booking_date ? \Illuminate\Support\Carbon::parse($booking->booking_date)->format('d M Y') : 'Date unavailable' }}</div><div class="fw-bold">{{ $booking->booking_ref_no ?? '—' }}</div></div>
                                    <div class="fw-bold text-nowrap">{{ $booking->currency_markup ?? '' }} {{ $booking->price_markup ?? '—' }}</div>
                                </div>
                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    <span class="badge-soft">{{ ucfirst($booking->booking_status ?? 'Pending') }}</span>
                                    <span class="badge-soft">Payment: {{ ucfirst($booking->payment_status ?? 'Unknown') }}</span>
                                    <span class="badge-soft">Supplier: {{ ucfirst(str_replace('_', ' ', $supplierStatus)) }}</span>
                                </div>
                                <a href="{{ route('customer.bookings.show', [$module, $booking->booking_ref_no]) }}" class="btn btn-outline-dark w-100">View booking details</a>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
