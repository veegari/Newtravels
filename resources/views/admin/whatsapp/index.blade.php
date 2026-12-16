@extends('layouts.admin')
@section('title', 'WhatsApp settings')
@section('content')
<div class="container main">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div><div class="eyebrow mb-2">Customer communications</div><h1 class="page-title mb-1">WhatsApp Cloud API</h1><p class="muted mb-0">Manage Umepata's dedicated WhatsApp number and Meta webhook connection.</p></div>
        <span class="pill {{ ($settings->connection_status ?? 'not_configured') === 'connected' ? 'pill-success' : 'pill-warning' }}">{{ str_replace('_', ' ', ucfirst($settings->connection_status ?? 'not configured')) }}</span>
    </div>
    <div class="row g-4">
        <div class="col-lg-7"><section class="card-panel p-4">
            <h2 class="h5 fw-bold mb-1">API credentials</h2><p class="small muted">Credentials are encrypted in the database. Saved secrets are never displayed; leave a field blank to retain its value.</p>
            <form method="POST" action="{{ route('admin.whatsapp.update') }}">@csrf @method('PUT')
                @foreach (['access_token' => 'Permanent Access Token', 'phone_number_id' => 'Phone Number ID', 'business_account_id' => 'WhatsApp Business Account ID', 'app_id' => 'Meta App ID', 'app_secret' => 'Meta App Secret', 'verify_token' => 'Webhook Verify Token'] as $field => $label)
                    <label class="form-label" for="wa-{{ $field }}">{{ $label }}</label>
                    <input class="form-control mb-1" id="wa-{{ $field }}" name="credentials[{{ $field }}]" type="{{ in_array($field, ['phone_number_id', 'business_account_id', 'app_id'], true) ? 'text' : 'password' }}" autocomplete="new-password" placeholder="{{ $configured[$field] ? 'Saved securely — leave blank to keep current value' : 'Enter '.$label }}">
                    <div class="small muted mb-3">{{ $configured[$field] ? 'Configured' : 'Not configured' }}</div>
                @endforeach
                <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="wa-enabled" name="enabled" value="1" @checked((bool) ($settings->enabled ?? false))><label class="form-check-label fw-semibold" for="wa-enabled">Enable WhatsApp integration</label></div>
                <button class="btn btn-primary px-4" type="submit">Save WhatsApp settings</button>
            </form>
            <form method="POST" action="{{ route('admin.whatsapp.test-connection') }}" class="mt-3">@csrf<button class="btn btn-outline-primary px-4" type="submit">Test Meta API connection</button><span class="small muted ms-2">Read-only phone-number lookup.</span></form>
        </section></div>
        <div class="col-lg-5">
            <section class="card-panel p-4 mb-4"><div class="eyebrow mb-2">Meta webhook</div><h2 class="h5 fw-bold">Callback configuration</h2><p class="small muted">Use this callback in Meta Developer Dashboard → WhatsApp → Configuration.</p>
                <label class="form-label">Callback URL</label><div class="input-group mb-3"><input class="form-control" id="wa-callback" value="{{ $callbackUrl }}" readonly><button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('wa-callback').value)">Copy</button></div>
                <div class="small mb-3"><span class="pill {{ $webhookReady ? 'pill-success' : 'pill-warning' }}">{{ $webhookReady ? 'Webhook secrets configured' : 'Webhook setup incomplete' }}</span></div>
                <p class="small mb-1"><strong>Subscribe to:</strong> <code>messages</code></p><p class="small muted mb-0">The Verify Token must match the saved value. Meta App Secret validates signed webhook notifications.</p>
            </section>
            <section class="card-panel p-4"><div class="eyebrow mb-2">Connection activity</div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="small muted">Last API test</span><strong class="small">{{ $settings?->last_tested_at ?? 'Never' }}</strong></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="small muted">Webhook verified</span><strong class="small">{{ $settings?->webhook_verified_at ?? 'Not yet' }}</strong></div>
                <div class="d-flex justify-content-between py-2"><span class="small muted">Last webhook event</span><strong class="small">{{ $settings?->last_webhook_at ?? 'None received' }}</strong></div>
                @if ($settings?->last_error)<div class="alert alert-danger small mt-3 mb-0">{{ $settings->last_error }}</div>@endif
            </section>
        </div>
    </div>
    <div class="alert alert-info mt-4 mb-0">This sets up credentials and webhook verification. Incoming messages are currently acknowledged and counted; an admin inbox, automated replies and BnB owner onboarding workflows are separate next steps.</div>
</div>
@endsection