<form method="post" action="{{ route('workspace.catalog.save', [$restaurant->slug, $menu?->id]) }}" class="editor-actions">
    @csrf
    <label>Name<input name="name" value="{{ $menu?->name }}" maxlength="100" required></label>
    <label>URL slug<input name="slug" value="{{ $menu?->slug }}" pattern="[a-z0-9_-]+" maxlength="100" required></label>
    <label>Position<input name="position" type="number" value="{{ $menu?->position ?? 0 }}" min="0" max="100000" required></label>
    <label>Visibility<select name="enabled">
        <option value="1" @selected($menu?->enabled ?? true)>Enabled</option>
        <option value="0" @selected($menu !== null && ! $menu->enabled)>Disabled</option>
    </select></label>
    <button type="submit">{{ $menu ? 'Save menu' : 'Add menu' }}</button>
</form>
