<form method="post" action="{{ route('workspace.item', [$restaurant->slug, $item?->id]) }}" enctype="multipart/form-data" class="editor-grid dish-form">
    @csrf
    <label>Dish name<input name="name" required maxlength="120" value="{{ $item?->name }}"></label>
    <label>Category<select name="menu_category_id" required>
        @foreach ($restaurant->categories as $option)
            <option value="{{ $option->id }}" @selected($item?->menu_category_id === $option->id)>{{ $option->name }}</option>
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
    <label>Image<input name="image" type="file" accept="image/jpeg,image/png,image/webp"></label>
    <div class="editor-wide"><x-filament::button type="submit">{{ $item ? 'Save dish' : 'Add dish' }}</x-filament::button></div>
</form>
