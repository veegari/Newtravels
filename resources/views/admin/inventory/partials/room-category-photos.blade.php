{{-- Photos of each room category of a hotel that has a rate sheet. Needs $item and $roomCategories. --}}
<section class="card-panel p-3 p-lg-4 mt-4" id="room-categories">
    <h2 class="h5 fw-bold">Room categories and photos</h2>
    <p class="small muted">Add the photos of each room here; they show on the room's card on the hotel page. The rooms, categories and prices are set under "Managed room inventory". Upload up to 12 per submission (JPG, PNG or WebP, 5 MB each).</p>
    @foreach($roomCategories as $category)
        <div class="border-top pt-3 mt-3">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <h3 class="h6 fw-semibold mb-0">{{ $category->name }}</h3>
                @if($category->units)<span class="pill">{{ $category->units }} {{ $category->units === 1 ? 'room' : 'rooms' }}</span>@endif
            </div>
            <form method="POST" enctype="multipart/form-data" action="{{ route('admin.inventory.room-categories.images.store', [$item->id, $category->id]) }}" class="row g-2 align-items-end mb-3">
                @csrf
                <div class="col-md-9"><label class="form-label">Choose photos for {{ $category->name }}</label><input class="form-control" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required></div>
                <div class="col-md-3"><button class="btn btn-primary w-100">Upload photos</button></div>
            </form>
            <div class="row g-3">
                @forelse($category->photos as $photo)
                    <div class="col-6 col-md-3">
                        <img class="img-fluid rounded border" style="width:100%;height:130px;object-fit:cover" src="{{ \App\Services\HotelRoomCategories::imageUrl($photo->img) }}" alt="{{ $category->name }} photo">
                        <form method="POST" action="{{ route('admin.inventory.room-categories.images.destroy', [$item->id, $category->id, $photo->id]) }}" class="mt-2" onsubmit="return confirm('Remove this photo?')">
                            @csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger w-100">Remove photo</button>
                        </form>
                    </div>
                @empty <p class="muted small mb-0">No photos yet.</p> @endforelse
            </div>
        </div>
    @endforeach
</section>
