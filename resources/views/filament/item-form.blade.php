<form method="post" action="{{ route('workspace.item', [$restaurant->slug, $item?->id]) }}" enctype="multipart/form-data" class="dish-form" data-image-preview-group>
    @csrf
    <input type="hidden" name="return_to" value="dishes">
    <div class="row g-3 align-items-end">
        <div class="col-12 col-md-6 col-xl-4">
            <label class="form-label" for="dish-name-{{ $item?->id ?? 'new' }}">Dish name</label>
            <input class="form-control" id="dish-name-{{ $item?->id ?? 'new' }}" name="name" required maxlength="120" value="{{ old('name', $item?->name) }}">
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <label class="form-label" for="dish-category-{{ $item?->id ?? 'new' }}">Primary category</label>
            <select class="form-select" id="dish-category-{{ $item?->id ?? 'new' }}" name="menu_category_id" required>
                @foreach ($restaurant->categories as $option)
                    <option value="{{ $option->id }}" @selected(old('menu_category_id', $item?->menu_category_id) == $option->id)>{{ $option->name }} @if ($option->menu) · {{ $option->menu->name }} @endif</option>
                @endforeach
            </select>
        </div>
        @if (! $item || $role?->canEditPrices())
            <div class="col-12 col-md-6 col-xl-2">
                <label class="form-label" for="dish-price-{{ $item?->id ?? 'new' }}">Price ({{ $restaurant->currency }})</label>
                <input class="form-control" id="dish-price-{{ $item?->id ?? 'new' }}" name="price" inputmode="decimal" pattern="[0-9]{1,7}(\.[0-9]{1,2})?" required value="{{ old('price', $item ? number_format($item->price_minor / 100, 2, '.', '') : '') }}">
            </div>
        @endif
        <div class="col-12 col-md-6 col-xl-2">
            <label class="form-label" for="dish-availability-{{ $item?->id ?? 'new' }}">Availability</label>
            <select class="form-select" id="dish-availability-{{ $item?->id ?? 'new' }}" name="available">
                <option value="1" @selected(old('available', $item?->available ?? true))>Available</option>
                <option value="0" @selected(! old('available', $item?->available ?? true))>Unavailable</option>
            </select>
        </div>
        <div class="col-12">
            <label class="form-label" for="dish-description-{{ $item?->id ?? 'new' }}">Description <span class="text-body-secondary">(optional)</span></label>
            <textarea class="form-control" id="dish-description-{{ $item?->id ?? 'new' }}" name="description" rows="2" maxlength="1000">{{ old('description', $item?->description) }}</textarea>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="dish-food-type-{{ $item?->id ?? 'new' }}">Food type</label>
            <select class="form-select" id="dish-food-type-{{ $item?->id ?? 'new' }}" name="food_type">
                <option value="">Unspecified</option>
                <option value="vegetarian" @selected(old('food_type', $item?->food_type) === 'vegetarian')>Vegetarian</option>
                <option value="non_vegetarian" @selected(old('food_type', $item?->food_type) === 'non_vegetarian')>Non-vegetarian</option>
                <option value="vegan" @selected(old('food_type', $item?->food_type) === 'vegan')>Vegan</option>
            </select>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="dish-preparation-{{ $item?->id ?? 'new' }}">Preparation time <span class="text-body-secondary">(minutes)</span></label>
            <input class="form-control" id="dish-preparation-{{ $item?->id ?? 'new' }}" name="preparation_minutes" type="number" min="1" max="1440" value="{{ old('preparation_minutes', $item?->preparation_minutes) }}">
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="dish-allergens-{{ $item?->id ?? 'new' }}">Allergens <span class="text-body-secondary">(comma separated)</span></label>
            <input class="form-control" id="dish-allergens-{{ $item?->id ?? 'new' }}" name="allergens" maxlength="400" value="{{ old('allergens', implode(', ', $item?->allergens ?? [])) }}">
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="dish-labels-{{ $item?->id ?? 'new' }}">Dietary labels <span class="text-body-secondary">(comma separated)</span></label>
            <input class="form-control" id="dish-labels-{{ $item?->id ?? 'new' }}" name="dietary_labels" maxlength="400" value="{{ old('dietary_labels', implode(', ', $item?->dietary_labels ?? [])) }}">
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="dish-bestseller-{{ $item?->id ?? 'new' }}">Bestseller</label>
            <select class="form-select" id="dish-bestseller-{{ $item?->id ?? 'new' }}" name="bestseller">
                <option value="0" @selected(! old('bestseller', $item?->bestseller ?? false))>No</option>
                <option value="1" @selected(old('bestseller', $item?->bestseller ?? false))>Yes</option>
            </select>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="dish-featured-{{ $item?->id ?? 'new' }}">Featured on home page</label>
            <select class="form-select" id="dish-featured-{{ $item?->id ?? 'new' }}" name="featured">
                <option value="0" @selected(! old('featured', $item?->featured ?? false))>No</option>
                <option value="1" @selected(old('featured', $item?->featured ?? false))>Yes</option>
            </select>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <label class="form-label" for="dish-image-{{ $item?->id ?? 'new' }}">Dish image <span class="text-body-secondary">(optional)</span></label>
            <input class="form-control" id="dish-image-{{ $item?->id ?? 'new' }}" name="site_image" type="file" accept="image/jpeg,image/png,image/webp" data-image-preview-input>
            <div class="form-text">JPEG, PNG or WebP · 5 MB max</div>
        </div>

        @if ($item && isset($dishImages) && $dishImages->has($item->id))
            @php($normalizedDishImage = $dishImages->get($item->id))
            <div class="col-12 col-md-6">
                <figure class="tableleaf-media-preview mb-0">
                    <img class="img-fluid rounded" src="{{ route('site.media.preview', [$restaurant->slug, $normalizedDishImage->key]) }}" alt="{{ $normalizedDishImage->alt ?: 'Current image for '.$item->name }}" loading="lazy">
                    <figcaption class="mt-2">Current dish image</figcaption>
                </figure>
                <div class="form-check mt-2"><input class="form-check-input" id="dish-remove-image-{{ $item->id }}" type="checkbox" name="remove_site_image" value="1">
                    <label class="form-check-label" for="dish-remove-image-{{ $item->id }}">Remove current dish image</label></div>
            </div>
        @elseif ($item?->image)
            @php
                $dishImagePreview = $role?->canEditAppearance()
                    ? route('theme-studio.legacy-media', [$restaurant->slug, basename($item->image)])
                    : ($restaurant->published_at ? route('menu.media', [$restaurant->slug, basename($item->image)]) : null);
            @endphp
            @if ($dishImagePreview)
                <div class="col-12 col-md-6">
                    <figure class="tableleaf-media-preview mb-0">
                        <img class="img-fluid rounded" src="{{ $dishImagePreview }}" alt="Current image for {{ $item->name }}" loading="lazy">
                        <figcaption class="mt-2">Current dish image</figcaption>
                    </figure>
                    <div class="form-check mt-2"><input class="form-check-input" id="dish-remove-legacy-image-{{ $item->id }}" type="checkbox" name="remove_image" value="1">
                        <label class="form-check-label" for="dish-remove-legacy-image-{{ $item->id }}">Remove current dish image</label></div>
                </div>
            @else
                <p class="col-12 text-body-secondary">This image is not publicly visible yet. Choose a new image to preview it here.</p>
            @endif
        @else
            <p class="col-12 text-body-secondary mb-0">No image added yet. Choose a file to preview it before saving.</p>
        @endif
        <figure class="col-12 col-md-6 tableleaf-media-preview mb-0" data-image-preview-selected hidden>
            <img class="img-fluid rounded" data-image-preview alt="Selected replacement image preview" hidden>
            <figcaption class="mt-2" data-image-preview-caption aria-live="polite">Selected image preview</figcaption>
        </figure>
        <div class="col-12">
            <button class="btn btn-primary" type="submit">{{ $item ? 'Save dish' : 'Add dish' }}</button>
        </div>
    </div>
    @once
        <script src="{{ asset('js/image-preview.js') }}?v={{ filemtime(public_path('js/image-preview.js')) }}" defer></script>
    @endonce
</form>
