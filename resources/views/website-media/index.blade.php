@extends('layouts.admin')

@section('page_title', 'Website images')
@section('page_eyebrow', 'Restaurant website')
@section('page_description', 'Upload and organize images for '.$restaurant->name.'.')

@push('admin_js')
    <script src="{{ asset('js/image-preview.js') }}?v={{ filemtime(public_path('js/image-preview.js')) }}" defer></script>
@endpush

@section('content_body')
<x-admin.card title="Upload an image">
    <form method="post" action="{{ route('site.media.store', $restaurant->slug) }}" enctype="multipart/form-data" class="tableleaf-form-grid">
        @csrf
        <label class="form-label">Placement
            <select class="form-select" name="kind" required>
                @foreach (App\Models\RestaurantSiteImage::KINDS as $kind => $label)
                    <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="form-label">Image
            <input class="form-control" name="image" type="file" accept="image/jpeg,image/png,image/webp" required data-image-preview-input aria-describedby="image-guidance">
        </label>
        <span id="image-guidance" class="tableleaf-form-wide form-text">JPEG, PNG or WebP. Maximum 5 MB and 12 megapixels.</span>
        <figure class="image-preview tableleaf-form-wide border rounded-3 p-3 text-center" data-image-preview-group>
            <img class="img-fluid rounded" data-image-preview alt="Selected image preview" hidden>
            <figcaption class="form-text" data-image-preview-caption aria-live="polite">Choose an image to preview it before uploading.</figcaption>
        </figure>
        <label class="form-label">Image description <small>(optional)</small>
            <input class="form-control" name="alt" maxlength="180" value="{{ old('alt') }}">
        </label>
        <label class="form-label">Position <small>(lower appears first)</small>
            <input class="form-control" name="position" type="number" min="0" max="9999" value="{{ old('position', '0') }}" required>
        </label>
        <label class="form-label">Category <small>(for category photos)</small>
            <select class="form-select" name="menu_category_id">
                <option value="">Select a category</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('menu_category_id') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="form-label">Dish <small>(for dish photos)</small>
            <select class="form-select" name="menu_item_id">
                <option value="">Select a dish</option>
                @foreach ($items as $item)
                    <option value="{{ $item->id }}" @selected((string) old('menu_item_id') === (string) $item->id)>{{ $item->name }}</option>
                @endforeach
            </select>
        </label>
        <div class="tableleaf-form-wide"><button class="btn btn-primary" type="submit">Upload image</button></div>
    </form>
</x-admin.card>

<x-admin.card title="Saved images">
    <div class="row g-3">
        @forelse ($images as $image)
            <div class="col-12 col-md-6 col-xl-4">
                <article class="card h-100 border">
                    <div class="card-body">
                        <h3 class="h6">{{ App\Models\RestaurantSiteImage::KINDS[$image->kind] }}</h3>
                        <img class="img-fluid rounded mb-3" src="{{ route('site.media.preview', [$restaurant->slug, $image->key]) }}" alt="{{ $image->alt ?? '' }}"
                            width="{{ $image->width }}" height="{{ $image->height }}" loading="lazy">
                        @if ($image->menu_category_id)<p class="small text-body-secondary">{{ $categories->firstWhere('id', $image->menu_category_id)?->name ?? 'Archived category' }}</p>@endif
                        @if ($image->menu_item_id)<p class="small text-body-secondary">{{ $items->firstWhere('id', $image->menu_item_id)?->name ?? 'Archived dish' }}</p>@endif
                        <form method="post" action="{{ route('site.media.update', [$restaurant->slug, $image->key]) }}" class="d-grid gap-2">
                            @csrf @method('PATCH')
                            <label class="form-label">Image description
                                <input class="form-control" name="alt" maxlength="180" value="{{ $image->alt }}">
                            </label>
                            <label class="form-label">Position
                                <input class="form-control" name="position" type="number" min="0" max="9999" value="{{ $image->position }}" required>
                            </label>
                            <button class="btn btn-outline-primary" type="submit">Save image details</button>
                        </form>
                        <form class="mt-2" method="post" action="{{ route('site.media.destroy', [$restaurant->slug, $image->key]) }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-outline-danger" type="submit">Remove image</button>
                        </form>
                    </div>
                </article>
            </div>
        @empty
            <div class="col-12"><div class="tableleaf-empty-state"><p>No images uploaded yet.</p></div></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $images->links() }}</div>
</x-admin.card>
@endsection
