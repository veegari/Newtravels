@extends('layouts.customer')
@section('title', $activated ? 'Account activated' : 'Activation link unavailable')
@section('content')
<div class="container pt-auth-wrap">
    <section class="pt-card pt-auth-card text-center">
        <div class="display-5 mb-3">{{ $activated ? '✓' : '!' }}</div>
        <div class="pt-eyebrow mb-2">Customer account</div>
        <h1 class="pt-title mb-2">{{ $activated ? 'You’re all set' : 'Activation link unavailable' }}</h1>
        <p class="pt-muted mb-4">{{ $message }}</p>
        @if ($activated)
            <a class="btn btn-primary w-100" href="{{ route('login') }}">Sign in to your account</a>
        @else
            <form method="POST" action="{{ route('customer.activation.resend') }}" class="text-start">
                @csrf
                <label class="form-label" for="email">Email address used to register</label>
                <input class="form-control mb-3" id="email" name="email" type="email" required autocomplete="email">
                <button class="btn btn-primary w-100" type="submit">Send a new activation link</button>
            </form>
            <div class="mt-3"><a href="{{ route('customer.signup') }}">Create an account</a></div>
        @endif
    </section>
</div>
@endsection
