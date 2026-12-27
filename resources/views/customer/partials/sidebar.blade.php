@php
    $sidebarUser = $customer ?? auth()->user();
    $isGuestBooking = ! auth()->check() && $sidebarUser !== null;
@endphp
<aside class="pt-card pt-sidebar">
    <div class="pt-user d-flex align-items-center gap-3">
        <div class="pt-avatar">{{ strtoupper(substr($sidebarUser?->first_name ?? 'G', 0, 1)) }}{{ strtoupper(substr($sidebarUser?->last_name ?? '', 0, 1)) }}</div>
        <div class="min-w-0">
            <div class="fw-bold text-truncate">{{ $isGuestBooking ? 'Guest booking' : trim(($sidebarUser?->first_name ?? '').' '.($sidebarUser?->last_name ?? '')) }}</div>
            @unless ($isGuestBooking)
                <div class="small pt-muted text-truncate">{{ $sidebarUser?->email ?? '' }}</div>
            @endunless
        </div>
    </div>
    @if (! $isGuestBooking)
        <nav class="pt-sidebar-nav">
            <a class="pt-side-link {{ request()->routeIs('customer.dashboard') ? 'active' : '' }}" href="{{ route('customer.dashboard') }}"><span class="pt-side-icon">⌂</span> Overview</a>
            <a class="pt-side-link {{ request()->routeIs('customer.bookings') ? 'active' : '' }}" href="{{ route('customer.bookings') }}"><span class="pt-side-icon">▤</span> My bookings</a>
            <a class="pt-side-link {{ request()->routeIs('customer.profile*') ? 'active' : '' }}" href="{{ route('customer.profile') }}"><span class="pt-side-icon">◎</span> My profile</a>
            <a class="pt-side-link {{ request()->routeIs('customer.wallet') ? 'active' : '' }}" href="{{ route('customer.wallet') }}"><span class="pt-side-icon">▣</span> Wallet</a>
        </nav>
        <form method="POST" action="{{ route('customer.logout') }}" class="mt-3 pt-3 border-top">@csrf<button class="btn btn-outline-dark w-100" type="submit">Sign out</button></form>
    @else
        <p class="small pt-muted mt-3 mb-0">You checked out as a guest. Keep your booking reference to follow up with Umepata.</p>
    @endif
</aside>