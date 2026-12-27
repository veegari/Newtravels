{{--
    Price panel beside every step.
    Needs: $quote, $currency, $fareTotal (the flight itself), optionally $extras (list), $grand (total), $live (true when the
    extras total is updated by the page as the traveller chooses) and $payNow (true when this page takes a card payment).
--}}
@php
    $extras = $extras ?? [];
    $extrasTotal = collect($extras)->sum(fn ($extra) => $extra['price'] ?? 0);
    $grand = $grand ?? ($fareTotal + $extrasTotal);
    $money = fn ($amount) => number_format((float) $amount, 2);
    $perTraveller = (int) $quote['travellers'] > 0 ? $fareTotal / (int) $quote['travellers'] : $fareTotal;
@endphp
<aside class="ck-aside" aria-label="Price summary">
    <section class="ck-card ck-price" @if(! empty($live)) data-ck-price data-base="{{ $fareTotal }}" data-currency="{{ $currency }}" @endif>
        <header>
            <div>
                <p class="ck-eyebrow">Trip total</p>
                <strong class="ck-price-total" @if(! empty($live)) data-ck-grand @endif>{{ $currency }} {{ $money($grand) }}</strong>
            </div>
            <span class="ck-pill">{{ $quote['travellers'] }} {{ (int) $quote['travellers'] === 1 ? 'traveller' : 'travellers' }}</span>
        </header>
        <dl>
            <div>
                <dt>Flight fare</dt>
                <dd>{{ $currency }} {{ $money($fareTotal) }}</dd>
            </div>
            @if((int) $quote['travellers'] > 1)
                <div class="ck-sub"><dt>per traveller</dt><dd>{{ $currency }} {{ $money($perTraveller) }}</dd></div>
            @endif
            @if(! empty($live))
                <div data-ck-extras-row hidden><dt>Seats & extras</dt><dd data-ck-extras>{{ $currency }} 0.00</dd></div>
            @elseif($extrasTotal > 0)
                <div><dt>Seats & extras</dt><dd>{{ $currency }} {{ $money($extrasTotal) }}</dd></div>
            @endif
        </dl>
        @if(! empty($live))
            <p class="ck-note" data-ck-estimate hidden>Estimate. The airline confirms the exact total on the next step.</p>
        @endif
        <p class="ck-note">Prices are for everyone on this booking, as quoted by the airline.</p>
    </section>

    <section class="ck-card ck-trust" aria-label="Why book with Umepata">
        <ul>
            <li><span><svg class="ck-i" aria-hidden="true"><use href="#ck-shield"/></svg></span>Fare checked with the airline just now</li>
            <li><span><svg class="ck-i" aria-hidden="true"><use href="#ck-lock"/></svg></span>Passport details go to the airline and are not kept in our session</li>
            @if(! empty($payNow))
                <li><span><svg class="ck-i" aria-hidden="true"><use href="#ck-check"/></svg></span>Card payment is handled by Stripe. We never see your card number</li>
            @else
                <li><span><svg class="ck-i" aria-hidden="true"><use href="#ck-check"/></svg></span>Nothing is charged on this page</li>
            @endif
        </ul>
        @if(config('umepata.contact.phone'))
            <p class="ck-help">Need a hand? <a href="tel:{{ preg_replace('/[^\d+]/', '', config('umepata.contact.phone')) }}">{{ config('umepata.contact.phone') }}</a></p>
        @endif
    </section>
</aside>
