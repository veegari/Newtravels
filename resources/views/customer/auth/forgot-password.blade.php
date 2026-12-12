@extends('layouts.customer')
@section('title', 'Reset password')
@section('content')
<div class="container pt-auth-wrap">
    <section class="pt-card pt-auth-card">
        <div class="text-center mb-4">
            <div class="pt-eyebrow mb-2">Account recovery</div>
            <h1 class="pt-title mb-2">Forgot your password?</h1>
            <p class="pt-muted mb-0">Enter your account email and we’ll send a secure password reset link if an active account matches.</p>
        </div>
        <form method="POST" action="{{ route('password.email') }}">
            @csrf
            <div class="mb-4">
                <label class="form-label" for="email">Email address</label>
                <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" autofocus>
            </div>
            <button class="btn btn-primary w-100" type="submit">Send reset link</button>
        </form>
        <div class="text-center mt-4"><a class="fw-semibold" href="{{ route('login') }}">Back to sign in</a></div>
    </section>
</div>
@endsection
