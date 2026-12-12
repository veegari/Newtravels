@extends('layouts.customer')
@section('title', 'My wallet')
@section('content')
<div class="container pt-main">
    <div class="row g-4">
        <div class="col-lg-3">@include('customer.partials.sidebar')</div>
        <div class="col-lg-9">
            <div class="mb-4"><div class="pt-eyebrow mb-2">Account funds</div><h1 class="pt-title mb-1">My wallet</h1><p class="pt-muted mb-0">Your current account balance.</p></div>
            <section class="pt-card p-4 p-md-5">
                <div class="pt-eyebrow mb-2">Available balance</div>
                <div class="display-5 fw-bold mb-2">{{ $user->currency_id }} {{ number_format((float) ($user->balance ?? 0), 2) }}</div>
                <p class="pt-muted mb-0">Your wallet balance is shown from your existing customer account. Wallet top-ups, withdrawals and transaction history will be connected after the payment workflow has been reviewed.</p>
            </section>
        </div>
    </div>
</div>
@endsection
