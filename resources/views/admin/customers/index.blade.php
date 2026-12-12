@extends('layouts.admin')
@section('title', 'Customer management')
@section('content')
<div class="container main">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div><div class="eyebrow mb-2">Accounts</div><h1 class="page-title mb-1">Customers</h1><p class="muted mb-0">Find customer accounts and review their booking history.</p></div>
        <span class="pill">{{ number_format($customers->total()) }} matching customers</span>
    </div>

    <section class="card-panel p-3 p-lg-4 mb-4">
        <form method="GET" action="{{ route('admin.customers.index') }}" class="row g-3 align-items-end">
            <div class="col-lg-7"><label class="form-label" for="customer-search">Search customers</label><input id="customer-search" class="form-control" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, email, phone or customer reference"></div>
            <div class="col-lg-3"><label class="form-label" for="customer-status">Account status</label><select id="customer-status" class="form-select" name="status"><option value="">All customers</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option></select></div>
            <div class="col-lg-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit">Search</button><a class="btn btn-outline-secondary" href="{{ route('admin.customers.index') }}">Reset</a></div>
        </form>
    </section>

    <section class="card-panel p-2 p-lg-3">
        <div class="d-none d-lg-block table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Customer</th><th>Contact</th><th>Reference</th><th>Joined</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($customers as $customer)
                    <tr>
                        <td><div class="fw-bold">{{ trim($customer->first_name.' '.$customer->last_name) }}</div><div class="small muted">{{ $customer->city ?: 'Location not provided' }}</div></td>
                        <td><div>{{ $customer->email }}</div><div class="small muted">{{ $customer->phone ?: 'No phone provided' }}</div></td>
                        <td class="text-nowrap">{{ $customer->user_id }}</td>
                        <td class="text-nowrap">{{ $customer->created_at ?: '—' }}</td>
                        <td><span class="pill {{ (string) $customer->status === '1' ? 'pill-success' : 'pill-warning' }}">{{ (string) $customer->status === '1' ? 'Active' : 'Inactive' }}</span></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-dark" href="{{ route('admin.customers.show', $customer->user_id) }}">View account</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-5 muted">No customer accounts match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="d-lg-none d-grid gap-3 p-2">
            @forelse ($customers as $customer)
                <article class="border rounded-3 p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div class="fw-bold">{{ trim($customer->first_name.' '.$customer->last_name) }}</div>
                        <span class="pill {{ (string) $customer->status === '1' ? 'pill-success' : 'pill-warning' }}">{{ (string) $customer->status === '1' ? 'Active' : 'Inactive' }}</span>
                    </div>
                    <div class="small">{{ $customer->email }}</div>
                    <div class="small muted">{{ $customer->phone ?: 'No phone provided' }}</div>
                    <div class="small muted mt-2">Customer reference: {{ $customer->user_id }}</div>
                    <a class="btn btn-outline-dark w-100 mt-3" href="{{ route('admin.customers.show', $customer->user_id) }}">View customer account</a>
                </article>
            @empty
                <p class="text-center py-4 muted mb-0">No customer accounts match these filters.</p>
            @endforelse
        </div>
        <div class="p-3">{{ $customers->links() }}</div>
    </section>
</div>
@endsection
