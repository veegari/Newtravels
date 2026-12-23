{{-- The prices of one room as a table: a row for every season and meal plan, a column for every guest count.
     Needs $grid (built by the staff rate import). With $marks the table also shows what is new, what changes
     (the old price under the new one) and what is removed. --}}
@once
    <style>
        .hrr-grid th, .hrr-grid td { font-size: .875rem; }
        .hrr-grid td { white-space: nowrap; }
        .hrr-grid th { font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; vertical-align: bottom; }
        .hrr-grid .hrr-season { min-width: 11rem; white-space: normal; }
        .hrr-grid .hrr-plan { min-width: 9.5rem; }
        .hrr-grid th.hrr-guests { min-width: 6.5rem; white-space: normal; overflow-wrap: anywhere; }
        .hrr-grid .hrr-changed { background: #fff3cd; }
        .hrr-grid .hrr-new { background: #d1e7dd; }
        .hrr-grid .hrr-removed { background: #f8d7da; }
        .hrr-grid .hrr-none { color: #adb5bd; }
        .hrr-grid .hrr-was { font-size: .75rem; color: #6c757d; text-decoration: line-through; }
    </style>
@endonce
@php
    $marks = $marks ?? false;
    $money = fn ($value): string => fmod((float) $value, 1.0) === 0.0 ? number_format((float) $value, 0) : number_format((float) $value, 2);
@endphp
<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle mb-0 hrr-grid">
        <thead>
            <tr>
                <th class="hrr-season">Season</th>
                <th class="hrr-plan">Meal plan</th>
                @foreach($grid['occupancies'] as $label)<th class="text-end hrr-guests">{{ $label }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($grid['rows'] as $row)
                <tr>
                    <td class="hrr-season">
                        <strong>{{ $row['season'] }}</strong>
                        @if($row['dates'] !== '' || $row['old_dates'])
                            <div class="small muted">{{ $row['dates'] }}@if($row['old_dates']) <span class="text-warning-emphasis">(dates were {{ $row['old_dates'] }})</span>@endif</div>
                        @endif
                    </td>
                    <td class="hrr-plan">{{ $row['board'] }}</td>
                    @foreach($row['cells'] as $cell)
                        @php($state = $cell['state'])
                        <td class="text-end {{ $marks ? 'hrr-'.$state : ($state === 'none' ? 'hrr-none' : '') }}">
                            @if($state === 'none')
                                –
                            @elseif($state === 'removed' && $marks)
                                <span class="text-danger fw-semibold">removed</span>
                                <div class="hrr-was">{{ $money($cell['was']) }}</div>
                            @elseif($state === 'changed' && $marks)
                                <strong>{{ $money($cell['now']) }}</strong>
                                <div class="hrr-was">{{ $money($cell['was']) }}</div>
                            @else
                                {{ $money($cell['now']) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
