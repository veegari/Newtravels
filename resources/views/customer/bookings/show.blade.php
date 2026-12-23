@extends('layouts.customer')
@section('title', 'Booking details')
@section('content')
<div class="container pt-main">
    <div class="row g-4">
        <div class="col-lg-3">@include('customer.partials.sidebar')</div>
        <div class="col-lg-9">
            @php
                $supplierStatus = $bookingData['supplier_booking_status'] ?? 'not_recorded';
                $cancellationStatus = $bookingData['cancellation_status'] ?? 'not_requested';
                $refundStatus = $bookingData['refund_status'] ?? 'not_requested';
                $paymentStatus = strtolower((string) ($booking->payment_status ?? 'unknown'));
                $bookingStatus = strtolower((string) ($booking->booking_status ?? 'pending'));
                $supplierLabel = ucfirst(str_replace('_', ' ', $supplierStatus));
                $supplierMessage = match ($supplierStatus) {
                    'not_required' => 'This reservation uses locally managed inventory. No external supplier confirmation is required.',
                    'processing' => 'Your payment has been received. We are submitting your reservation to the supplier.',
                    'pending' => 'Your payment has been received. The supplier has not yet returned its final confirmation.',
                    'failed' => 'Your payment has been received, but the supplier could not confirm the reservation. Our team will review it.',
                    'unknown' => 'Your payment has been received. We are checking the supplier response before taking further action.',
                    'confirmed' => 'Your reservation has been confirmed by the supplier.',
                    'awaiting_payment' => 'Supplier booking will begin after payment is verified.',
                    default => 'Supplier confirmation details will appear here when available.',
                };
                $supplierTone = in_array($supplierStatus, ['failed', 'unknown'], true) ? 'danger' : (in_array($supplierStatus, ['pending', 'processing', 'awaiting_payment'], true) ? 'warning' : 'success');
            @endphp
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                <div><div class="pt-eyebrow mb-2">Reservation</div><h1 class="pt-title mb-1">Booking {{ $booking->booking_ref_no }}</h1><p class="pt-muted mb-0">{{ ucfirst($module) }} booking details</p></div>
                <a class="btn btn-outline-dark" href="{{ route('customer.bookings.invoice', [$module, $booking->booking_ref_no]) }}">View invoice</a>
            </div>

            <section class="pt-card pt-content mb-4">
                <h2 class="h5 fw-bold mb-3">Booking progress</h2>
                <div class="row g-3">
                    <div class="col-sm-4"><div class="pt-muted small mb-1">Booking status</div><span class="badge-soft">{{ ucfirst($bookingStatus) }}</span></div>
                    <div class="col-sm-4"><div class="pt-muted small mb-1">Payment status</div><span class="badge-soft">{{ ucfirst($paymentStatus) }}</span></div>
                    <div class="col-sm-4"><div class="pt-muted small mb-1">Supplier status</div><span class="badge-soft">{{ $supplierLabel }}</span></div>
                    <div class="col-12"><div class="alert alert-{{ $supplierTone }} mb-0">{{ $supplierMessage }}</div></div>
                    @if ($supplierStatus === 'confirmed' && $booking->pnr)
                        <div class="col-12"><div class="pt-muted small">Supplier confirmation / PNR</div><div class="fw-bold">{{ $booking->pnr }}</div></div>
                    @endif
                </div>
            </section>

            <section class="pt-card pt-content mb-4">
                <h2 class="h5 fw-bold mb-3">Reservation details</h2>
                <div class="row g-3">
                    <div class="col-sm-6"><div class="pt-muted small">Booking date</div><div class="fw-semibold">{{ $booking->booking_date ? date('d M Y', strtotime($booking->booking_date)) : '—' }}</div></div>
                    <div class="col-sm-6"><div class="pt-muted small">Reference</div><div class="fw-semibold">{{ $booking->booking_ref_no }}</div></div>
                    <div class="col-sm-6"><div class="pt-muted small">Service</div><div class="fw-semibold">{{ ucfirst($module) }}</div></div>
                    <div class="col-sm-6"><div class="pt-muted small">Supplier</div><div class="fw-semibold">{{ $booking->supplier ?: '—' }}</div></div>
                    <div class="col-sm-6"><div class="pt-muted small">Travel / stay start</div><div class="fw-semibold">{{ $booking->checkin ?: '—' }}</div></div>
                    <div class="col-sm-6"><div class="pt-muted small">Travel / stay end</div><div class="fw-semibold">{{ $booking->checkout ?: '—' }}</div></div>
                    @if ($module === 'cars')
                        <div class="col-sm-6"><div class="pt-muted small">Car pickup date</div><div class="fw-semibold">{{ $bookingData['pickup_date'] ?? $bookingData['date'] ?? '—' }}</div></div>
                        <div class="col-sm-6"><div class="pt-muted small">Car return date</div><div class="fw-semibold">{{ $bookingData['return_date'] ?? '—' }}</div></div>
                        <div class="col-sm-6"><div class="pt-muted small">Rental duration</div><div class="fw-semibold">{{ $bookingData['rental_days'] ?? '—' }} day(s)</div></div>
                        @if (!empty($bookingData['rental_preferences']))
                            <div class="col-sm-6"><div class="pt-muted small">Requested pickup</div><div class="fw-semibold">{{ $bookingData['rental_preferences']['pickup_location'] ?? '—' }} · {{ $bookingData['rental_preferences']['pickup_time'] ?? '—' }}</div></div>
                            <div class="col-sm-6"><div class="pt-muted small">Requested return</div><div class="fw-semibold">{{ $bookingData['rental_preferences']['return_location'] ?? '—' }} · {{ $bookingData['rental_preferences']['return_time'] ?? '—' }}</div></div>
                            <div class="col-12"><div class="small text-warning">Pickup and return preferences are requests, not supplier-confirmed arrangements.</div></div>
                        @endif
                    @elseif ($module === 'hotels' && ($bookingData['source'] ?? null) === 'hotel_room_category_rate_sheet')
                        <div class="col-sm-6"><div class="pt-muted small">Room category</div><div class="fw-semibold">{{ $bookingData['room_category'] ?? '—' }}</div></div>
                        <div class="col-sm-6"><div class="pt-muted small">Room quantity</div><div class="fw-semibold">{{ $bookingData['quantity'] ?? '—' }}</div></div>
                        <div class="col-sm-6"><div class="pt-muted small">Occupancy</div><div class="fw-semibold">{{ $bookingData['occupancy'] ?? '—' }}</div></div>
                        <div class="col-sm-6"><div class="pt-muted small">Meal plan</div><div class="fw-semibold">{{ $bookingData['board'] ?? '—' }}</div></div>
                        <div class="col-12"><div class="alert alert-info mb-0">Your request is awaiting hotel availability confirmation. No payment has been taken. The Umepata team will contact you with the next steps.</div></div>
                    @elseif ($module === 'hotels' && ($bookingData['managed_inventory'] ?? false))
                        <div class="col-sm-6"><div class="pt-muted small">Room category</div><div class="fw-semibold">{{ $bookingData['room_type'] ?? '—' }}</div></div>
                        <div class="col-sm-6"><div class="pt-muted small">Rooms reserved</div><div class="fw-semibold">{{ $bookingData['rooms'] ?? '—' }}</div></div>
                    @endif
                    @if ($module === 'hotels' && $booking->hotel_name)
                        <div class="col-12"><div class="pt-muted small">Hotel</div><div class="fw-semibold">{{ $booking->hotel_name }}</div></div>
                    @elseif ($module === 'tours' && $booking->tours_name)
                        <div class="col-12"><div class="pt-muted small">Tour</div><div class="fw-semibold">{{ $booking->tours_name }}</div></div>
                    @elseif ($module === 'cars' && $booking->cars_name)
                        <div class="col-12"><div class="pt-muted small">Vehicle</div><div class="fw-semibold">{{ $booking->cars_name }}</div></div>
                    @endif
                    <div class="col-sm-6"><div class="pt-muted small">Adults</div><div class="fw-semibold">{{ $booking->adults ?? '—' }}</div></div>
                    <div class="col-sm-6"><div class="pt-muted small">Children</div><div class="fw-semibold">{{ $booking->childs ?? '—' }}</div></div>
                </div>
            </section>

            <section class="pt-card pt-content">
                <div class="d-flex justify-content-between align-items-center gap-3"><h2 class="h5 fw-bold mb-0">Booking amount</h2><div class="h5 fw-bold mb-0">{{ $booking->currency_markup ?? $booking->currency_original ?? '' }} {{ $booking->price_markup ?? '—' }}</div></div>
                <div class="pt-muted small mt-2">Payment gateway: {{ $booking->payment_gateway ?: 'Not recorded' }} · Payment date: {{ $booking->payment_date ?: '—' }}</div>
                @if ($module === 'hotels' && ($bookingData['source'] ?? null) === 'hotel_room_category_rate_sheet')
                    <div class="alert alert-info mt-3 mb-0">This is an unconfirmed booking request. Payment instructions will be provided only after the hotel confirms availability.</div>
                @elseif ($managedHotelPayment && $paymentStatus !== 'paid')
                    <div class="alert alert-info mt-3 mb-0">This reservation uses managed hotel inventory. Its payment will follow the existing managed-inventory process; online Stripe checkout is not available for this booking.</div>
                @elseif ($canPay)
                    <div class="border-top mt-3 pt-3">
                        <div class="d-flex align-items-start gap-3">
                            <div class="rounded-circle bg-light text-primary d-grid place-items-center flex-shrink-0" style="width:42px;height:42px;font-size:1.2rem" aria-hidden="true">i</div>
                            <div>
                                <div class="fw-semibold mb-1">Online payment is coming soon</div>
                                <p class="pt-muted mb-2">Your booking request and quoted amount are saved. Online payment options will be enabled before launch. You do not need to submit payment through this page yet.</p>
                                <span class="badge-soft">Payment not confirmed</span>
                            </div>
                        </div>
                    </div>
                @elseif ($paymentStatus === 'paid' && $supplierStatus === 'failed')
                    <p class="small text-danger mt-3 mb-0">You do not need to pay again. Our team will review the supplier failure and contact you.</p>
                @endif
            </section>
            <section class="pt-card pt-content mt-4">
                <h2 class="h5 fw-bold mb-3">Cancellation and refund</h2>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6"><div class="pt-muted small">Cancellation status</div><strong>{{ ucfirst(str_replace('_', ' ', $cancellationStatus)) }}</strong></div>
                    <div class="col-sm-6"><div class="pt-muted small">Refund status</div><strong>{{ ucfirst(str_replace('_', ' ', $refundStatus)) }}</strong></div>
                </div>
                @if ($cancellationStatus === 'requested' || $cancellationStatus === 'pending_supplier' || $cancellationStatus === 'unknown')
                    <div class="alert alert-info mb-0">Your cancellation request is under review. The booking is not cancelled yet. Any refund depends on the supplier's cancellation terms and gateway confirmation.</div>
                @elseif ($cancellationStatus === 'confirmed')
                    <div class="alert alert-success mb-0">Cancellation has been confirmed. Refund status: {{ ucfirst(str_replace('_', ' ', $refundStatus)) }}.</div>
                @elseif ($cancellationStatus === 'rejected')
                    <div class="alert alert-warning mb-0">The cancellation request was not approved. Contact our support team if you need clarification.</div>
                @elseif (!$managedHotelPayment && !in_array($bookingStatus, ['cancelled', 'failed'], true))
                    <form method="POST" action="{{ route('customer.bookings.request-cancellation', [$module, $booking->booking_ref_no]) }}">
                        @csrf
                        <label class="form-label" for="cancellation-reason">Why would you like to cancel?</label>
                        <textarea class="form-control mb-3" id="cancellation-reason" name="reason" rows="3" minlength="5" maxlength="1000" required></textarea>
                        <button type="submit" class="btn btn-outline-danger">Request cancellation</button>
                        <p class="small pt-muted mt-2 mb-0">Submitting a request does not cancel the reservation or guarantee a refund. Supplier rules will be checked first.</p>
                    </form>
                @else
                    <p class="small pt-muted mb-0">Cancellation for this reservation is handled through its existing managed-inventory process or the booking is already closed.</p>
                @endif
            </section>
            <a class="btn btn-link px-0 mt-3" href="{{ route('customer.bookings') }}">← Back to my bookings</a>
        </div>
    </div>
</div>
@endsection
