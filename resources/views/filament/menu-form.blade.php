<form method="post" action="{{ route('workspace.catalog.save', [$restaurant->slug, $menu?->id]) }}">
    @csrf
    <div class="row g-3 align-items-end">
        <div class="col-12 col-md-6 col-xl-4">
            <label class="form-label" for="menu-name-{{ $menu?->id ?? 'new' }}">Name</label>
            <input class="form-control" id="menu-name-{{ $menu?->id ?? 'new' }}" name="name" value="{{ $menu?->name }}" maxlength="100" required>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="menu-slug-{{ $menu?->id ?? 'new' }}">URL slug</label>
            <input class="form-control" id="menu-slug-{{ $menu?->id ?? 'new' }}" name="slug" value="{{ $menu?->slug }}" pattern="[a-z0-9_-]+" maxlength="100" required>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <label class="form-label" for="menu-position-{{ $menu?->id ?? 'new' }}">Position</label>
            <input class="form-control" id="menu-position-{{ $menu?->id ?? 'new' }}" name="position" type="number" value="{{ $menu?->position ?? 0 }}" min="0" max="100000" required>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <label class="form-label" for="menu-enabled-{{ $menu?->id ?? 'new' }}">Visibility</label>
            <select class="form-select" id="menu-enabled-{{ $menu?->id ?? 'new' }}" name="enabled">
                <option value="1" @selected($menu?->enabled ?? true)>Enabled</option>
                <option value="0" @selected($menu !== null && ! $menu->enabled)>Disabled</option>
            </select>
        </div>
        <div class="col-12 col-xl-auto">
            <button class="btn btn-primary" type="submit">{{ $menu ? 'Save menu' : 'Add menu' }}</button>
        </div>
    </div>
</form>
