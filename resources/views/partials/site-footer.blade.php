@php
    $siteName = config('app.name', 'Umepata');
    $contactPhone = trim((string) config('umepata.contact.phone'));
    $contactEmail = trim((string) config('umepata.contact.email'));
    // +255695350970 reads better as +255 695 350 970; any other number is shown as it was saved.
    $contactPhoneShown = preg_replace('/^(\+255)(\d{3})(\d{3})(\d{3})$/', '$1 $2 $3 $4', $contactPhone);
    $contactPhoneLink = preg_replace('/[^\d+]/', '', $contactPhone);
@endphp
<div class="uf-shade" data-footer-shade aria-hidden="true"></div>
<footer class="uf-footer" id="site-footer" data-site-footer>
    <div class="uf-cta-band">
        <div class="uf-wrap uf-cta">
            <div class="uf-cta-copy">
                <span class="uf-kicker">YOUR NEXT CHAPTER STARTS HERE</span>
                <h2>Ready to go somewhere <em>new?</em></h2>
                <p>Find a place to stay, plan an experience and bring your next journey together.</p>
            </div>
            <div class="uf-cta-actions">
                <a class="uf-btn uf-btn-primary" href="{{ route('home') }}#search">Start exploring <span aria-hidden="true">↗</span></a>
                @auth
                    <a class="uf-btn uf-btn-ghost" href="{{ route('customer.bookings') }}">My bookings</a>
                @else
                    <a class="uf-btn uf-btn-ghost" href="{{ route('customer.signup') }}">Create an account</a>
                @endauth
            </div>
        </div>
        <span class="uf-orbit uf-orbit-one" aria-hidden="true"></span>
        <span class="uf-orbit uf-orbit-two" aria-hidden="true"></span>
    </div>

    <div class="uf-wrap uf-top">
        <div class="uf-brand">
            <a href="{{ route('home') }}" aria-label="{{ $siteName }} home">
                <img src="{{ asset('assets/img/umepata-logo.png') }}" alt="{{ $siteName }}" width="190" height="37" decoding="async" loading="lazy">
            </a>
            <p class="uf-tagline">The world is full of places worth discovering. Find your stay, plan your experience and make every journey count.</p>
            <a class="uf-more" href="{{ route('home') }}#services">Discover more <span aria-hidden="true">→</span></a>
        </div>

        <div class="uf-menus">
            <div>
                <h4 class="uf-h">Explore</h4>
                <ul class="uf-menu">
                    <li><a href="{{ route('travel.module', 'vacation-rentals') }}">Vacation Rentals (bnb)</a></li>
                    <li><a href="{{ route('travel.module', 'houses') }}">Houses for rent &amp; sale</a></li>
                    <li><a href="{{ route('travel.module', 'hotels') }}">Hotels</a></li>
                    <li><a href="{{ route('travel.module', 'flights') }}">Flights</a></li>
                    <li><a href="{{ route('travel.module', 'tours') }}">Tours &amp; experiences</a></li>
                    <li><a href="{{ route('travel.search', 'cars') }}">Car rentals</a></li>
                </ul>
            </div>
            <div>
                <h4 class="uf-h">Plan your trip</h4>
                <ul class="uf-menu">
                    <li><a href="{{ route('home') }}#search">Find a journey</a></li>
                    <li><a href="{{ route('home') }}#services">Browse travel services</a></li>
                    <li><a href="{{ route('customer.signup') }}">Create an account</a></li>
                    <li><a href="{{ route('login') }}">Sign in</a></li>
                </ul>
            </div>
            <div>
                <h4 class="uf-h">Your bookings</h4>
                <ul class="uf-menu">
                    @auth
                        <li><a href="{{ route('customer.bookings') }}">My bookings</a></li>
                        <li><a href="{{ route('customer.dashboard') }}">My dashboard</a></li>
                        <li><a href="{{ route('customer.profile') }}">My profile</a></li>
                    @else
                        <li><a href="{{ route('login') }}">View your bookings</a></li>
                        <li><a href="{{ route('customer.signup') }}">Join {{ $siteName }}</a></li>
                    @endauth
                </ul>
                <p class="uf-note">Keep your travel plans and booking details together in your account.</p>
            </div>
        </div>

        @if ($contactPhone !== '' || $contactEmail !== '')
            <div class="uf-side">
                <h4 class="uf-h">Talk to us</h4>
                <p class="uf-note">Questions about a stay, a house or a trip? Our team is happy to help.</p>
                <ul class="uf-contact">
                    @if ($contactPhone !== '')
                        <li>
                            <a href="tel:{{ $contactPhoneLink }}">
                                <span class="uf-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/></svg></span>
                                <span><small>Call us</small><b>{{ $contactPhoneShown }}</b></span>
                            </a>
                        </li>
                    @endif
                    @if ($contactEmail !== '')
                        <li>
                            <a href="mailto:{{ $contactEmail }}">
                                <span class="uf-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></span>
                                <span><small>Email us</small><b>{{ $contactEmail }}</b></span>
                            </a>
                        </li>
                    @endif
                </ul>
            </div>
        @endif
    </div>

    <div class="uf-strip">
        <div class="uf-wrap">
            <div class="uf-mark">
                <span class="uf-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 6v6c0 5 3.4 8.4 8 9 4.6-.6 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/></svg></span>
                <span><strong>Plan with clarity</strong><small>Know what you are booking</small></span>
            </div>
            <div class="uf-mark">
                <span class="uf-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="7" width="16" height="13" rx="2"/><path d="M9 7V5a3 3 0 0 1 6 0v2M4 13h16"/></svg></span>
                <span><strong>Your trips in one place</strong><small>Access your booking details</small></span>
            </div>
            <div class="uf-mark">
                <span class="uf-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5z"/></svg></span>
                <span><strong>More to discover</strong><small>Stays, tours, flights and cars</small></span>
            </div>
        </div>
    </div>

    <div class="uf-bottom">
        <div class="uf-wrap">
            <p class="uf-copy">© {{ date('Y') }} <b>{{ $siteName }}</b>. All rights reserved.</p>
            <p class="uf-end">Made for the journeys ahead <b aria-hidden="true">✳</b></p>
        </div>
    </div>
</footer>
<button type="button" class="uf-top-btn" data-back-to-top aria-label="Back to top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg></button>
