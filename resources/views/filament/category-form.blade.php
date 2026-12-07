<form method="post" action="{{ route('workspace.category', [$restaurant->slug, $category?->id]) }}" enctype="multipart/form-data" class="category-form" data-image-preview-group>
    @csrf
    <input type="hidden" name="return_to" value="categories">
    @php($selectedMenuId = old('menu_id', $category?->menu_id ?? $restaurant->menus->firstWhere('is_default', true)?->id ?? $restaurant->menus->first()?->id))
    <div class="row g-3 align-items-end">
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="category-name-{{ $category?->id ?? 'new' }}">Category name</label>
            <input class="form-control" id="category-name-{{ $category?->id ?? 'new' }}" name="name" required maxlength="100" value="{{ old('name', $category?->name) }}">
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="category-menu-{{ $category?->id ?? 'new' }}">Menu</label>
            <select class="form-select" id="category-menu-{{ $category?->id ?? 'new' }}" name="menu_id" required>
                @foreach ($restaurant->menus as $option)
                    <option value="{{ $option->id }}" @selected($selectedMenuId == $option->id)>{{ $option->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-6 col-xl-2">
            <label class="form-label" for="category-position-{{ $category?->id ?? 'new' }}">Display order</label>
            <input class="form-control" id="category-position-{{ $category?->id ?? 'new' }}" name="position" type="number" min="0" max="100000" required value="{{ old('position', $category?->position ?? 0) }}">
        </div>
        <div class="col-12 col-md-6 col-xl-2">
            <label class="form-label" for="category-visibility-{{ $category?->id ?? 'new' }}">Visibility</label>
            <select class="form-select" id="category-visibility-{{ $category?->id ?? 'new' }}" name="enabled">
                <option value="1" @selected(old('enabled', $category?->enabled ?? true))>Visible</option>
                <option value="0" @selected(! old('enabled', $category?->enabled ?? true))>Hidden</option>
            </select>
        </div>
        <div class="col-12 col-md-6 col-xl-2">
            <label class="form-label" for="category-image-{{ $category?->id ?? 'new' }}">Category image <span class="text-body-secondary">(optional)</span></label>
            <input class="form-control" id="category-image-{{ $category?->id ?? 'new' }}" name="image" type="file" accept="image/jpeg,image/png,image/webp" data-image-preview-input>
            <div class="form-text">JPEG, PNG or WebP · 5 MB max</div>
        </div>
        <div class="col-12">
            <label class="form-label" for="category-description-{{ $category?->id ?? 'new' }}">Description <span class="text-body-secondary">(optional)</span></label>
            <textarea class="form-control" id="category-description-{{ $category?->id ?? 'new' }}" name="description" rows="2" maxlength="1000">{{ old('description', $category?->description) }}</textarea>
        </div>

        @if ($category && isset($categoryImages) && $categoryImages->has($category->id))
            @php($categoryImage = $categoryImages->get($category->id))
            <div class="col-12 col-md-6">
                <figure class="image-preview mb-0">
                    <img class="image-preview-image" src="{{ route('site.media.preview', [$restaurant->slug, $categoryImage->key]) }}" alt="{{ $categoryImage->alt ?: $category->name }}" loading="lazy">
                    <figcaption class="mt-2">Current category image</figcaption>
                </figure>
                <div class="form-check mt-2"><input class="form-check-input" id="category-remove-image-{{ $category->id }}" type="checkbox" name="remove_image" value="1">
                    <label class="form-check-label" for="category-remove-image-{{ $category->id }}">Remove current category image</label></div>
            </div>
        @else
            <p class="col-12 text-body-secondary mb-0">No category image yet. Choose a file to preview it before saving.</p>
        @endif
        <figure class="col-12 col-md-6 image-preview mb-0" data-image-preview-selected hidden>
            <img class="image-preview-image" data-image-preview alt="Selected category image preview" hidden>
            <figcaption class="mt-2" data-image-preview-caption aria-live="polite">Selected image preview</figcaption>
        </figure>
        <div class="col-12">
            <button class="btn btn-primary" type="submit">{{ $category ? 'Save category' : 'Add category' }}</button>
        </div>
    </div>
    @once
        <script src="{{ asset('js/image-preview.js') }}?v={{ filemtime(public_path('js/image-preview.js')) }}" defer></script>
    @endonce
</form>
