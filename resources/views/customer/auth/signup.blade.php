@extends('layouts.customer')
@section('title', 'Create account')
@push('head')
    @if (config('services.recaptcha.site_key') && config('services.recaptcha.secret'))
        <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    @endif
@endpush
@section('content')
<div class="container pt-auth-wrap">
    <section class="pt-card pt-auth-card">
        <div class="text-center mb-4">
            <div class="pt-auth-logo mb-2"><span class="pt-brand-mark">U</span> {{ config('app.name', 'Umepata') }}</div>
            <div class="pt-eyebrow mb-2">Get started</div>
            <h1 class="pt-title mb-2">Create your account</h1>
            <p class="pt-muted mb-0">A few details and you’ll be ready to plan your next trip.</p>
        </div>
        <form method="POST" action="{{ route('customer.signup.submit') }}">
            @csrf
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label" for="first_name">First name</label>
                    <input class="form-control" id="first_name" name="first_name" value="{{ old('first_name') }}" required autocomplete="given-name">
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="last_name">Last name</label>
                    <input class="form-control" id="last_name" name="last_name" value="{{ old('last_name') }}" required autocomplete="family-name">
                </div>
                <div class="col-12">
                    <label class="form-label" for="phone_country_code">Phone country</label>
                    <select class="form-select" id="phone_country_code" name="phone_country_code" required>
                        <option value="">Select country code</option>
                        @foreach ($countries as $country)
                            <option value="{{ $country->id }}" @selected((string) old('phone_country_code') === (string) $country->id)>{{ $country->nicename }} (+{{ $country->phonecode }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="phone">Phone number</label>
                    <input class="form-control" id="phone" name="phone" type="tel" value="{{ old('phone') }}" required autocomplete="tel" placeholder="Your phone number">
                </div>
                <div class="col-12">
                    <label class="form-label" for="user_email">Email address</label>
                    <input class="form-control" id="user_email" name="user_email" type="email" value="{{ old('user_email') }}" required autocomplete="email" placeholder="you@example.com">
                </div>
                <div class="col-12">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control" id="password" name="password" type="password" required minlength="8" autocomplete="new-password" placeholder="At least 8 characters">
                    <div class="form-text">Use at least 8 characters.</div>
                </div>
                @if (config('services.recaptcha.site_key') && config('services.recaptcha.secret'))
                <div class="col-12"><div class="g-recaptcha" data-sitekey="{{ config('services.recaptcha.site_key') }}"></div></div>
                @endif
                <div class="col-12">
                    <p class="small pt-muted mb-0">By creating an account, you agree to our terms of use and privacy policy.</p>
                </div>
                <div class="col-12"><button class="btn btn-primary w-100" type="submit">Create account</button></div>
            </div>
        </form>
        <div class="text-center mt-4 pt-3 border-top"><span class="pt-muted small">Already have an account?</span> <a class="fw-bold ms-1" href="{{ route('login') }}">Sign in</a></div>
    </section>
</div>
@endsection
