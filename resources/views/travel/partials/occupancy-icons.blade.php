{{-- Booking.com-style guest icons. Expects $adults and $children (integers). --}}
@php
    $adultIcons = max(0, (int) ($adults ?? 0));
    $childIcons = max(0, (int) ($children ?? 0));
    $peopleSummary = $adultIcons.' '.($adultIcons === 1 ? 'adult' : 'adults')
        .($childIcons > 0 ? ', '.$childIcons.' '.($childIcons === 1 ? 'child' : 'children') : '');
@endphp
<span class="hrc-people" role="img" aria-label="{{ $peopleSummary }}" title="{{ $peopleSummary }}">
    @for ($i = 0; $i < $adultIcons; $i++)
        <svg class="hrc-person hrc-adult" width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="6.5" r="3.5"/><path d="M5 21v-5.5A5.5 5.5 0 0 1 10.5 10h3a5.5 5.5 0 0 1 5.5 5.5V21z"/></svg>
    @endfor
    @for ($i = 0; $i < $childIcons; $i++)
        <svg class="hrc-person hrc-child" width="13" height="13" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="6.5" r="3.5"/><path d="M5 21v-5.5A5.5 5.5 0 0 1 10.5 10h3a5.5 5.5 0 0 1 5.5 5.5V21z"/></svg>
    @endfor
</span>
