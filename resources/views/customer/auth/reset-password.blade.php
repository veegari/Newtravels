@extends('layouts.customer')
@section('title', 'Choose a new password')
@section('content')
<div class="container pt-auth-wrap">
    <section class="pt-card pt-auth-card">
        <div class="text-center mb-4"><div class="pt-eyebrow mb-2">Account security</div><h1 class="pt-title mb-2">Choose a new password</h1><p class="pt-muted mb-0">Choose a strong password you haven’t used here before.</p></div>
        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="mb-3"><label class="form-label" for="email">Email address</label><input class="form-control" id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email"></div>
            <div class="mb-3"><label class="form-label" for="password">New password</label><input class="form-control" id="password" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
            <div class="mb-4"><label class="form-label" for="password_confirmation">Confirm new password</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password"></div>
            <button class="btn btn-primary w-100" type="submit">Update password</button>
        </form>
    </section>
</div>
@endsection
