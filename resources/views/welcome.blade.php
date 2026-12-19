@extends('layouts.storefront')

@section('title', 'Discover your next journey')
@section('description', 'Explore flights, hotels, tours and car rentals. Find the right trip and book with confidence.')

@section('content')
<main>
    <section class="home-hero">
        <div class="hero-orb hero-orb-one"></div><div class="hero-orb hero-orb-two"></div>
        <div class="site-container hero-content">
            <div class="hero-copy">
                <span class="eyebrow"><span class="eyebrow-dot"></span> GET IT RIGHT HERE</span>
                <h1><em>More, within reach.</em></h1>
            </div>
            <div class="hero-art" aria-label="Abstract landscape inspired by travel">
                <div class="art-sun"></div><div class="art-mountain art-mountain-back"></div><div class="art-mountain art-mountain-front"></div><div class="art-water"></div>
                <div class="art-stamp"><span>THE WORLD</span><strong>IS<br>WAITING</strong><small>Make it yours.</small></div>
                <div class="art-caption"><span class="caption-mark">✳</span><span><strong>New places.</strong><small>New perspectives.</small></span></div>
            </div>
        </div>
        <div class="hero-bottom-line"></div>
    <section class="ts-section" id="search" aria-label="Search for travel">
        <div class="site-container">
            @include('partials.home-search')
        </div>
    </section>
    </section>

    @include('partials.home-featured')

    @include('partials.home-afcon')
</main>
@endsection
