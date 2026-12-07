<form method="post" action="{{ route('workspace.category', [$restaurant->slug, $category?->id]) }}" enctype="multipart/form-data" class="editor-actions category-form" data-image-preview-group>
    @csrf
    <input type="hidden" name="return_to" value="catalog">
    <label>Category name<input name="name" required maxlength="100" value="{{ $category?->name }}"></label>
    <label>Menu<select name="menu_id" required>
        @foreach ($restaurant->menus as $option)
            <option value="{{ $option->id }}" @selected($category ? $category->menu_id === $option->id : $option->is_default)>{{ $option->name }}</option>
        @endforeach
    </select></label>
    <label>Description<textarea name="description" maxlength="1000">{{ $category?->description }}</textarea></label>
    <label>Display order<input name="position" type="number" min="0" max="100000" required value="{{ $category?->position ?? 0 }}"></label>
    <label>Visibility<select name="enabled">
        <option value="1" @selected($category?->enabled ?? true)>Visible</option>
        <option value="0" @selected($category && ! $category->enabled)>Hidden</option>
    </select></label>
    <label>Category image <small>(JPEG, PNG or WebP; up to 5 MB)</small><input name="image" type="file"
        accept="image/jpeg,image/png,image/webp" data-image-preview-input></label>
    @if ($category && isset($categoryImages) && $categoryImages->has($category->id))
        @php($categoryImage = $categoryImages->get($category->id))
        <div class="editor-wide image-preview">
            <img class="image-preview-image" src="{{ route('site.media.preview', [$restaurant->slug, $categoryImage->key]) }}" alt="{{ $categoryImage->alt ?: $category->name }}" loading="lazy">
            <label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_image" value="1">
                <span class="form-check-label">Remove current category image</span></label>
        </div>
    @else
        <p class="editor-wide image-preview-note">No category image yet. Choose a file to preview it before saving.</p>
    @endif
    <figure class="editor-wide image-preview" data-image-preview-selected hidden>
        <img class="image-preview-image" data-image-preview alt="Selected category image preview" hidden>
        <figcaption data-image-preview-caption aria-live="polite">Selected image preview</figcaption>
    </figure>
    @once
        <script src="{{ asset('js/image-preview.js') }}" defer></script>
    @endonce
    <x-filament::button type="submit" :color="$category ? 'gray' : 'primary'">{{ $category ? 'Save category' : 'Add category' }}</x-filament::button>
</form>
