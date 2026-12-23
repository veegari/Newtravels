@extends('layouts.storefront')

@section('title', 'Seats and extras | Umepata')

@section('content')
<style>
    .um-seat-map { overflow-x:auto; padding:18px 10px; background:#f7f8fa; border-radius:14px; }
    .um-seat-grid { display:grid; gap:9px; justify-content:center; min-width:max-content; }
    .um-seat-cell { width:54px; height:48px; position:relative; }
    .um-seat-cell input { position:absolute; opacity:0; inset:0; width:100%; height:100%; cursor:pointer; }
    .um-seat-cell span { display:flex; width:100%; height:100%; flex-direction:column; align-items:center; justify-content:center; gap:2px; border:1px solid #9ca3af; border-radius:8px 8px 5px 5px; background:#fff; font-size:12px; font-weight:700; cursor:pointer; }
    .um-seat-cell small { font-size:9px; font-weight:500; line-height:1; }
    .um-seat-cell input:checked + span { background:#083e27; border-color:#083e27; color:#fff; }
    .um-seat-cell input:focus-visible + span { outline:3px solid #fbc103; outline-offset:2px; }
    .um-seat-cell.unavailable span { background:#e5e7eb; border-color:#d1d5db; color:#9ca3af; cursor:not-allowed; }
    .um-seat-cell.exit-row span { border-top:3px solid #d97706; }
    .um-seat-aisle { width:18px; }
    .um-seat-legend { display:flex; flex-wrap:wrap; gap:16px; justify-content:center; margin:12px 0; font-size:12px; }
    .um-seat-legend span:before { content:''; display:inline-block; width:12px; height:12px; border:1px solid #9ca3af; border-radius:3px; vertical-align:-2px; margin-right:5px; background:#fff; }
    .um-seat-legend .taken:before { background:#e5e7eb; }
    .um-seat-legend .chosen:before { background:#083e27; border-color:#083e27; }
</style>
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
                $services = collect(data_get($group, 'services', []));
                $seatServices = $services->map(function ($service) {
                    $meta = data_get($service, 'metadata.seat', []);
                    $name = (string) data_get($service, 'name', '');
                    $row = data_get($meta, 'seatRow');
                    $column = data_get($meta, 'seatColumn');
                    $number = data_get($meta, 'seatNumber');
                    if ((!$row || !$column) && preg_match('/(\d+)\s*([A-Z])/i', $name, $match)) {
                        $row = $row ?: $match[1];
                        $column = $column ?: strtoupper($match[2]);
                    }
                    return ['service' => $service, 'row' => is_numeric($row) ? (int) $row : null,
                        'column' => $column ? strtoupper((string) $column) : null,
                        'number' => $number ?: $name];
                })->filter(fn ($seat) => $seat['row'] !== null && $seat['column'] !== null)->values();
                $seatColumns = $seatServices->pluck('column')->unique()->sort()->values();
                $seatRows = $seatServices->pluck('row')->unique()->sort()->values();
                $seatLookup = $seatServices->keyBy(fn ($seat) => $seat['row'].'-'.$seat['column']);
                $middleColumn = (int) ceil($seatColumns->count() / 2);
            @endphp
            @if($services->isNotEmpty())
                <section style="padding:20px;border:1px solid #ddd;border-radius:12px;margin:18px 0">
                    <h2>{{ $groupType === 'SEAT' ? 'Choose your seat' : ($groupType === 'BAGGAGE' ? 'Additional baggage' : ucfirst(strtolower($groupType)).' options') }}</h2>
                    @if($segment)
                        <p>{{ $segment['direction'] ?? 'Flight' }} · {{ $segment['from'] }} → {{ $segment['to'] }}</p>
                    @endif

                    @if($groupType === 'SEAT' && $seatRows->isNotEmpty() && $seatColumns->isNotEmpty())
                        @for($passenger = 0; $passenger < $passengerCount; $passenger++)
                            <div style="margin:22px 0">
                                <h3 style="font-size:16px;margin-bottom:12px">Traveller {{ $passenger + 1 }}</h3>
                                <div class="um-seat-map">
                                    <div style="text-align:center;font-size:11px;color:#6b7280;margin-bottom:14px">FRONT OF AIRCRAFT</div>
                                    <div class="um-seat-grid" style="grid-template-columns:@if($seatColumns->count() > 3) repeat({{ $middleColumn }},54px) 18px repeat({{ $seatColumns->count() - $middleColumn }},54px) @else repeat({{ $seatColumns->count() }},54px) @endif;">
                                        @foreach($seatRows as $row)
                                            @foreach($seatColumns as $columnIndex => $column)
                                                @php
                                                    $seat = $seatLookup->get($row.'-'.$column);
                                                    $service = $seat['service'] ?? null;
                                                    $available = $service && data_get($service, 'metadata.seat.available', true) !== false;
                                                    $seatId = $service ? (string) data_get($service, 'serviceId') : '';
                                                    $seatPrice = $service ? data_get($service, 'pricing.display.amount') : null;
                                                    $seatCurrency = $service ? data_get($service, 'pricing.display.currency', $currency) : $currency;
                                                    $seatNumber = $seat['number'] ?? ($row.$column);
                                                    $isExit = $service && data_get($service, 'metadata.seat.seatType') === 'exit_row';
                                                @endphp
                                                @if($available && $seatId !== '')
                                                    <label class="um-seat-cell {{ $isExit ? 'exit-row' : '' }}" title="{{ $seatNumber }}@if(is_numeric($seatPrice)) · {{ $seatCurrency }} {{ number_format((float) $seatPrice, 2) }}@endif">
                                                        <input type="radio" name="services[{{ $groupIndex }}][{{ $passenger }}]" value="{{ $seatId }}">
                                                        <span>{{ $seatNumber }}<small>@if(is_numeric($seatPrice)) {{ $seatCurrency }} {{ number_format((float) $seatPrice, 0) }} @else Free @endif</small></span>
                                                    </label>
                                                @else
                                                    <div class="um-seat-cell unavailable" aria-label="Seat unavailable"><span>×</span></div>
                                                @endif
                                                @if($columnIndex + 1 === $middleColumn && $seatColumns->count() > 3)
                                                    <div class="um-seat-aisle" aria-hidden="true"></div>
                                                @endif
                                            @endforeach
                                        @endforeach
                                    </div>
                                    <div class="um-seat-legend"><span>Available</span><span class="chosen">Selected</span><span class="taken">Unavailable</span></div>
                                </div>
                                <label style="display:block;margin-top:10px">
                                    <input type="radio" name="services[{{ $groupIndex }}][{{ $passenger }}]" value="" checked>
                                    No seat selected
                                </label>
                            </div>
                        @endfor
                    @else
                        @for($passenger = 0; $passenger < $passengerCount; $passenger++)
                            <label style="display:block;margin:12px 0">Traveller {{ $passenger + 1 }}
                                <select name="services[{{ $groupIndex }}][{{ $passenger }}]" style="display:block;width:100%;max-width:520px;padding:10px">
                                    <option value="">No selection</option>
                                    @foreach($services as $service)
                                        @php
                                            $servicePrice = data_get($service, 'pricing.display.amount');
                                            $serviceCurrency = data_get($service, 'pricing.display.currency', $currency);
                                            $serviceAvailable = data_get($service, 'metadata.seat.available', true);
                                        @endphp
                                        @if($serviceAvailable)
                                            <option value="{{ data_get($service, 'serviceId') }}">
                                                {{ data_get($service, 'name', 'Extra') }}
                                                @if(is_numeric($servicePrice)) · {{ $serviceCurrency }} {{ number_format((float) $servicePrice, 2) }} @endif
                                            </option>
                                        @endif
                                    @endforeach
                                </select>
                            </label>
                        @endfor
                    @endif
                </section>
            @endif
        @endforeach
        <p><button type="submit" class="fr-button">Continue to final total</button></p>
        <p><small>You can leave every option unselected and continue without extras.</small></p>
    </form>
</main>
@endsection
