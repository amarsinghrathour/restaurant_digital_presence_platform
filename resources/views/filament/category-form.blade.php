<form method="post" action="{{ route('workspace.category', [$restaurant->slug, $category?->id]) }}" class="editor-actions category-form">
    @csrf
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
    <x-filament::button type="submit" :color="$category ? 'gray' : 'primary'">{{ $category ? 'Save category' : 'Add category' }}</x-filament::button>
</form>
