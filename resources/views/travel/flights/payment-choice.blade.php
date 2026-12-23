@extends('layouts.storefront')

@section('title', 'Final flight total | Umepata')

@section('content')
<main class="container" style="max-width:900px;margin:40px auto;padding:0 18px">
    <h1>Final flight review</h1>
    <p>Your flight prebook and any selected extras have been prepared. Review the total below.</p>
    <section style="padding:20px;border:1px solid #ddd;border-radius:12px;margin:20px 0">
        <h2>{{ $quote['flight']['airline'] }}</h2>
        @foreach($quote['flight']['slices'] as $slice)
            <p><strong>{{ $slice['label'] }}:</strong> {{ $slice['from'] }} → {{ $slice['to'] }}</p>
        @endforeach
        <p><strong>Fare family:</strong> {{ $quote['fare']['family'] ?? 'Not specified' }}</p>
        <p><strong>Travellers:</strong> {{ $passengerCount }}</p>
        <p><strong>Extras selected:</strong> {{ count($selectedServices) }}</p>
        <p style="font-size:1.2rem"><strong>Current total:</strong> {{ $currency }} {{ number_format($total, 2) }}</p>
    </section>
    <section style="padding:20px;border:1px solid #ddd;border-radius:12px">
        <h2>Payment choice</h2>
        <p>This is the stopping point for the current implementation. Payment methods have not been connected.</p>
        <p><strong>No payment has been confirmed and no flight booking or ticket has been issued.</strong></p>
        <p>The Nuitee prebook may have created a Stripe PaymentIntent as part of its checkout setup. It has not been confirmed or charged by Umepata.</p>
        <a href="{{ route('travel.module', 'flights') }}">Return to flight search</a>
    </section>
</main>
@endsection
