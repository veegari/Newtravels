{{-- Room categories of a hotel that publishes a rate sheet: photos, and rack rates by season, board plan and guests. --}}
@php
    $currency = $categories->first()->currency ?? 'USD';
    $money = fn (?float $amount): string => $amount === null ? '' : number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    // The policy and cancellation notes are saved as one line per point; "Label: text" lines show the label in bold.
    $noteLines = function (?string $text): array {
        return collect(preg_split('/\R/', trim(strip_tags((string) $text))))
            ->map(fn ($line) => trim((string) $line))->filter()
            ->map(function (string $line): array {
                $label = null;
                if (preg_match('/^([^:]{2,40}):\s+(.+)$/u', $line, $match)) {
                    [$label, $line] = [$match[1], $match[2]];
                }

                return ['label' => $label, 'text' => $line];
            })->values()->all();
    };
    $policy = $noteLines($item->policy ?? '');
    $cancellation = $noteLines($item->cancellation ?? '');
@endphp
<section class="hrc" id="rooms" aria-labelledby="hrc-title">
    <h2 id="hrc-title">Rooms and rates</h2>
    <p class="hrc-lead">Rack rates in {{ $currency }}, per room per night. Open a board plan to see the rate for each season and number of guests.</p>

    <div class="hrc-list">
        @foreach ($categories as $category)
            @php
                $seasons = $category->boards[0]['seasons'] ?? [];
            @endphp
            <article class="hrc-card" id="room-category-{{ $category->id }}">
                @if (! empty($category->photos))
                    <div class="hrc-photos hrc-photos-{{ min(count($category->photos), 4) }}">
                        @foreach (array_slice($category->photos, 0, 4) as $number => $photo)
                            <img src="{{ $photo }}" alt="{{ $category->name }}, photo {{ $number + 1 }}" @if($number > 0) loading="lazy" @endif>
                        @endforeach
                    </div>
                @endif

                <div class="hrc-body">
                    <div class="hrc-head">
                        <h3>{{ $category->name }}</h3>
                        @if ($category->units)
                            <span class="hrc-units">{{ $category->units }} {{ $category->units === 1 ? 'room' : 'rooms' }}</span>
                        @endif
                    </div>
                    @if ($category->summary)<p class="hrc-summary">{{ $category->summary }}</p>@endif
                    @if ($category->guest_note)<p class="hrc-note">{{ $category->guest_note }}</p>@endif

                    @if (! empty($seasons))
                        <dl class="hrc-seasons">
                            @foreach ($seasons as $season)
                                <div><dt>{{ $season['name'] }}</dt><dd>{{ $season['dates'] }}</dd></div>
                            @endforeach
                        </dl>
                    @endif

                    @foreach ($category->boards as $index => $board)
                        <details class="hrc-board" @if($index === 0) open @endif>
                            <summary>{{ $board['name'] }}</summary>
                            <div class="hrc-scroll">
                                <table class="hrc-table">
                                    <caption class="hrc-sr">{{ $category->name }}: {{ $board['name'] }}, {{ $currency }} per room per night</caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">Guests</th>
                                            @foreach ($board['seasons'] as $season)
                                                <th scope="col">{{ $season['name'] }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($board['rows'] as $row)
                                            <tr>
                                                <th scope="row">{{ $row['label'] }}</th>
                                                @foreach ($row['amounts'] as $amount)
                                                    <td>@if($amount === null)<span aria-label="not offered">&ndash;</span>@else{{ $money($amount) }}@endif</td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endforeach
                </div>
            </article>
        @endforeach
    </div>

    <p class="hrc-footnote">These are published rack rates, shown for information. Rooms are not booked on this page: send us your dates, room category and guests and our team will confirm availability and the rate.</p>

    @if (! empty($policy))
        <h3 class="hrc-subtitle">Good to know</h3>
        <ul class="hrc-notes">
            @foreach ($policy as $line)
                <li>@if($line['label'])<strong>{{ $line['label'] }}</strong> @endif{{ $line['text'] }}</li>
            @endforeach
        </ul>
    @endif

    @if (! empty($cancellation))
        <h3 class="hrc-subtitle">Cancellation</h3>
        <ul class="hrc-notes">
            @foreach ($cancellation as $line)
                <li>@if($line['label'])<strong>{{ $line['label'] }}</strong> @endif{{ $line['text'] }}</li>
            @endforeach
        </ul>
    @endif
</section>
