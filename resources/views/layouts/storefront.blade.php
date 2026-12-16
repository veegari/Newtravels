<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('description', 'Discover stays, flights, tours and car rentals in one place.')">
    <title>@yield('title', 'Discover your next journey') — {{ config('app.name', 'Umepata') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@20..48,400,0,0&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @fluxAppearance
    @stack('head')
</head>
<body class="umepata-site {{ request()->routeIs('home') ? 'is-home' : '' }}">
@php $currentModule = request()->routeIs('travel.module') ? request()->route('module') : null; @endphp
    <header class="site-header">
        <div class="site-container header-inner">
            <a class="site-brand" href="{{ route('home') }}" aria-label="{{ config('app.name', 'Umepata') }} home">
                <img class="site-logo" src="{{ asset('assets/img/umepata-logo.png') }}" alt="{{ config('app.name', 'Umepata') }}">
                <span class="brand-copy"><strong>{{ config('app.name', 'Umepata') }}</strong><small>Find it · Book it · Experience it</small></span>
            </a>
            <details class="mobile-menu">
                <summary aria-label="Open navigation"><span></span><span></span><span></span></summary>
                <nav class="mobile-menu-panel" aria-label="Mobile navigation">
                    <a href="{{ route('travel.module', 'vacation-rentals') }}">Vacation Rentals (bnb)</a>
                    <a href="{{ route('travel.module', 'houses') }}">Houses (Rent/Sale)</a>
                    <a href="{{ route('travel.module', 'hotels') }}">Hotels</a>
                    <a href="{{ route('travel.module', 'flights') }}">Flights</a>
                    <a href="{{ route('travel.module', 'tours') }}">Tours</a>
                    <a href="{{ route('home') }}#services">Explore services</a>
                    @auth
                        <a href="{{ route('customer.bookings') }}">My bookings</a>
                        <a href="{{ route('customer.dashboard') }}">My account</a>
                    @else
                        <a href="{{ route('login') }}">Login</a>
                        <a href="{{ route('customer.signup') }}">Signup</a>
                    @endauth
                </nav>
            </details>
            <nav class="desktop-nav" aria-label="Main navigation">
                <div class="nav-links-group">
                    <a class="nav-services-link" href="{{ route('home') }}#services"><span class="material-symbol" aria-hidden="true">apps</span><span>All Services</span></a>
                    <a href="{{ route('travel.module', 'vacation-rentals') }}"@if ($currentModule === 'vacation-rentals') aria-current="page"@endif aria-label="Vacation Rentals (bnb)"><span class="material-symbol" aria-hidden="true">holiday_village</span><span>Vacation Rentals (bnb)</span></a>
                    <a href="{{ route('travel.module', 'houses') }}"@if ($currentModule === 'houses') aria-current="page"@endif aria-label="Houses (Rent/Sale)"><span class="material-symbol" aria-hidden="true">house</span><span>Houses (Rent/Sale)</span></a>
                    <a href="{{ route('travel.module', 'hotels') }}"@if ($currentModule === 'hotels') aria-current="page"@endif aria-label="Hotels"><span class="material-symbol" aria-hidden="true">hotel</span><span>Hotels</span></a>
                    <a href="{{ route('travel.module', 'flights') }}"@if ($currentModule === 'flights') aria-current="page"@endif><span class="material-symbol" aria-hidden="true">flight</span><span>Flights</span></a>
                    <a href="{{ route('travel.module', 'tours') }}"@if ($currentModule === 'tours') aria-current="page"@endif><span class="material-symbol" aria-hidden="true">tour</span><span>Tours</span></a>
                </div>
                <div class="nav-account-group">
                    @auth
                        @if (auth()->user()->user_type !== 'Customer')
                            <a href="{{ route('admin.bookings.index') }}">Manage bookings</a>
                        @else
                            <a href="{{ route('customer.bookings') }}">My bookings</a>
                        @endif
                        <a href="{{ route('customer.dashboard') }}">My account</a>
                        <form method="POST" action="{{ route('customer.logout') }}">@csrf<button class="header-cta header-cta-light" type="submit">Sign out</button></form>
                    @else
                        <a href="{{ route('login') }}">Login</a>
                        <a class="header-cta" href="{{ route('customer.signup') }}">Signup <span aria-hidden="true">⌄</span></a>
                    @endauth
                </div>
            </nav>
        </div>
    </header>

    @if (session('status') || session('success'))
        <div class="site-container site-alert" role="status">{{ session('status') ?? session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="site-container site-alert site-alert-error" role="alert">
            <strong>Please check the details below.</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @yield('content')

    <footer class="site-footer">
        <div class="footer-cta-wrap">
            <div class="site-container footer-cta">
                <div class="footer-cta-copy">
                    <span class="footer-kicker">YOUR NEXT CHAPTER STARTS HERE</span>
                    <h2>Ready to go somewhere <em>new?</em></h2>
                    <p>Find a place to stay, plan an experience and bring your next journey together.</p>
                </div>
                <div class="footer-cta-actions">
                    <a class="footer-cta-primary" href="{{ route('home') }}#search">Start exploring <span aria-hidden="true">↗</span></a>
                    <a class="footer-cta-secondary" href="{{ route('customer.signup') }}">Create an account</a>
                </div>
                <span class="footer-cta-orbit footer-cta-orbit-one" aria-hidden="true"></span>
                <span class="footer-cta-orbit footer-cta-orbit-two" aria-hidden="true"></span>
            </div>
        </div>
        <div class="site-container footer-main">
            <div class="footer-brand">
                <a class="footer-logo" href="{{ route('home') }}" aria-label="{{ config('app.name', 'Umepata') }} home">
                    <img class="footer-logo-image" src="{{ asset('assets/img/umepata-logo.png') }}" alt="{{ config('app.name', 'Umepata') }}">
                </a>
                <p class="footer-brand-description">The world is full of places worth discovering. Find your stay, plan your experience and make every journey count.</p>
                <a class="footer-discover-link" href="{{ route('home') }}#services">Discover more <span aria-hidden="true">→</span></a>
            </div>
            <div class="footer-column">
                <h3>Explore</h3>
                <a href="{{ route('travel.search', 'flights') }}">Flights <span>↗</span></a>
                <a href="{{ route('travel.search', 'hotels') }}">Hotels <span>↗</span></a>
                <a href="{{ route('travel.search', 'tours') }}">Tours & experiences <span>↗</span></a>
                <a href="{{ route('travel.search', 'cars') }}">Car rentals <span>↗</span></a>
            </div>
            <div class="footer-column">
                <h3>Plan your trip</h3>
                <a href="{{ route('home') }}#search">Find a journey</a>
                <a href="{{ route('home') }}#services">Browse travel services</a>
                <a href="{{ route('customer.signup') }}">Create an account</a>
                <a href="{{ route('login') }}">Sign in</a>
            </div>
            <div class="footer-column footer-account-column">
                <h3>Your bookings</h3>
                @auth
                    <a href="{{ route('customer.bookings') }}">My bookings</a>
                    <a href="{{ route('customer.dashboard') }}">My dashboard</a>
                    <a href="{{ route('customer.profile') }}">My profile</a>
                @else
                    <a href="{{ route('login') }}">View your bookings</a>
                    <a href="{{ route('customer.signup') }}">Join {{ config('app.name', 'Umepata') }}</a>
                @endauth
                <p class="footer-column-note">Keep your travel plans and booking details together in your account.</p>
            </div>
        </div>
        <div class="site-container footer-trust-row">
            <div><span class="footer-trust-icon">✓</span><span><strong>Plan with clarity</strong><small>Know what you are booking</small></span></div>
            <div><span class="footer-trust-icon">⌑</span><span><strong>Your trips in one place</strong><small>Access your booking details</small></span></div>
            <div><span class="footer-trust-icon">↗</span><span><strong>More to discover</strong><small>Stays, tours, flights and cars</small></span></div>
        </div>
        <div class="footer-bottom-wrap">
            <div class="site-container footer-bottom">
                <span>© {{ date('Y') }} {{ config('app.name', 'Umepata') }}. All rights reserved.</span>
                <span class="footer-bottom-tagline">Made for the journeys ahead <b>✳</b></span>
                <a href="{{ route('home') }}">Back to home ↑</a>
            </div>
        </div>
    </footer>
    <script>
        (() => {
            const header = document.querySelector('.site-header');
            if (!header) return;
            const updateHeader = () => header.classList.toggle('is-scrolled', window.scrollY > 24);
            updateHeader();
            window.addEventListener('scroll', updateHeader, { passive: true });
        })();
    </script>
    @livewireScripts
    @fluxScripts
    @stack('scripts')
</body>
</html>
