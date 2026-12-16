<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Booking management') — {{ config('app.name', 'Umepata') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root{--ink:#172033;--muted:#68758a;--line:#e7ebf2;--bg:#f3f5fd;--primary:#0b2443;--accent:#f5bd22}
        *{box-sizing:border-box}body{font-family:Inter,system-ui,sans-serif;background:var(--bg);color:var(--ink);min-height:100vh}
        a{color:var(--primary);text-decoration:none}.admin-nav{background:#fff;border-bottom:1px solid var(--line)}
        .brand{font-weight:800;font-size:1.2rem;color:var(--primary)}.brand-mark{display:inline-grid;place-items:center;background:var(--accent);color:var(--primary);width:32px;height:32px;border-radius:9px;margin-right:8px}
        .main{padding:32px 0 56px}.card-panel{background:#fff;border:1px solid var(--line);border-radius:16px;box-shadow:0 8px 30px rgba(22,39,66,.04)}
        .eyebrow{font-size:.74rem;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--muted)}
        .page-title{font-size:1.55rem;font-weight:800;letter-spacing:-.04em}.muted{color:var(--muted)}
        .stat{padding:18px;border:1px solid var(--line);border-radius:13px;background:#fff;height:100%}.stat-value{font-size:1.6rem;font-weight:800}
        .form-label{font-size:.82rem;font-weight:600}.form-control,.form-select{min-height:44px;border-color:#dce2eb;border-radius:9px}
        .btn-primary{background:var(--primary);border-color:var(--primary);border-radius:9px;font-weight:700}
        .table>:not(caption)>*>*{padding:.8rem .7rem;border-bottom-color:var(--line)}.table thead th{font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:#6b778b;background:#f8f9fc;white-space:nowrap}
        .pill{display:inline-block;padding:.34rem .6rem;border-radius:30px;font-size:.75rem;font-weight:700;background:#eef2f7;color:#47566d;white-space:nowrap}
        .pill-success{background:#e5f6ed;color:#17683b}.pill-warning{background:#fff3d6;color:#805600}.pill-danger{background:#fde8e8;color:#9b2424}.pill-info{background:#e6f1ff;color:#174e83}
        .detail-label{font-size:.75rem;color:var(--muted);margin-bottom:4px}.detail-value{font-weight:650;overflow-wrap:anywhere}
        @media(max-width:767px){.main{padding:20px 0 40px}.page-title{font-size:1.3rem}}
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @fluxAppearance
    @stack('head')
</head>
<body>
<nav class="navbar admin-nav">
    <div class="container d-flex justify-content-between align-items-center">
        <a class="brand d-flex align-items-center" href="{{ route('admin.bookings.index') }}"><span class="brand-mark">U</span>{{ config('app.name', 'Umepata') }} <span class="ms-2 muted fw-semibold small">Administration</span></a>
        <div class="d-flex align-items-center gap-3"><a class="fw-semibold small" href="{{ route('admin.dashboard') }}">Dashboard</a><a class="fw-semibold small" href="{{ route('admin.customers.index') }}">Customers</a><a class="fw-semibold small" href="{{ route('admin.suppliers.index') }}">Suppliers</a><a class="fw-semibold small" href="{{ route('admin.whatsapp.index') }}">WhatsApp</a><a class="fw-semibold small" href="{{ route('admin.inventory.index', 'hotels') }}">Hotels</a><a class="fw-semibold small" href="{{ route('admin.inventory.index', ['hotels', 'type' => 'vacation-rentals']) }}">Vacation rentals</a><a class="fw-semibold small" href="{{ route('admin.houses.index') }}">Houses</a><a class="fw-semibold small" href="{{ route('admin.inventory.index', 'tours') }}">Tours</a><a class="fw-semibold small" href="{{ route('admin.inventory.index', 'cars') }}">Cars</a><a class="fw-semibold small" href="{{ route('admin.bookings.index') }}">Bookings</a><form method="POST" action="{{ route('customer.logout') }}" class="m-0">@csrf<button class="btn btn-outline-dark btn-sm" type="submit">Sign out</button></form></div>
    </div>
</nav>
@if (session('status'))
<div class="container pt-3"><div class="alert alert-success mb-0">{{ session('status') }}</div></div>
@endif
@if ($errors->any())
<div class="container pt-3"><div class="alert alert-danger mb-0"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
@endif
@yield('content')
<footer class="border-top bg-white py-3"><div class="container small muted">© {{ date('Y') }} {{ config('app.name', 'Umepata') }} · Authorized administration</div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
@livewireScripts
@fluxScripts
</body>
</html>
