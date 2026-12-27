@extends('layouts.storefront')

@section('title', 'Booking confirmed | Umepata')

@php
    $money = fn ($amount) => number_format((float) $amount, 2);
    $phone = config('umepata.contact.phone');
    $email = config('umepata.contact.email');
    $slices = $quote['flight']['slices'] ?? [];
    $first = $slices[0] ?? ['from' => '', 'to' => ''];
    $last = end($slices) ?: $first;
    $routeText = ($first['from'] ?? '').' to '.($last['to'] ?? '');
    $fareTotal = (float) $total - collect($extras)->sum(fn ($extra) => $extra['price'] ?? 0);
    $extraIcon = fn (string $type) => match ($type) { 'SEAT' => 'ck-seat', 'BAGGAGE' => 'ck-bag', default => 'ck-ticket' };
    $extraLabel = fn (string $type) => match ($type) { 'SEAT' => 'Seat', 'BAGGAGE' => 'Extra baggage', default => ucfirst(strtolower($type)) };
    $reference = ($booking['ref'] ?? '') !== '' ? $booking['ref'] : ($booking['id'] ?? '');
    $pending = ($booking['state'] ?? 'confirmed') === 'pending';
@endphp

@section('content')
@include('travel.flights.partials.checkout-icons')
<main class="ck" data-ck>
    <div class="ck-wrap">
        <header class="ck-done-head">
            <span class="ck-done-mark" aria-hidden="true"><svg class="ck-i"><use href="#ck-check"/></svg></span>
            <div>
                <p>{{ $routeText }}</p>
                <h1>{{ $pending ? 'Your booking is being confirmed' : 'Your flight is booked' }}</h1>
            </div>
        </header>

        <div class="ck-grid">
            <div class="ck-main">
                <section class="ck-card ck-done-card" aria-labelledby="done-ref">
                    <p class="ck-eyebrow" id="done-ref">{{ $reference !== '' ? 'Booking reference' : 'Your reference' }}</p>
                    <strong class="ck-done-ref">{{ $reference !== '' ? $reference : $prebookId }}</strong>
                    @if(count($booking['pnrs']) > 0)
                        <dl class="ck-done-pnr">
                            <dt>Airline booking {{ count($booking['pnrs']) === 1 ? 'reference' : 'references' }}</dt>
                            <dd>{{ implode(' · ', $booking['pnrs']) }}</dd>
                        </dl>
                    @endif
                    @if($pending)
                        <p class="ck-note">Your payment is accepted and the airline is still confirming your ticket. You will get an email when it is done. Please do not pay again.</p>
                    @endif
                    @if($reference === '')
                        <p class="ck-note">We could not show your booking reference on this page. It is in your confirmation email. If you contact us, quote the reference above.</p>
                    @else
                        <p class="ck-note">Keep this reference. You will need it if you contact us about this booking. Your confirmation is sent to the contact email you entered.</p>
                    @endif
                </section>

                @include('travel.flights.partials.checkout-ticket', ['quote' => $quote])

                @if(count($extras) > 0)
                    <section class="ck-card">
                        <header class="ck-card-head">
                            <span class="ck-badge" aria-hidden="true"><svg class="ck-i"><use href="#ck-seat"/></svg></span>
                            <div>
                                <h2>Seats & extras</h2>
                                <p>{{ $passengerCount }} {{ $passengerCount === 1 ? 'traveller' : 'travellers' }} on this booking</p>
                            </div>
                        </header>
                        <ul class="ck-lines">
                            @foreach($extras as $extra)
                                <li>
                                    <span class="ck-badge is-small" aria-hidden="true"><svg class="ck-i"><use href="#{{ $extraIcon($extra['type']) }}"/></svg></span>
                                    <div>
                                        <strong>{{ $extraLabel($extra['type']) }}: {{ $extra['name'] }}</strong>
                                        <em>Traveller {{ $extra['traveller'] }}@if($extra['route']) · {{ $extra['route'] }}@endif</em>
                                    </div>
                                    <b>{{ $extra['price'] ? $extra['currency'].' '.$money($extra['price']) : 'Free' }}</b>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="ck-card">
                    <header class="ck-card-head">
                        <span class="ck-badge" aria-hidden="true"><svg class="ck-i"><use href="#ck-info"/></svg></span>
                        <div>
                            <h2>What happens next</h2>
                            <p>A few things to do before you fly.</p>
                        </div>
                    </header>
                    <ul class="ck-next">
                        <li>Check your email for the confirmation. If it is not there in a few minutes, look in your spam folder or contact us with your booking reference.</li>
                        <li>Make sure every name matches the passport exactly, and that each passport is valid for your trip.</li>
                        <li>Check visa and health entry rules for every country on your route.</li>
                    </ul>
                    <div class="ck-pay-body">
                        <div class="ck-actions">
                            @if($phone)<a class="ck-btn ck-btn-light" href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}"><svg class="ck-i" aria-hidden="true"><use href="#ck-phone"/></svg>Call {{ $phone }}</a>@endif
                            @if($email)<a class="ck-btn ck-btn-light" href="mailto:{{ $email }}?subject={{ rawurlencode('Flight booking '.$reference) }}"><svg class="ck-i" aria-hidden="true"><use href="#ck-mail"/></svg>Email our team</a>@endif
                            <a class="ck-btn ck-btn-primary" href="{{ route('home') }}">Back to home</a>
                        </div>
                    </div>
                </section>
            </div>

            @include('travel.flights.partials.checkout-aside', ['quote' => $quote, 'currency' => $currency, 'fareTotal' => $fareTotal, 'extras' => $extras, 'grand' => $total, 'payNow' => true])
        </div>
    </div>
</main>
@endsection
