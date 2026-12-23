@extends('layouts.storefront')

@section('title', 'Seats and extras | Umepata')

@section('content')
<main class="container" style="max-width:1000px;margin:40px auto;padding:0 18px">
    @if($errors->any())
        <div role="alert" style="padding:12px;border:1px solid #b91c1c;border-radius:8px;margin:16px 0">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    <a href="{{ route('travel.module', 'flights') }}">← Flight search</a>
    <h1>Choose seats and extras</h1>
    <p>{{ $quote['flight']['airline'] }} · {{ $passengerCount }} traveller(s)</p>
    <section style="padding:18px;border:1px solid #ddd;border-radius:12px;margin:20px 0">
        <p><strong>Flight fare:</strong> {{ $currency }} {{ number_format($baseAmount, 2) }}</p>
        <p>Choose available seats or additional baggage below. These options are supplied by the airline; availability and prices can change until confirmed.</p>
    </section>
    <form method="POST" action="{{ route('customer.flights.nuitee.services') }}">
        @csrf
        <input type="hidden" name="checkout_key" value="{{ $checkoutKey }}">
        @foreach($serviceGroups as $groupIndex => $group)
            @php
                $groupType = strtoupper((string) data_get($group, 'type', 'EXTRA'));
                $segment = collect($quote['segments'] ?? [])->firstWhere('segment_key', data_get($group, 'segmentKey'));
                $services = data_get($group, 'services', []);
            @endphp
            @if(count($services))
                <section style="padding:20px;border:1px solid #ddd;border-radius:12px;margin:18px 0">
                    <h2>{{ $groupType === 'SEAT' ? 'Seat selection' : ($groupType === 'BAGGAGE' ? 'Additional baggage' : ucfirst(strtolower($groupType)).' options') }}</h2>
                    @if($segment)
                        <p>{{ $segment['direction'] ?? 'Flight' }} · {{ $segment['from'] }} → {{ $segment['to'] }}</p>
                    @endif
                    @for($passenger = 0; $passenger < $passengerCount; $passenger++)
                        <label style="display:block;margin:12px 0">Traveller {{ $passenger + 1 }}
                            <select name="services[{{ $groupIndex }}][{{ $passenger }}]" style="display:block;width:100%;max-width:520px;padding:10px">
                                <option value="">No selection</option>
                                @foreach($services as $service)
                                    @php
                                        $servicePassenger = strtoupper((string) data_get($service, 'passengerType', 'ALL'));
                                        $servicePrice = data_get($service, 'pricing.display.amount');
                                        $serviceCurrency = data_get($service, 'pricing.display.currency', $currency);
                                        $seatAvailable = data_get($service, 'metadata.seat.available', true);
                                    @endphp
                                    @if($seatAvailable && in_array($servicePassenger, ['ALL', 'ADT', 'CHD', 'INF'], true))
                                        <option value="{{ $service['serviceId'] }}">
                                            {{ $service['name'] ?? ($groupType === 'SEAT' ? 'Seat option' : 'Extra') }}
                                            @if(is_numeric($servicePrice)) · {{ $serviceCurrency }} {{ number_format((float) $servicePrice, 2) }} @endif
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </label>
                    @endfor
                </section>
            @endif
        @endforeach
        <p><button type="submit" class="fr-button">Continue to final total</button></p>
        <p><small>You can leave every option as “No selection” and continue without extras.</small></p>
    </form>
</main>
@endsection
