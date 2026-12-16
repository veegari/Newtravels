@extends('layouts.admin')
@section('title', 'House #'.$house->id)
@section('content')
<div class="container main">
    <div class="mb-4">
        <a href="{{ route('admin.houses.index') }}" class="small fw-semibold">← Back to houses</a>
        <div class="eyebrow mt-3 mb-2">Houses</div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h1 class="page-title mb-0">{{ $house->title }}</h1>
            <span class="pill">#{{ $house->id }}</span>
            <span class="pill {{ $house->status === 'published' ? 'pill-success' : 'pill-warning' }}">{{ \App\Services\HouseCatalogue::STATUSES[$house->status] ?? $house->status }}</span>
        </div>
        @if($house->status === 'published')
            <p class="mt-2 mb-0"><a class="small fw-semibold" href="{{ route('travel.detail', ['houses', $house->id]) }}" target="_blank" rel="noopener">View on the website</a></p>
        @endif
    </div>

    @if($canEdit)
        <form method="POST" enctype="multipart/form-data" action="{{ route('admin.houses.update', $house->id) }}" class="card-panel p-3 p-lg-4 mb-4">
            @csrf
            @method('PUT')
            @include('admin.houses._form')
            <div class="mt-4"><button class="btn btn-primary" type="submit">Save changes</button></div>
        </form>
    @else
        <div class="alert alert-info">Your role can view houses but not change them.</div>
    @endif

    <section class="card-panel p-3 p-lg-4">
        <h2 class="h5 fw-bold mb-3">Photos ({{ $images->count() }})</h2>
        @if($images->isEmpty())
            <p class="muted mb-0">No photos yet. Add some with the form above.</p>
        @else
            <div class="row g-3">
                @foreach($images as $image)
                    @php $isCover = $house->cover_image === $image->path; @endphp
                    <div class="col-6 col-md-4 col-lg-3">
                        <div class="border rounded-3 overflow-hidden h-100 d-flex flex-column">
                            <img src="{{ \App\Services\HouseCatalogue::imageUrl($image->path) }}" alt="Photo {{ $loop->iteration }} of {{ $house->title }}" class="w-100" style="aspect-ratio:4/3;object-fit:cover" loading="lazy">
                            <div class="p-2 d-flex flex-wrap gap-2 align-items-center mt-auto">
                                @if($isCover)
                                    <span class="pill pill-success">Cover</span>
                                @elseif($canEdit)
                                    <form method="POST" action="{{ route('admin.houses.images.cover', [$house->id, $image->id]) }}" class="m-0">@csrf @method('PUT')<button class="btn btn-sm btn-outline-dark" type="submit">Make cover</button></form>
                                @endif
                                @if($canEdit)
                                    <form method="POST" action="{{ route('admin.houses.images.destroy', [$house->id, $image->id]) }}" class="m-0 ms-auto" onsubmit="return confirm('Remove this photo?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Remove</button></form>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection
