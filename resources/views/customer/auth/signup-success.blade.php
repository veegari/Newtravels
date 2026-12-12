@extends('layouts.customer')
@section('title', 'Check your email')
@section('content')
<div class="container pt-auth-wrap">
    <section class="pt-card pt-auth-card text-center">
        <div class="display-5 mb-3">✉</div>
        <div class="pt-eyebrow mb-2">One last step</div>
        <h1 class="pt-title mb-2">Check your inbox</h1>
        <p class="pt-muted mb-4">Your account has been created. Open the activation link sent to your email address before signing in.</p>
        <p class="small pt-muted">If the email hasn’t arrived, check your spam folder or request another activation email.</p>
        <form method="POST" action="{{ route('customer.activation.resend') }}" class="text-start mt-4">
            @csrf
            <label class="form-label" for="email">Email address used to register</label>
            <input class="form-control mb-3" id="email" name="email" type="email" required autocomplete="email" value="{{ old('email') }}">
            <button class="btn btn-outline-dark w-100" type="submit">Resend activation email</button>
        </form>
        <div class="mt-4"><a class="fw-bold" href="{{ route('login') }}">Return to sign in</a></div>
    </section>
</div>
@endsection
