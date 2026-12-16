@extends('layouts.admin')
@section('title', 'Add a house')
@section('content')
<div class="container main">
    <div class="mb-4">
        <a href="{{ route('admin.houses.index') }}" class="small fw-semibold">← Back to houses</a>
        <div class="eyebrow mt-3 mb-2">Houses</div>
        <h1 class="page-title mb-1">Add a house</h1>
        <p class="muted mb-0">Houses for rent or for sale. New houses start as a draft until you set them to Published.</p>
    </div>
    @if(! $ready)
        <div class="alert alert-warning">The houses tables have not been created in the database yet, so houses cannot be saved. Ask your developer to run the houses migration first.</div>
    @else
        <form method="POST" enctype="multipart/form-data" action="{{ route('admin.houses.store') }}" class="card-panel p-3 p-lg-4">
            @csrf
            @include('admin.houses._form')
            <div class="mt-4 d-flex gap-2"><button class="btn btn-primary" type="submit">Save house</button><a class="btn btn-outline-dark" href="{{ route('admin.houses.index') }}">Cancel</a></div>
        </form>
    @endif
</div>
@endsection
