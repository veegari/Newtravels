@extends('layouts.admin')
@section('title', 'Payment settings')
@section('content')
<div class="container main">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div><div class="eyebrow mb-2">Checkout and payment gateways</div><h1 class="page-title mb-1">Payment settings</h1><p class="muted mb-0">Configure Mobile Money processing for Umepata. Credentials are supplied through Laravel Cloud environment variables, not stored in the repository.</p></div>
        <span class="pill {{ $enabled ? 'pill-success' : 'pill-warning' }}">{{ $enabled ? 'Gateway enabled' : 'Gateway disabled' }}</span>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <section class="card-panel p-4">
                <div class="d-flex justify-content-between align-items-center gap-2 mb-3"><h2 class="h5 fw-bold mb-0">Mobile Money</h2><span class="pill {{ $environment === 'live' ? 'pill-info' : 'pill-warning' }}">{{ ucfirst($environment) }}</span></div>
                <p class="small muted">Customers will see one payment option labelled <strong>Mobile Money</strong>, with Vodacom M-Pesa, Airtel Money, Mixx by Yas and HaloPesa branding. The payment processor name is not shown to customers.</p>
                <div class="d-flex flex-wrap gap-2 mb-4">
                    <span class="border rounded-3 px-3 py-2 fw-semibold small">M-Pesa</span>
                    <span class="border rounded-3 px-3 py-2 fw-semibold small">Airtel Money</span>
                    <span class="border rounded-3 px-3 py-2 fw-semibold small">Mixx by Yas</span>
                    <span class="border rounded-3 px-3 py-2 fw-semibold small">HaloPesa</span>
                </div>
                <h3 class="h6 fw-bold">Credential status</h3>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="small muted">API key</span><strong class="small">{{ $apiKeyConfigured ? 'Configured' : 'Not configured' }}</strong></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="small muted">Webhook signing secret</span><strong class="small">{{ $webhookSecretConfigured ? 'Configured' : 'Not configured' }}</strong></div>
                <div class="d-flex justify-content-between py-2"><span class="small muted">Customer checkout</span><strong class="small">{{ $enabled && $apiKeyConfigured && $webhookSecretConfigured ? 'Ready for activation checks' : 'Not available' }}</strong></div>
                <form method="POST" action="{{ route('admin.payments.snippe.test-connection') }}" class="mt-4">@csrf<button class="btn btn-outline-primary px-4" type="submit" {{ $apiKeyConfigured ? '' : 'disabled' }}>Test API connection</button><span class="small muted ms-2">Read-only account balance request.</span></form>
            </section>
        </div>
        <div class="col-lg-5">
            <section class="card-panel p-4 mb-4">
                <div class="eyebrow mb-2">Laravel Cloud environment variables</div>
                <h2 class="h5 fw-bold">Add these when ready</h2>
                <p class="small muted">Set these in the Umepata production environment. Do not paste secret values into GitHub or customer-facing settings.</p>
                <div class="bg-light rounded-3 p-3 small">
                    <div class="mb-2"><code>SNIPPE_API_KEY</code></div>
                    <div class="mb-2"><code>SNIPPE_WEBHOOK_SECRET</code></div>
                    <div class="mb-2"><code>SNIPPE_ENVIRONMENT=sandbox</code></div>
                    <div class="mb-2"><code>SNIPPE_ENABLED=false</code></div>
                    <div><code>SNIPPE_BASE_URL=https://api.snippe.sh</code></div>
                </div>
                <p class="small muted mt-3 mb-0">Keep the gateway disabled until sandbox payments and signed webhooks have been tested. Change to live only after Snippe activates your live API access.</p>
            </section>
            <section class="card-panel p-4">
                <div class="eyebrow mb-2">Webhook callback</div><h2 class="h5 fw-bold">Snippe notifications</h2>
                <label class="form-label" for="snippe-webhook">Callback URL</label>
                <div class="input-group"><input class="form-control" id="snippe-webhook" value="{{ $webhookUrl }}" readonly><button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('snippe-webhook').value)">Copy</button></div>
                <div class="mt-3"><span class="pill {{ $webhookReady ? 'pill-success' : 'pill-warning' }}">{{ $webhookReady ? 'Signing secret configured' : 'Awaiting signing secret' }}</span></div>
                <p class="small muted mt-2 mb-0">Use this HTTPS URL in Snippe's integration settings. Webhook events must be signature-verified before any booking is marked paid.</p>
            </section>
        </div>
    </div>
</div>
@endsection
