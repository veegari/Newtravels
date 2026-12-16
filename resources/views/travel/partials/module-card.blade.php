<a class="mp-card" href="{{ $card->url }}"@if(($group ?? '') !== '') data-group="{{ $group }}"@endif @if($hidden ?? false) hidden @endif>
    <span class="mp-card-photo">
        @if($card->image)
            <img src="{{ $card->image }}" alt="" loading="lazy">
        @else
            <span class="mp-card-empty"><svg class="ts-icon" aria-hidden="true"><use href="#{{ $icon }}"/></svg>Photos coming soon</span>
        @endif
        @if($card->badge)<span class="mp-tag is-{{ $card->badge_tone }}">{{ $card->badge }}</span>@endif
    </span>
    <span class="mp-card-body">
        <span class="mp-card-kind">{{ $card->kind }}@if($card->rating > 0) <span class="mp-stars" role="img" aria-label="{{ $card->rating }} {{ $card->rating === 1 ? 'star' : 'stars' }}">{{ str_repeat('★', $card->rating) }}</span>@endif</span>
        <strong class="mp-card-title">{{ $card->title }}</strong>
        @if($card->place !== '')<span class="mp-card-place"><svg class="ts-icon" aria-hidden="true"><use href="#ts-pin"/></svg>{{ $card->place }}</span>@endif
        @if(count($card->facts) > 0)<span class="mp-card-facts">{{ implode(' · ', $card->facts) }}</span>@endif
        <span class="mp-card-foot">
            @if($card->price)<span class="mp-card-price"><b>{{ $card->price }}</b>@if($card->price_note) <small>{{ $card->price_note }}</small>@endif</span>@endif
            <span class="mp-card-link">{{ $card->link_label }} <b aria-hidden="true">→</b></span>
        </span>
    </span>
</a>
