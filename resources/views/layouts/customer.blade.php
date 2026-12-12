<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'My Account') — {{ config('app.name', 'Umepata') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root{--pt-ink:#172033;--pt-muted:#68758a;--pt-line:#e7ebf2;--pt-bg:#f3f5fd;--pt-primary:#0b2443;--pt-accent:#f5bd22;--pt-radius:16px}
        *{box-sizing:border-box}body{font-family:Inter,system-ui,sans-serif;background:var(--pt-bg);color:var(--pt-ink);min-height:100vh}
        a{color:var(--pt-primary);text-decoration:none}a:hover{color:#31577e}
        .pt-navbar{background:#fff;border-bottom:1px solid var(--pt-line);box-shadow:0 2px 12px rgba(19,35,59,.04)}
        .pt-brand{font-weight:800;font-size:1.35rem;letter-spacing:-.05em;color:var(--pt-primary)}.pt-brand-mark{display:inline-grid;place-items:center;background:var(--pt-accent);color:var(--pt-primary);width:34px;height:34px;border-radius:10px;margin-right:8px}
        .pt-nav-link{font-size:.9rem;font-weight:600;color:#526078;padding:.7rem .85rem;border-radius:10px}.pt-nav-link:hover,.pt-nav-link.active{background:#f0f3f8;color:var(--pt-primary)}
        .pt-main{padding:36px 0 64px}.pt-card{background:#fff;border:1px solid var(--pt-line);border-radius:var(--pt-radius);box-shadow:0 8px 30px rgba(22,39,66,.045)}
        .pt-sidebar{padding:18px}.pt-user{padding:16px 12px 20px;border-bottom:1px solid var(--pt-line);margin-bottom:14px}
        .pt-avatar{width:48px;height:48px;border-radius:50%;display:grid;place-items:center;background:#fff3c9;color:#7a5600;font-weight:800;font-size:1.1rem}
        .pt-side-link{display:flex;align-items:center;gap:11px;padding:11px 12px;border-radius:10px;color:#58667c;font-size:.9rem;font-weight:600;margin:3px 0}
        .pt-side-link:hover,.pt-side-link.active{background:#fff4d1;color:var(--pt-primary)}.pt-side-icon{width:22px;text-align:center;font-size:1.05rem}
        .pt-content{padding:26px}.pt-eyebrow{font-size:.75rem;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--pt-muted)}
        .pt-title{font-size:1.55rem;font-weight:800;letter-spacing:-.04em}.pt-muted{color:var(--pt-muted)}
        .pt-stat{height:100%;padding:20px;border-radius:14px;border:1px solid var(--pt-line);background:#fff}.pt-stat-label{font-size:.82rem;color:var(--pt-muted)}.pt-stat-value{font-size:1.6rem;font-weight:800;letter-spacing:-.04em}
        .form-label{font-size:.86rem;font-weight:600;color:#344258}.form-control,.form-select{min-height:48px;border-color:#dce2eb;border-radius:10px;padding:.7rem .9rem}.form-control:focus,.form-select:focus{border-color:#879bb5;box-shadow:0 0 0 .2rem rgba(11,36,67,.09)}
        .btn-primary{background:var(--pt-primary);border-color:var(--pt-primary);border-radius:10px;font-weight:700;padding:.75rem 1.15rem}.btn-primary:hover{background:#173c66;border-color:#173c66}
        .btn-accent{background:var(--pt-accent);border-color:var(--pt-accent);color:#182b43;border-radius:10px;font-weight:700;padding:.75rem 1.15rem}.btn-accent:hover{background:#e8ae10;border-color:#e8ae10;color:#182b43}
        .btn-outline-dark{border-radius:10px;font-weight:600}.pt-auth-wrap{min-height:calc(100vh - 145px);display:grid;place-items:center;padding:36px 0}
        .pt-auth-card{width:min(100%,520px);padding:clamp(24px,5vw,42px)}.pt-auth-logo{font-weight:800;font-size:1.3rem;letter-spacing:-.05em}
        .pt-footer{border-top:1px solid var(--pt-line);background:#fff;color:var(--pt-muted);font-size:.82rem;padding:20px 0}
        .table>:not(caption)>*>*{padding:.9rem .75rem;border-bottom-color:var(--pt-line)}.table thead th{font-size:.75rem;text-transform:uppercase;letter-spacing:.05em;color:#6b778b;font-weight:700;background:#f8f9fc;white-space:nowrap}
        .badge-soft{background:#eef2f7;color:#47566d;border-radius:30px;padding:.4rem .65rem;font-weight:600}
        @media(max-width:767.98px){.pt-main{padding:22px 0 42px}.pt-content{padding:19px}.pt-sidebar{padding:12px}.pt-sidebar-nav{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:3px}.pt-side-link{font-size:.8rem;padding:10px 8px}.pt-title{font-size:1.35rem}}
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @fluxAppearance
    @stack('head')
</head>
<body>
<nav class="navbar navbar-expand-lg pt-navbar">
    <div class="container">
        <a class="navbar-brand pt-brand d-flex align-items-center" href="{{ route('home') }}"><span class="pt-brand-mark">U</span><span>{{ config('app.name', 'Umepata') }}</span></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#ptNav" aria-controls="ptNav" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="ptNav">
            <div class="ms-auto d-flex flex-column flex-lg-row align-items-lg-center gap-lg-2 py-3 py-lg-0">
                <a class="pt-nav-link" href="{{ route('home') }}">Explore</a>
                @auth
                    @if (auth()->user()->user_type !== 'Customer')
                        <a class="pt-nav-link" href="{{ route('admin.bookings.index') }}">Manage bookings</a>
                    @else
                        <a class="pt-nav-link" href="{{ route('customer.bookings') }}">My bookings</a>
                    @endif
                    <a class="pt-nav-link" href="{{ route('customer.dashboard') }}">My account</a>
                    <form method="POST" action="{{ route('customer.logout') }}" class="m-0">@csrf<button class="btn btn-outline-dark btn-sm px-3" type="submit">Sign out</button></form>
                @else
                    <a class="pt-nav-link" href="{{ route('login') }}">Sign in</a>
                    <a class="btn btn-accent btn-sm px-3 py-2" href="{{ route('customer.signup') }}">Create account</a>
                @endauth
            </div>
        </div>
    </div>
</nav>
@if (session('status') || session('success'))
<div class="container pt-3">
    <div class="alert alert-success alert-dismissible fade show mb-0" role="status">{{ session('status') ?? session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
</div>
@endif
@if ($errors->any())
<div class="container pt-3">
    <div class="alert alert-danger mb-0" role="alert"><div class="fw-bold mb-1">Please check the details below.</div><ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
</div>
@endif
@yield('content')
<footer class="pt-footer"><div class="container d-flex flex-column flex-sm-row justify-content-between gap-2"><span>© {{ date('Y') }} {{ config('app.name', 'Umepata') }}</span><span>Secure customer account</span></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
@livewireScripts
@fluxScripts
</body>
</html>
