@extends('layouts.storefront')

@section('title', $page['title'])
@section('description', $page['lead'])

@section('content')
@php
    $hasFeatured = $module !== 'flights';
    $groups = $groups ?? null;
    $cards = $cards ?? null;
    $any = $groups !== null ? count($groups) > 0 : ($cards !== null && $cards->isNotEmpty());
@endphp
<main class="mp" data-module="{{ $module }}">
    <section class="mp-hero">
        <div class="mp-wrap">
            <span class="mp-badge"><span class="mp-badge-icon"><svg class="ts-icon" aria-hidden="true"><use href="#{{ $page['icon'] }}"/></svg></span>{{ $page['badge'] }}</span>
            <h1 class="mp-title">{{ $page['headline'] }}</h1>
            <p class="mp-lead">{{ $page['lead'] }}</p>
            <div class="mp-search">
                @include('partials.home-search', ['only' => $module])
            </div>
        </div>
    </section>

    @if($hasFeatured)
        <section class="mp-featured" aria-labelledby="mp-featured-title">
            <div class="mp-wrap">
                <div class="mp-head">
                    <span class="mp-eyebrow">Handpicked for you</span>
                    <h2 id="mp-featured-title">{{ $page['heading'] }}</h2>
                </div>

                @if(! $any)
                    <div class="mp-empty">
                        <svg class="ts-icon" aria-hidden="true"><use href="#{{ $page['icon'] }}"/></svg>
                        <h3>{{ $page['none'] }}</h3>
                        <p>New listings will appear here as soon as they are added.</p>
                    </div>
                @elseif($groups !== null)
                    @foreach($groups as $city => $items)
                        <div class="mp-row">
                            <h3 class="mp-row-title">{{ $city }} <span>{{ $items->count() }}</span></h3>
                            <div class="mp-grid">
                                @foreach($items as $card)
                                    @include('travel.partials.module-card', ['card' => $card, 'icon' => $page['icon']])
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                @else
                    <div class="mp-grid">
                        @foreach($cards as $card)
                            @include('travel.partials.module-card', ['card' => $card, 'icon' => $page['icon']])
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif
</main>
@endsection
