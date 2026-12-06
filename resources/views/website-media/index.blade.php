<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Website images · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    <script src="{{ asset('js/image-preview.js') }}" defer></script>
</head>
<body class="standalone-editor workspace-page">
@include('filament.workspace-navigation')
<main class="editor-container">
    @include('filament.workspace-back-link')
    <h1>Website images for {{ $restaurant->name }}</h1>
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    @if ($errors->any())
        <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <section class="editor-card">
        <h2>Upload an image</h2>
        <form method="post" action="{{ route('site.media.store', $restaurant->slug) }}" enctype="multipart/form-data" class="editor-grid">
            @csrf
            <label>Placement<select name="kind" required>
                @foreach (App\Models\RestaurantSiteImage::KINDS as $kind => $label)
                    <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Image<input name="image" type="file" accept="image/jpeg,image/png,image/webp" required
                data-image-preview-input
                aria-describedby="image-guidance"></label>
            <span id="image-guidance" class="editor-wide">JPEG, PNG or WebP. Maximum 5 MB and 12 megapixels.</span>
            <figure class="image-preview editor-wide" data-image-preview-group>
                <img data-image-preview alt="Selected image preview" hidden>
                <figcaption data-image-preview-caption aria-live="polite">Choose an image to preview it before uploading.</figcaption>
            </figure>
            <label>Image description <small>(optional)</small><input name="alt" maxlength="180" value="{{ old('alt') }}"></label>
            <label>Position <small>(lower appears first)</small><input name="position" type="number" min="0" max="9999" value="{{ old('position', '0') }}" required></label>
            <label>Category <small>(for category photos)</small><select name="menu_category_id">
                <option value="">Select a category</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('menu_category_id') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select></label>
            <label>Dish <small>(for dish photos)</small><select name="menu_item_id">
                <option value="">Select a dish</option>
                @foreach ($items as $item)
                    <option value="{{ $item->id }}" @selected((string) old('menu_item_id') === (string) $item->id)>{{ $item->name }}</option>
                @endforeach
            </select></label>
            <div class="editor-wide"><button type="submit">Upload image</button></div>
        </form>
    </section>
    <section class="editor-card">
        <h2>Saved images</h2>
        <div class="editor-grid">
            @forelse ($images as $image)
                <article class="editor-card">
                    <h3>{{ App\Models\RestaurantSiteImage::KINDS[$image->kind] }}</h3>
                    <img src="{{ route('site.media.preview', [$restaurant->slug, $image->key]) }}" alt="{{ $image->alt ?? '' }}"
                        width="{{ $image->width }}" height="{{ $image->height }}" loading="lazy" style="display:block;max-width:100%;height:auto">
                    @if ($image->menu_category_id)<p>{{ $categories->firstWhere('id', $image->menu_category_id)?->name ?? 'Archived category' }}</p>@endif
                    @if ($image->menu_item_id)<p>{{ $items->firstWhere('id', $image->menu_item_id)?->name ?? 'Archived dish' }}</p>@endif
                    <form method="post" action="{{ route('site.media.update', [$restaurant->slug, $image->key]) }}" class="editor-grid">
                        @csrf @method('PATCH')
                        <label>Image description<input name="alt" maxlength="180" value="{{ $image->alt }}"></label>
                        <label>Position<input name="position" type="number" min="0" max="9999" value="{{ $image->position }}" required></label>
                        <div class="editor-wide"><button type="submit">Save image details</button></div>
                    </form>
                    <form method="post" action="{{ route('site.media.destroy', [$restaurant->slug, $image->key]) }}">
                        @csrf @method('DELETE')
                        <button type="submit">Remove image</button>
                    </form>
                </article>
            @empty
                <p>No images uploaded yet.</p>
            @endforelse
        </div>
        {{ $images->links() }}
    </section>
</main>
</body>
</html>
