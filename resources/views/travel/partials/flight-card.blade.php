@php
    $first = $flight['slices'][0];
    $departMinutes = $first['departure'] ? (int) $first['departure']->format('G') * 60 + (int) $first['departure']->format('i') : -1;
    $numbers = [];
    foreach ($flight['slices'] as $slice) {
        foreach ($slice['segments'] as $segment) {
            $numbers[] = $segment['flight'];
        }
    }
    $plural = fn (int $count, string $word): string => $count.' '.$word.($count === 1 ? '' : 's');
    $terms = function (?array $condition, string $yes, string $no): ?string {
        if ($condition === null) {
            return null;
        }
        if (! $condition['allowed']) {
            return $no;
        }

        return $condition['penalty'] > 0 ? $yes.' (fee '.$condition['currency'].' '.number_format($condition['penalty'], 2).')' : $yes;
    };
    $refund = $terms($flight['refund'], 'Refundable', 'Non-refundable');
    $change = $terms($flight['change'], 'Changes allowed', 'No changes');
@endphp

<article class="fr-card" data-flight data-rank="{{ $rank }}" data-price="{{ $flight['amount'] }}" data-duration="{{ $flight['duration'] ?? '' }}" data-stops="{{ min($flight['stops'], 2) }}" data-airline="{{ $flight['airline'] }}" data-supplier="{{ $flight['supplier'] }}" data-depart="{{ $departMinutes }}">
    <div class="fr-main">
        <div class="fr-airline">
            <span class="fr-logo" aria-hidden="true">
                <span>{{ strtoupper(substr($flight['airline_code'] ?: $flight['airline'], 0, 2)) }}</span>
                @if($flight['logo'])
                    <img src="{{ $flight['logo'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">
                @endif
            </span>
            <div>
                <h3>{{ $flight['airline'] }}</h3>
                <p>{{ implode(' · ', array_filter($numbers)) }}</p>
            </div>
            @if($badges)
                <ul class="fr-badges">
                    @foreach($badges as $badge)
                        <li class="fr-badge-{{ strtolower($badge) }}">{{ $badge }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        @foreach($flight['slices'] as $slice)
            <div class="fr-slice">
                <p class="fr-leg"><strong>{{ $slice['label'] }}</strong><span>{{ $slice['departure']?->format('D j M') }}</span></p>
                <p class="fr-point">
                    <strong>{{ $slice['departure']?->format('H:i') ?? '—' }}</strong>
                    <span>{{ $slice['from'] }}</span>
                </p>
                <div class="fr-path">
                    <span>{{ $slice['duration'] !== null ? $duration($slice['duration']) : '' }}</span>
                    <i aria-hidden="true">
                        @for($stop = 0; $stop < min($slice['stops'], 3); $stop++)<b></b>@endfor
                        <svg class="fr-icon"><use href="#fr-plane"/></svg>
                    </i>
                    <span class="{{ $slice['stops'] === 0 ? 'is-direct' : '' }}">{{ $slice['stops'] === 0 ? 'Non-stop' : $plural($slice['stops'], 'stop').' · '.implode(', ', $slice['via']) }}</span>
                </div>
                <p class="fr-point fr-point-end">
                    <strong>{{ $slice['arrival']?->format('H:i') ?? '—' }}@if($slice['day_offset'])<sup>{{ $slice['day_offset'] > 0 ? '+' : '' }}{{ $slice['day_offset'] }}</sup>@endif</strong>
                    <span>{{ $slice['to'] }}</span>
                </p>
            </div>
        @endforeach
    </div>

    <div class="fr-price">
        <p><small>{{ $flight['currency'] }}</small><strong>{{ number_format($flight['amount'], 2) }}</strong></p>
        <span>Total for {{ $party }}</span>
        @if(($flight['supplier'] ?? '') === 'nuitee' && !empty($flight['checkout_token']))
            <form method="POST" action="{{ route('customer.flights.nuitee.select') }}" class="fr-select-flight">
                @csrf
                <input type="hidden" name="checkout_token" value="{{ $flight['checkout_token'] }}">
                <button type="submit" class="fr-button">Select flight</button>
            </form>
        @else
            <em>{{ $sourceName }} · booking not open</em>
        @endif
    </div>

    <details class="fr-details">
        <summary>
            <span class="fr-chips">
                @if($flight['cabin'])<span>{{ $flight['cabin'] }}</span>@endif
                @if($flight['carry_on'] !== null)
                    <span><svg class="fr-icon" aria-hidden="true"><use href="#fr-bag"/></svg>{{ $flight['carry_on'] ? $plural($flight['carry_on'], 'cabin bag') : 'No cabin bag' }}</span>
                @endif
                @if($flight['checked'] !== null)
                    <span><svg class="fr-icon" aria-hidden="true"><use href="#fr-bag"/></svg>{{ $flight['checked'] ? $plural($flight['checked'], 'checked bag') : 'No checked bag' }}</span>
                @endif
                @if($flight['refund'])
                    <span class="{{ $flight['refund']['allowed'] ? 'is-good' : '' }}">{{ $flight['refund']['allowed'] ? 'Refundable' : 'Non-refundable' }}</span>
                @endif
            </span>
            <span class="fr-details-toggle">Flight details<svg class="fr-icon" aria-hidden="true"><use href="#fr-chevron"/></svg></span>
        </summary>

        <div class="fr-detail-body">
            @foreach($flight['slices'] as $slice)
                <section>
                    <h4>{{ $slice['label'] }} · {{ $slice['from_city'] }} to {{ $slice['to_city'] }}@if($slice['fare_brand']) <span>{{ $slice['fare_brand'] }}</span>@endif</h4>
                    @foreach($slice['segments'] as $segment)
                        <div class="fr-segment">
                            <p><time>{{ $segment['departure']?->format('H:i') ?? '—' }}</time><span><strong>{{ $segment['from'] }}</strong> {{ $segment['from_name'] }}{{ $segment['from_terminal'] ? ' · Terminal '.$segment['from_terminal'] : '' }}</span></p>
                            <p class="fr-segment-meta">{{ implode(' · ', array_filter([str_contains($segment['flight'], $segment['carrier']) ? $segment['flight'] : $segment['carrier'].' '.$segment['flight'], $segment['aircraft'], $segment['duration'] !== null ? $duration($segment['duration']) : null])) }}@if($segment['operated_by']) · Operated by {{ $segment['operated_by'] }}@endif</p>
                            <p><time>{{ $segment['arrival']?->format('H:i') ?? '—' }}</time><span><strong>{{ $segment['to'] }}</strong> {{ $segment['to_name'] }}{{ $segment['to_terminal'] ? ' · Terminal '.$segment['to_terminal'] : '' }}</span></p>
                        </div>
                        @if($segment['layover'] !== null)
                            <p class="fr-layover">{{ $duration($segment['layover']) }} layover in {{ $segment['to'] }}</p>
                        @endif
                    @endforeach
                </section>
            @endforeach

            <ul class="fr-terms">
                <li>{{ $refund ?? 'Refund terms not provided' }}</li>
                <li>{{ $change ?? 'Change terms not provided' }}</li>
                @if($flight['expires_at'])
                    <li>Fare expires {{ $flight['expires_at']->setTimezone(new DateTimeZone(config('app.timezone')))->format('j M, H:i') }} (Tanzania time)</li>
                @endif
            </ul>
        </div>
    </details>
</article>
