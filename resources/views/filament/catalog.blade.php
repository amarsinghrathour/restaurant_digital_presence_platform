@extends('layouts.admin')

@section('page_title', 'Menus')
@section('page_eyebrow', 'Menu operations')
@section('page_description', 'Organize multiple menus, arrange categories, and reuse dishes across services.')

@section('content_body')
    @push('admin_js')
        <script src="{{ asset('js/image-preview.js') }}?v={{ filemtime(public_path('js/image-preview.js')) }}" defer></script>
    @endpush

    <x-admin.card title="Add a menu">
        @include('filament.menu-form', ['menu' => null])
    </x-admin.card>

    @foreach ($menus as $menu)
        <x-admin.card :title="$menu->name.($menu->is_default ? ' · Default' : '')" :id="'menu-'.$menu->id">
            <div class="d-grid gap-4">
                <div>
                    @include('filament.menu-form', ['menu' => $menu])
                    @unless ($menu->is_default)
                        <form class="mt-3" method="post" action="{{ route('workspace.catalog.default', [$restaurant->slug, $menu->id]) }}">
                            @csrf
                            <button class="btn btn-outline-primary" type="submit">Set as default</button>
                        </form>
                    @endunless
                </div>

                <section aria-labelledby="categories-{{ $menu->id }}">
                    <h3 id="categories-{{ $menu->id }}" class="h5 mb-3">Categories</h3>
                    <form method="post" action="{{ route('workspace.category', $restaurant->slug) }}" enctype="multipart/form-data" data-image-preview-group>
                        @csrf
                        <input type="hidden" name="return_to" value="catalog">
                        <input type="hidden" name="menu_id" value="{{ $menu->id }}">
                        <input type="hidden" name="enabled" value="1">
                        <input type="hidden" name="position" value="0">
                        <div class="row g-3 align-items-end">
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label" for="category-name-{{ $menu->id }}">Category name</label>
                                <input class="form-control" id="category-name-{{ $menu->id }}" name="name" required maxlength="100">
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label" for="category-image-{{ $menu->id }}">Category image <small>(optional)</small></label>
                                <input class="form-control" id="category-image-{{ $menu->id }}" name="image" type="file" accept="image/jpeg,image/png,image/webp" data-image-preview-input>
                            </div>
                            <div class="col-12 col-md-auto">
                                <button class="btn btn-primary" type="submit">Add category</button>
                            </div>
                            <figure class="col-12 image-preview mb-0" data-image-preview-selected hidden>
                                <img class="image-preview-image" data-image-preview alt="Selected category image preview" hidden>
                                <figcaption data-image-preview-caption aria-live="polite">Selected image preview</figcaption>
                            </figure>
                        </div>
                    </form>
                </section>

                @forelse ($menu->categories as $category)
                    <details class="border rounded-3 p-3">
                        <summary class="fw-semibold">{{ $category->name }} <span class="text-body-secondary">· {{ $category->placedItems->count() }} dishes</span></summary>
                        <div class="mt-3">
                            @include('filament.category-form', ['category' => $category])
                            <form class="mt-2" method="post" action="{{ route('workspace.archive-category', [$restaurant->slug, $category->id]) }}">
                                @csrf @method('DELETE')
                                <button class="btn btn-outline-danger btn-sm" type="submit">Archive category</button>
                            </form>
                            @if ($category->placedItems->isNotEmpty())
                                <ul class="list-group list-group-flush mb-3">
                                    @foreach ($category->placedItems as $dish)
                                        <li class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 px-0">
                                            <span>{{ $dish->name }}</span>
                                            @if ($dish->menu_category_id !== $category->id)
                                                <form method="post" action="{{ route('workspace.catalog.remove', [$restaurant->slug, $category->id, $dish->id]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-outline-danger btn-sm" type="submit">Remove from category</button>
                                                </form>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="text-body-secondary">No dishes are placed in this category yet.</p>
                            @endif

                            @if ($dishes->isNotEmpty())
                                <form method="post" action="{{ route('workspace.catalog.place', [$restaurant->slug, $category->id]) }}">
                                    @csrf
                                    <div class="row g-3 align-items-end">
                                        <div class="col-12 col-md-6 col-xl-4">
                                            <label class="form-label" for="dish-{{ $category->id }}">Dish</label>
                                            <select class="form-select" id="dish-{{ $category->id }}" name="dish" required>
                                                @foreach ($dishes as $dish)
                                                    <option value="{{ $dish->id }}">{{ $dish->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-12 col-md-3 col-xl-2">
                                            <label class="form-label" for="position-{{ $category->id }}">Position</label>
                                            <input class="form-control" id="position-{{ $category->id }}" name="position" type="number" value="0" min="0" max="100000" required>
                                        </div>
                                        <div class="col-12 col-md-auto">
                                            <button class="btn btn-primary" type="submit">Save placement</button>
                                        </div>
                                    </div>
                                </form>
                            @endif
                        </div>
                    </details>
                @empty
                    <div class="tableleaf-empty-state"><p>This menu has no categories yet. Add a category to start arranging dishes.</p></div>
                @endforelse
            </div>
        </x-admin.card>
    @endforeach

    <x-admin.card title="Dishes" description="Add dishes and manage their photos alongside the dish details.">
        <details class="border rounded-3 p-3 mb-3">
            <summary class="fw-semibold">Add a dish</summary>
            <div class="mt-3">@include('filament.item-form', ['item' => null])</div>
        </details>
        @forelse ($dishes as $dish)
            <details class="border rounded-3 p-3 mb-2">
                <summary class="fw-semibold">{{ $dish->name }} <span class="text-body-secondary">· {{ $dish->placedCategories->firstWhere('id', $dish->menu_category_id)?->name }}</span></summary>
                <div class="mt-3">
                    @include('filament.item-form', ['item' => $dish])
                    <form class="mt-3" method="post" action="{{ route('workspace.archive', [$restaurant->slug, $dish->id]) }}">
                        @csrf @method('DELETE')
                        <button class="btn btn-outline-danger btn-sm" type="submit">Archive dish</button>
                    </form>
                </div>
            </details>
        @empty
            <div class="tableleaf-empty-state"><p>No dishes have been added yet.</p></div>
        @endforelse
    </x-admin.card>
@endsection
