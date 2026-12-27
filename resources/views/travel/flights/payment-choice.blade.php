@extends('layouts.storefront')

@section('title', (($payment['mode'] ?? 'off') === 'off' ? 'Review your flight' : 'Review and pay').' | Umepata')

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
    $mode = $payment['mode'] ?? 'off';
    $payNow = $mode !== 'off'; // the card flow is in use (even once it has finished or failed), so "nothing is charged" would be untrue
    $pageTitle = match ($mode) { 'card' => 'Review and pay', 'retry' => 'Finish your booking', 'failed' => 'Booking not completed', default => 'Review your booking' };
    $callUrl = $phone ? 'tel:'.preg_replace('/[^\d+]/', '', $phone) : null;
@endphp

@section('content')
@include('travel.flights.partials.checkout-icons')
<main class="ck" data-ck>
    <div class="ck-wrap">
        @include('travel.flights.partials.checkout-head', ['step' => 5, 'title' => $pageTitle, 'quote' => $quote, 'expiresAt' => $expiresAt, 'backUrl' => $backUrl, 'payNow' => $payNow, 'showTimer' => in_array($mode, ['card', 'off'], true)])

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

                <section class="ck-card ck-pay" @if(in_array($mode, ['card', 'retry'], true)) data-ck-pay data-pay-mode="{{ $mode }}" data-pay-url="{{ route('customer.flights.nuitee.pay', ['checkout' => $checkoutKey]) }}" @endif @if($mode === 'card') data-pay-key="{{ $payment['publishable_key'] }}" data-pay-secret="{{ $payment['client_secret'] }}" @endif>
                    <header class="ck-card-head">
                        <span class="ck-badge" aria-hidden="true"><svg class="ck-i"><use href="#ck-wallet"/></svg></span>
                        <div>
                            <h2>Payment</h2>
                            @if($mode === 'card')
                                <p>Pay securely by card. Your ticket is requested from the airline as soon as the payment is accepted.</p>
                            @elseif($mode === 'retry')
                                <p>Your card payment has been accepted.</p>
                            @elseif($mode === 'failed')
                                <p>We could not finish this booking.</p>
                            @else
                                <p>Nothing has been charged and no ticket has been issued.</p>
                            @endif
                        </div>
                    </header>
                    <div class="ck-pay-body">
                        @if($mode === 'off')
                            <div class="ck-alert is-info">
                                <svg class="ck-i" aria-hidden="true"><use href="#ck-info"/></svg>
                                <div>
                                    <strong>Our team completes this booking with you</strong>
                                    <p>Your flight and extras are prepared with the airline and the total is on the right. Call or email us and we will take payment and issue your tickets.</p>
                                </div>
                            </div>
                        @endif

                        @if($mode === 'failed')
                            <div class="ck-alert is-error" role="alert">
                                <svg class="ck-i" aria-hidden="true"><use href="#ck-alert"/></svg>
                                <div>
                                    <strong>No ticket was issued</strong>
                                    <p>{{ $payment['message'] }}</p>
                                    @if($prebookId !== '')<p class="ck-ref">Reference: <b>{{ $prebookId }}</b></p>@endif
                                </div>
                            </div>
                        @endif

                        @if(in_array($mode, ['card', 'retry'], true))
                            {{-- Filled in by the page script: errors from the card form, the bank, Stripe or the airline. --}}
                            <div class="ck-alert is-error" data-pay-message role="alert" hidden>
                                <svg class="ck-i" aria-hidden="true"><use href="#ck-alert"/></svg>
                                <div><p data-pay-text></p></div>
                            </div>
                        @endif

                        @if($mode === 'card')
                            <div class="ck-pay-form">
                                <div class="ck-field">
                                    <label for="pay-name">Name on card</label>
                                    <input id="pay-name" name="cardholder" autocomplete="cc-name" data-pay-name>
                                </div>
                                <div class="ck-field">
                                    <label id="pay-card-label">Card details</label>
                                    <div class="ck-stripe" data-pay-card aria-labelledby="pay-card-label"><p class="ck-stripe-loading" data-pay-loading>Loading the secure card form…</p></div>
                                </div>
                                <p class="ck-secure"><svg class="ck-i" aria-hidden="true"><use href="#ck-lock"/></svg>Card details are typed into Stripe's secure fields. Umepata never sees or stores your card number.</p>
                                <button type="button" class="ck-btn ck-btn-primary ck-pay-submit" data-ck-submit data-pay-submit data-label="Pay {{ $currency }} {{ $money($total) }}" data-busy-label="Processing payment…" disabled>Pay {{ $currency }} {{ $money($total) }}</button>
                                <p class="ck-note">Check that every traveller's name matches their passport before you pay. Tickets are issued in the names you entered.</p>
                            </div>
                        @elseif($mode === 'retry')
                            <div class="ck-alert is-warn">
                                <svg class="ck-i" aria-hidden="true"><use href="#ck-alert"/></svg>
                                <div>
                                    <strong>Your card payment is accepted. The ticket is not confirmed yet.</strong>
                                    <p>Please do not pay again. Press the button to finish your booking with the airline.</p>
                                    @if($prebookId !== '')<p class="ck-ref">Reference: <b>{{ $prebookId }}</b></p>@endif
                                </div>
                            </div>
                            <button type="button" class="ck-btn ck-btn-primary ck-pay-submit" data-pay-retry data-label="Finish my booking" data-busy-label="Finishing your booking…">Finish my booking</button>
                        @endif

                        <div class="ck-actions">
                            @if($mode === 'card')<p class="ck-or">Prefer not to pay online? Our team can complete the booking with you.</p>@endif
                            @if($callUrl)<a class="ck-btn {{ $mode === 'off' || $mode === 'failed' ? 'ck-btn-primary' : 'ck-btn-light' }}" href="{{ $callUrl }}"><svg class="ck-i" aria-hidden="true"><use href="#ck-phone"/></svg>Call {{ $phone }}</a>@endif
                            @if($mailto)<a class="ck-btn ck-btn-light" href="{{ $mailto }}"><svg class="ck-i" aria-hidden="true"><use href="#ck-mail"/></svg>Email our team</a>@endif
                            <a class="ck-btn ck-btn-ghost" href="{{ route('travel.module', 'flights') }}">Search other flights</a>
                        </div>
                    </div>
                </section>
            </div>

            @include('travel.flights.partials.checkout-aside', ['quote' => $quote, 'currency' => $currency, 'fareTotal' => $fareTotal, 'extras' => $extras, 'grand' => $total, 'payNow' => $payNow])
        </div>
    </div>
</main>
@endsection
