<form method="post" action="{{ route('workspace.item', [$restaurant->slug, $item?->id]) }}" enctype="multipart/form-data" class="editor-grid dish-form">
    @csrf
    <label>Dish name<input name="name" required maxlength="120" value="{{ $item?->name }}"></label>
    <label>Category<select name="menu_category_id" required>
        @foreach ($restaurant->categories as $option)
            <option value="{{ $option->id }}" @selected($item?->menu_category_id === $option->id)>{{ $option->name }} @if ($option->menu) · {{ $option->menu->name }} @endif</option>
        @endforeach
    </select></label>
    @if (! $item || $role?->canEditPrices())
        <label>Price ({{ $restaurant->currency }})<input name="price" inputmode="decimal" pattern="[0-9]{1,7}(\.[0-9]{1,2})?" required value="{{ $item ? number_format($item->price_minor / 100, 2, '.', '') : '' }}"></label>
    @endif
    <label>Availability<select name="available">
        <option value="1" @selected($item?->available ?? true)>Available</option>
        <option value="0" @selected($item && ! $item->available)>Unavailable</option>
    </select></label>
    <label>Description<textarea name="description" maxlength="1000">{{ $item?->description }}</textarea></label>
    <label>Food type<select name="food_type">
        <option value="">Unspecified</option>
        <option value="vegetarian" @selected($item?->food_type === 'vegetarian')>Vegetarian</option>
        <option value="non_vegetarian" @selected($item?->food_type === 'non_vegetarian')>Non-vegetarian</option>
        <option value="vegan" @selected($item?->food_type === 'vegan')>Vegan</option>
    </select></label>
    <label>Preparation time (minutes)<input name="preparation_minutes" type="number" min="1" max="1440" value="{{ $item?->preparation_minutes }}"></label>
    <label>Allergens <small>(separate with commas)</small><input name="allergens" maxlength="400" value="{{ implode(', ', $item?->allergens ?? []) }}"></label>
    <label>Dietary labels <small>(separate with commas)</small><input name="dietary_labels" maxlength="400" value="{{ implode(', ', $item?->dietary_labels ?? []) }}"></label>
    <label>Bestseller<select name="bestseller">
        <option value="0">No</option><option value="1" @selected($item?->bestseller)>Yes</option>
    </select></label>
    <label>Featured<select name="featured">
        <option value="0">No</option><option value="1" @selected($item?->featured)>Yes</option>
    </select></label>
    <label>Dish image <small>(JPEG, PNG or WebP; up to 5 MB)</small><input name="site_image" type="file"
        accept="image/jpeg,image/png,image/webp" data-image-preview-input></label>
    <div class="editor-wide" data-image-preview-group>
        <p><strong>Current dish image</strong></p>
        @if ($item && isset($dishImages) && $dishImages->has($item->id))
            @php($normalizedDishImage = $dishImages->get($item->id))
            <img class="image-preview-image" src="{{ route('site.media.preview', [$restaurant->slug, $normalizedDishImage->key]) }}" alt="{{ $normalizedDishImage->alt ?: 'Current image for '.$item->name }}" loading="lazy">
            <label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_site_image" value="1">
                <span class="form-check-label">Remove current dish image</span></label>
        @elseif ($item?->image)
            @php
                $dishImagePreview = $role?->canEditAppearance()
                    ? route('theme-studio.legacy-media', [$restaurant->slug, basename($item->image)])
                    : ($restaurant->published_at ? route('menu.media', [$restaurant->slug, basename($item->image)]) : null);
            @endphp
            @if ($dishImagePreview)
                <img class="image-preview-image" src="{{ $dishImagePreview }}" alt="Current image for {{ $item->name }}" loading="lazy">
                <label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_image" value="1">
                    <span class="form-check-label">Remove current dish image</span></label>
            @else
                <p class="image-preview-note">This image is not publicly visible yet. Choose a new image to preview it here.</p>
            @endif
        @else
            <p class="image-preview-note">No image added yet. Choose a file to preview it before saving.</p>
        @endif
        <figure class="image-preview" data-image-preview-selected hidden>
            <img class="image-preview-image" data-image-preview alt="Selected replacement image preview" hidden>
            <figcaption data-image-preview-caption aria-live="polite">Selected replacement preview</figcaption>
        </figure>
    </div>
    @once
        <script src="{{ asset('js/image-preview.js') }}" defer></script>
    @endonce
    <div class="editor-wide"><x-filament::button type="submit">{{ $item ? 'Save dish' : 'Add dish' }}</x-filament::button></div>
</form>
