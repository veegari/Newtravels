@extends('layouts.storefront')

@section('title', 'Payment options | Umepata')

@section('content')
<main class="container" style="max-width:900px;margin:40px auto;padding:0 18px">
    <h1>Review your flight</h1>
    <p>Your passenger details have been entered. This is the payment-choice stage; no reservation or payment has been created.</p>
    <section style="padding:20px;border:1px solid #ddd;border-radius:12px;margin:20px 0">
        <h2>{{ $quote['flight']['airline'] }}</h2>
        @foreach($quote['flight']['slices'] as $slice)
            <p><strong>{{ $slice['label'] }}:</strong> {{ $slice['from'] }} → {{ $slice['to'] }}</p>
        @endforeach
        <p><strong>Total airline fare:</strong> {{ $quote['verified_currency'] }} {{ number_format($quote['verified_amount'], 2) }}</p>
        <p><strong>Travellers:</strong> {{ count($passengers) }}</p>
        <p><strong>Contact:</strong> {{ $contact['first_name'] }} {{ $contact['last_name'] }} · {{ $contact['email'] }}</p>
        <p><strong>Reference:</strong> {{ $reference }}</p>
    </section>
    <section style="padding:20px;border:1px solid #ddd;border-radius:12px">
        <h2>Choose how to pay</h2>
        <p>Payment methods have not yet been connected to this Nuitee booking flow. No method is selectable yet.</p>
        <ul>
            <li>Card / online payment — awaiting gateway configuration</li>
            <li>Mobile money — awaiting gateway configuration</li>
        </ul>
        <p>We have stopped here as requested. No Nuitee prebook, Stripe PaymentIntent, payment request, or airline booking has been created.</p>
        <a href="{{ route('travel.module', 'flights') }}">Return to flight search</a>
    </section>
</main>
@endsection
