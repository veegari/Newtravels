@extends('layouts.storefront')

@section('title', 'Passenger details | Umepata')

@section('content')
<main class="container" style="max-width:960px;margin:40px auto;padding:0 18px">
    @if($errors->any())
        <div role="alert" style="padding:12px;border:1px solid #b91c1c;border-radius:8px;margin:16px 0">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    <a href="{{ url()->previous() }}">← Back to flight results</a>
    <h1>Review fare and passenger details</h1>
    <p>We verified this itinerary with the airline. Check the fare conditions and baggage allowance before entering traveller details.</p>

    <section style="padding:20px;border:1px solid #ddd;border-radius:12px;margin:20px 0">
        <h2>{{ $quote['flight']['airline'] }} · {{ $quote['flight']['slices'][0]['from'] }} to {{ end($quote['flight']['slices'])['to'] }}</h2>
        @foreach($quote['flight']['slices'] as $slice)
            <p><strong>{{ $slice['label'] }}:</strong> {{ $slice['from'] }} → {{ $slice['to'] }}</p>
        @endforeach
        <p><strong>Fare family:</strong> {{ $quote['fare']['family'] ?? 'Not specified by airline' }}</p>
        @if(!empty($quote['fare']['seats_remaining']))
            <p><strong>Seats remaining at this fare:</strong> {{ $quote['fare']['seats_remaining'] }}</p>
        @endif
        <p><strong>Verified fare:</strong> {{ $quote['verified_currency'] }} {{ number_format($quote['verified_amount'], 2) }} total for {{ $quote['travellers'] }} traveller(s)</p>
        @if($quote['price_changed'])
            <p role="alert">The airline updated the fare from {{ $quote['original_currency'] }} {{ number_format($quote['original_amount'], 2) }} to {{ $quote['verified_currency'] }} {{ number_format($quote['verified_amount'], 2) }}. Review and accept the new fare before continuing.</p>
        @endif
        @if(!empty($quote['changes']))
            <p role="alert">The airline reported changes to this offer. Review the itinerary and fare information before continuing.</p>
        @endif
    </section>

    <section style="padding:20px;border:1px solid #ddd;border-radius:12px;margin:20px 0">
        <h2>Included baggage</h2>
        @forelse($quote['baggage'] ?? [] as $bag)
            <p>{{ ucfirst($bag['passengerType'] ?? 'Passenger') }} · {{ ucfirst($bag['bagType'] ?? 'Baggage') }}:
                {{ $bag['pieces'] ?? 0 }} piece(s)
                @if(!empty($bag['weightKg'])) · {{ $bag['weightKg'] }} kg @endif
                @if(!empty($bag['description'])) · {{ $bag['description'] }} @endif
            </p>
        @empty
            <p>The airline did not provide an included baggage allowance for this fare.</p>
        @endforelse
    </section>

    @if(!empty($quote['terms']))
        <section style="padding:20px;border:1px solid #ddd;border-radius:12px;margin:20px 0">
            <h2>Ticket conditions</h2>
            @foreach($quote['terms'] as $term)
                <p>{{ $term['message'] ?? '' }}</p>
            @endforeach
        </section>
    @endif

    <form method="POST" action="{{ route('customer.flights.nuitee.passengers') }}">
        @csrf
        <input type="hidden" name="verified_token" value="{{ $quoteToken }}">
        <h2>Contact person</h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
            <label>First name<input required name="contact[first_name]" autocomplete="given-name" style="display:block;width:100%"></label>
            <label>Last name<input required name="contact[last_name]" autocomplete="family-name" style="display:block;width:100%"></label>
            <label>Email<input required type="email" name="contact[email]" autocomplete="email" style="display:block;width:100%"></label>
            <label>Phone country code<input required name="contact[phone_country_code]" placeholder="255" inputmode="numeric" style="display:block;width:100%"></label>
            <label>Phone number<input required name="contact[phone_number]" inputmode="numeric" style="display:block;width:100%"></label>
        </div>
        @for($i = 0; $i < (int) $quote['travellers']; $i++)
            <section style="border-top:1px solid #ddd;margin-top:24px;padding-top:16px">
                <h2>Traveller {{ $i + 1 }}</h2>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                    <label>First name (as on travel document)<input required name="passengers[{{ $i }}][first_name]" style="display:block;width:100%"></label>
                    <label>Last name (as on travel document)<input required name="passengers[{{ $i }}][last_name]" style="display:block;width:100%"></label>
                    <label>Date of birth<input required type="date" name="passengers[{{ $i }}][birthday]" max="{{ now()->subDay()->format('Y-m-d') }}" style="display:block;width:100%"></label>
                    <label>Gender<select required name="passengers[{{ $i }}][gender]" style="display:block;width:100%"><option value="">Select</option><option value="M">Male</option><option value="F">Female</option></select></label>
                    <label>Nationality (2-letter country code)<input name="passengers[{{ $i }}][nationality]" maxlength="2" placeholder="TZ" style="display:block;width:100%"></label>
                    @if(data_get($quote, 'booking_requirements.document') === 'required')
                        <label>Passport number<input required name="passengers[{{ $i }}][document_number]" autocomplete="off" style="display:block;width:100%"></label>
                        <label>Passport expiry date<input required type="date" name="passengers[{{ $i }}][document_expiry]" min="{{ now()->addDay()->format('Y-m-d') }}" style="display:block;width:100%"></label>
                        <label>Passport issuing country<input required name="passengers[{{ $i }}][document_issue_country]" maxlength="2" placeholder="TZ" style="display:block;width:100%"></label>
                    @endif
                </div>
            </section>
        @endfor
        @if($quote['requires_acceptance'] ?? false)
            <p style="margin-top:20px"><label><input type="checkbox" name="accept_price_change" value="1" required> I have reviewed and accept the updated fare / airline changes.</label></p>
        @endif
        <p style="margin-top:24px"><button type="submit" class="fr-button">Continue to seats and extras</button></p>
        <p><small>Traveller information is sent to Nuitee to create the airline prebook. Umepata does not store passport details in the Laravel session.</small></p>
    </form>
</main>
@endsection
