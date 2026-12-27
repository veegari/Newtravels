{{--
    Top of every flight checkout page: back button, title, the five steps and the countdown.
    Needs: $step (3 travellers, 4 seats and extras, 5 review), $title, $quote, $expiresAt, $backUrl.
    Optional: $payNow (step 5 is called "Review & pay") and $showTimer (false hides the countdown once the card is paid).
--}}
@php
    $slices = $quote['flight']['slices'] ?? [];
    $first = $slices[0] ?? ['from' => '', 'to' => ''];
    $last = end($slices) ?: $first;
    $roundTrip = count($slices) > 1 && ($last['to'] ?? null) === ($first['from'] ?? null);
    $routeText = ($first['from'] ?? '').($roundTrip ? ' ⇄ ' : ' → ').($roundTrip ? $first['to'] : ($last['to'] ?? ''));
    $steps = [1 => 'Search', 2 => 'Select fare', 3 => 'Traveller details', 4 => 'Seats & extras', 5 => ! empty($payNow) ? 'Review & pay' : 'Review'];
    $totalSeconds = $step <= 3 ? 600 : 1200;
@endphp
<header class="ck-head">
    <a class="ck-back" href="{{ $backUrl }}" aria-label="Go back">
        <svg class="ck-i" aria-hidden="true"><use href="#ck-arrow-left"/></svg>
    </a>
    <div class="ck-head-title">
        <p>Checkout · {{ $routeText }}</p>
        <h1>{{ $title }}</h1>
    </div>

    <ol class="ck-steps" aria-label="Booking progress">
        @foreach($steps as $number => $label)
            <li class="{{ $number < $step ? 'is-done' : ($number === $step ? 'is-current' : '') }}" @if($number === $step) aria-current="step" @endif>
                <span class="ck-step-dot" aria-hidden="true">
                    @if($number < $step)<svg class="ck-i"><use href="#ck-check"/></svg>@else{{ $number }}@endif
                </span>
                <span class="ck-step-label">{{ $label }}</span>
            </li>
        @endforeach
    </ol>
    <p class="ck-steps-phone">Step {{ $step }} of {{ count($steps) }} · <strong>{{ $steps[$step] }}</strong></p>

    @if($showTimer ?? true)
    <div class="ck-timer" data-ck-timer data-expires="{{ $expiresAt }}" data-now="{{ now()->timestamp }}" data-total="{{ $totalSeconds }}" role="timer" aria-live="off">
        <span class="ck-timer-label"><svg class="ck-i" aria-hidden="true"><use href="#ck-clock"/></svg>Time left</span>
        <strong data-ck-time>{{ gmdate('i:s', max(0, min($totalSeconds, $expiresAt - now()->timestamp))) }}</strong>
        <i class="ck-timer-bar" aria-hidden="true"><b data-ck-bar></b></i>
    </div>
    @endif
</header>

<div class="ck-expired" data-ck-expired hidden role="alert">
    <svg class="ck-i" aria-hidden="true"><use href="#ck-alert"/></svg>
    <div>
        <strong>This checkout has timed out.</strong>
        <p>Fares and seats can change, so we stop the clock for your protection. Search again and pick your flight to start fresh.</p>
    </div>
    <a class="ck-btn ck-btn-light" href="{{ route('travel.module', 'flights') }}">Search flights</a>
</div>
