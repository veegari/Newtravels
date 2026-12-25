@extends('layouts.storefront')

@section('title', 'Review your flight | Umepata')

@php
    $backUrl = $quote['back_url'] ?? route('travel.module', 'flights');
    $money = fn ($amount) => number_format((float) $amount, 2);
    $phone = config('umepata.contact.phone');
    $email = config('umepata.contact.email');
    $slices = $quote['flight']['slices'] ?? [];
    $summary = ($quote['flight']['airline'] ?? 'Flight').' '.(($slices[0]['from'] ?? '').' to '.(end($slices)['to'] ?? '')).' · '.$passengerCount.' traveller(s) · '.$currency.' '.$money($total);
    $mailto = $email ? 'mailto:'.$email.'?subject='.rawurlencode('Complete my flight booking').'&body='.rawurlencode("Hello Umepata,\n\nI would like to complete this flight booking:\n".$summary."\n\nThank you.") : null;
    $fareTotal = (float) $total - collect($extras)->sum(fn ($extra) => $extra['price'] ?? 0);
    $extraIcon = fn (string $type) => match ($type) { 'SEAT' => 'ck-seat', 'BAGGAGE' => 'ck-bag', default => 'ck-ticket' };
    $extraLabel = fn (string $type) => match ($type) { 'SEAT' => 'Seat', 'BAGGAGE' => 'Extra baggage', default => ucfirst(strtolower($type)) };
@endphp

@section('content')
@include('travel.flights.partials.checkout-icons')
<main class="ck" data-ck>
    <div class="ck-wrap">
        @include('travel.flights.partials.checkout-head', ['step' => 5, 'title' => 'Review your booking', 'quote' => $quote, 'expiresAt' => $expiresAt, 'backUrl' => $backUrl])

        <div class="ck-grid">
            <div class="ck-main">
                @include('travel.flights.partials.checkout-ticket', ['quote' => $quote])

                <section class="ck-card">
                    <header class="ck-card-head">
                        <span class="ck-badge" aria-hidden="true"><svg class="ck-i"><use href="#ck-users"/></svg></span>
                        <div>
                            <h2>Travellers & extras</h2>
                            <p>{{ $passengerCount }} {{ $passengerCount === 1 ? 'traveller' : 'travellers' }} on this booking</p>
                        </div>
                    </header>
                    @if(count($extras) > 0)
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
                    @else
                        <p class="ck-empty">{{ $hasExtrasStep ? 'No seats or extras chosen. The airline will assign seats at check-in.' : 'This fare has no seats or extras to add online.' }}</p>
                    @endif
                </section>

                <section class="ck-card ck-pay">
                    <header class="ck-card-head">
                        <span class="ck-badge" aria-hidden="true"><svg class="ck-i"><use href="#ck-wallet"/></svg></span>
                        <div>
                            <h2>Payment</h2>
                            <p>Nothing has been charged and no ticket has been issued.</p>
                        </div>
                    </header>
                    <div class="ck-pay-body">
                        <div class="ck-alert is-info">
                            <svg class="ck-i" aria-hidden="true"><use href="#ck-info"/></svg>
                            <div>
                                <strong>Online payment for flights is not switched on yet.</strong>
                                <p>Your flight and extras have been prepared with the airline and the total is on the right. Our team can complete the booking with you.</p>
                            </div>
                        </div>
                        <div class="ck-actions">
                            @if($phone)<a class="ck-btn ck-btn-primary" href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}"><svg class="ck-i" aria-hidden="true"><use href="#ck-phone"/></svg>Call {{ $phone }}</a>@endif
                            @if($mailto)<a class="ck-btn ck-btn-light" href="{{ $mailto }}"><svg class="ck-i" aria-hidden="true"><use href="#ck-mail"/></svg>Email our team</a>@endif
                            <a class="ck-btn ck-btn-ghost" href="{{ route('travel.module', 'flights') }}">Search other flights</a>
                        </div>
                    </div>
                </section>
            </div>

            @include('travel.flights.partials.checkout-aside', ['quote' => $quote, 'currency' => $currency, 'fareTotal' => $fareTotal, 'extras' => $extras, 'grand' => $total])
        </div>
    </div>
</main>
@endsection
