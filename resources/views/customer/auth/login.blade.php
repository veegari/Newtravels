@extends('layouts.customer')
@section('title', 'Sign in')
@section('content')
<div class="container pt-auth-wrap">
    <section class="pt-card pt-auth-card">
        <div class="text-center mb-4">
            <div class="pt-auth-logo mb-2"><span class="pt-brand-mark">U</span> {{ config('app.name', 'Umepata') }}</div>
            <div class="pt-eyebrow mb-2">Welcome back</div>
            <h1 class="pt-title mb-2">Sign in to your account</h1>
            <p class="pt-muted mb-0">Manage your trips, bookings and profile in one place.</p>
        </div>
        <form method="POST" action="{{ route('customer.login.submit') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="email">Email address</label>
                <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" autofocus placeholder="you@example.com">
            </div>
            <div class="mb-2">
                <label class="form-label" for="password">Password</label>
                <input class="form-control" id="password" name="password" type="password" required autocomplete="current-password" placeholder="Enter your password">
            </div>
            <div class="d-flex justify-content-end mb-4"><a class="small fw-semibold" href="{{ route('password.request') }}">Forgot password?</a></div>
            <button class="btn btn-primary w-100" type="submit">Sign in</button>
        </form>
        <div class="text-center mt-4 pt-3 border-top">
            <span class="pt-muted small">New to {{ config('app.name', 'Umepata') }}?</span>
            <a class="fw-bold ms-1" href="{{ route('customer.signup') }}">Create an account</a>
        </div>
    </section>
</div>
@endsection
