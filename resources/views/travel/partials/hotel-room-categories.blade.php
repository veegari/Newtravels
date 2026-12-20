{{-- Room categories of a hotel that publishes a rate sheet: photos, and the rack rates of the season that applies today, by meal plan and guests. --}}
@php
    $currency = $categories->first()->currency ?? 'USD';
    // Set when the hotel is closed today: the prices shown are then the ones that apply from the day it reopens.
    $opens = $categories->pluck('opens')->filter()->first();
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
    <p class="hrc-lead">Rates in {{ $currency }}, per room per night.</p>
    @if ($opens)
        <p class="hrc-closed">The hotel is closed until {{ $opens }}. These are the rates from that day.</p>
    @endif

    <div class="hrc-list">
        @foreach ($categories as $category)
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
                    </div>
                    @if ($category->summary)<p class="hrc-summary">{{ $category->summary }}</p>@endif
                    @if ($category->guest_note)<p class="hrc-note">{{ $category->guest_note }}</p>@endif

                    @if (! empty($category->rows))
                        <div class="hrc-scroll">
                            <table class="hrc-table">
                                <caption class="hrc-sr">{{ $category->name }}: {{ $currency }} per room per night</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Guests</th>
                                        @foreach ($category->boards as $board)
                                            @php
                                                // "Half Board (B&B and dinner)": the name, and what it includes in smaller type below it.
                                                $plan = preg_match('/^(.*?)\s*\((.+)\)$/u', $board, $match) ? [$match[1], $match[2]] : [$board, null];
                                            @endphp
                                            <th scope="col">{{ $plan[0] }}@if($plan[1])<span class="hrc-plan-note">{{ $plan[1] }}</span>@endif</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($category->rows as $row)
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
                    @endif
                </div>
            </article>
        @endforeach
    </div>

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
