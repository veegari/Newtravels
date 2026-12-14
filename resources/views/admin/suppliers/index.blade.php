@extends('layouts.admin')
@section('title', 'Supplier integrations')
@section('content')
<div class="container main">
    <div class="mb-4">
        <div class="eyebrow mb-2">Connectivity and credentials</div>
        <h1 class="page-title mb-1">Supplier integrations</h1>
        <p class="muted mb-0">Configure external inventory providers. API secrets are encrypted before being stored and are never displayed after saving.</p>
    </div>
    <div class="alert alert-info">Supplier activation is intentionally locked until each provider's search, pricing, booking and failure-handling adapter has passed integration tests. Saving credentials does not activate the supplier or affect existing managed inventory.</div>
    <div class="row g-4">
        @foreach ($integrations as $key => $integration)
            @php($definition = $integration['definition'])
            <div class="col-lg-6">
                <section class="card-panel p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div><div class="eyebrow">{{ $definition['module'] }} supplier</div><h2 class="h4 fw-bold mb-1">{{ $definition['name'] }}</h2></div>
                        <span class="pill {{ $integration['enabled'] ? 'pill-success' : 'pill-warning' }}">{{ $integration['enabled'] ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                    <p class="muted small">{{ $definition['description'] }}</p>
                    @if ($key === 'travel_terminus')
                        <p class="small muted">Configure the exact provider-issued Stage and Production base URLs in Laravel Cloud as <code>TRAVEL_TERMINUS_STAGE_URL</code> and <code>TRAVEL_TERMINUS_PRODUCTION_URL</code>. Credentials are stored separately for each environment.</p>
                    @endif
                    <div class="small mb-3">Status: <strong>{{ str_replace('_', ' ', ucfirst($integration['connection_status'])) }}</strong>
                        @if ($integration['last_tested_at']) <span class="muted">· Tested {{ $integration['last_tested_at'] }}</span> @endif
                    </div>
                    <form method="POST" action="{{ route('admin.suppliers.update', $key) }}">
                        @csrf @method('PUT')
                        <label class="form-label" for="{{ $key }}-environment">Environment</label>
                        <select class="form-select mb-3" id="{{ $key }}-environment" name="environment">
                            @foreach ($definition['environment'] as $environment)
                                <option value="{{ $environment }}" @selected($integration['environment'] === $environment)>{{ ucfirst($environment) }}</option>
                            @endforeach
                        </select>
                        @foreach ($definition['fields'] as $field => $label)
                            <label class="form-label" for="{{ $key }}-{{ $field }}">{{ $label }}</label>
                            <input class="form-control mb-3" id="{{ $key }}-{{ $field }}" name="{{ in_array($key, ['travel_terminus', 'duffel'], true) ? 'credentials['.$integration['environment'].']['.$field.']' : 'credentials['.$field.']' }}" type="password" autocomplete="new-password" placeholder="{{ $integration['has_credentials'] ? 'Saved securely — leave blank to keep current value' : 'Enter '.$label }}">
                        @endforeach
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="small muted">{{ $integration['has_credentials'] ? 'Credentials saved' : 'Credentials not yet complete' }}</span>
                            <button class="btn btn-primary px-4" type="submit">Save credentials</button>
                        </div>
                    </form>
                    @if ($key === 'duffel' && $integration['has_credentials'] && $integration['environment'] === 'test')
                        <form method="POST" action="{{ route('admin.suppliers.test-connection', $key) }}" class="mt-3">
                            @csrf
                            <button class="btn btn-outline-primary px-4" type="submit">Test Duffel connection</button>
                            <span class="small muted ms-2">Read-only test; does not enable bookings.</span>
                        </form>
                    @endif
                </section>
            </div>
        @endforeach
    </div>
</div>
@endsection
