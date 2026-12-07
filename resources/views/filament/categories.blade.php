<div>
    <!-- Knowing is not enough; we must apply. Being willing is not enough; we must do. - Leonardo da Vinci -->
</div>
@extends('layouts.admin')

@section('page_title', 'Categories')
@section('page_eyebrow', 'Menu management')
@section('page_description', 'Group dishes into clear sections and control the order guests see them.')

@section('content_body')
    @push('admin_js')
        <script src="{{ asset('js/image-preview.js') }}?v={{ filemtime(public_path('js/image-preview.js')) }}" defer></script>
    @endpush

    @if ($menus->isNotEmpty())
        <x-admin.card title="Add a category" description="Choose which menu this category belongs to. You can add its dishes below.">
            @include('filament.category-form', ['category' => null])
        </x-admin.card>
    @else
        <x-admin.card title="Create a menu first" description="Categories belong to a menu, so create one before adding its categories.">
            <a class="btn btn-primary" href="{{ route('workspace.catalog.index', $restaurant->slug) }}">Go to menus</a>
        </x-admin.card>
    @endif

    @forelse ($menus as $menu)
        <x-admin.card :title="$menu->name" :description="$menu->categories->count().' '.\Illuminate\Support\Str::plural('category', $menu->categories->count())">
            @forelse ($menu->categories as $category)
                <article class="border rounded-3 p-3 p-lg-4 mb-3" aria-labelledby="category-title-{{ $category->id }}">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <h2 class="h5 mb-1" id="category-title-{{ $category->id }}">{{ $category->name }}</h2>
                            <p class="text-body-secondary mb-0">{{ $category->placedItems->count() }} {{ \Illuminate\Support\Str::plural('dish', $category->placedItems->count()) }} · {{ $category->enabled ? 'Visible' : 'Hidden' }}</p>
                        </div>
                        <form method="post" action="{{ route('workspace.archive-category', [$restaurant->slug, $category->id]) }}" onsubmit="return confirm('Archive this category? Its dishes will remain in your dish library.');">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="return_to" value="categories">
                            <button class="btn btn-outline-danger btn-sm" type="submit"><i class="bi bi-archive me-1" aria-hidden="true"></i>Archive category</button>
                        </form>
                    </div>

                    @include('filament.category-form', ['category' => $category])

                    <section class="mt-4" aria-labelledby="category-dishes-{{ $category->id }}">
                        <h3 class="h6 mb-3" id="category-dishes-{{ $category->id }}">Dishes in {{ $category->name }}</h3>
                        @if ($category->placedItems->isNotEmpty())
                            <ul class="list-group list-group-flush mb-3">
                                @foreach ($category->placedItems as $dish)
                                    <li class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 px-0">
                                        <span>{{ $dish->name }}</span>
                                        @if ($dish->menu_category_id !== $category->id)
                                            <form method="post" action="{{ route('workspace.catalog.remove', [$restaurant->slug, $category->id, $dish->id]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-outline-secondary btn-sm" type="submit">Remove from category</button>
                                            </form>
                                        @else
                                            <span class="badge text-bg-light">Primary category</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="text-body-secondary">No dishes have been added to this category yet.</p>
                        @endif

                        @php($unassignedDishes = $dishes->whereNotIn('id', $category->placedItems->modelKeys()))
                        @if ($unassignedDishes->isNotEmpty())
                            <form method="post" action="{{ route('workspace.catalog.place', [$restaurant->slug, $category->id]) }}" class="row g-3 align-items-end">
                                @csrf
                                <div class="col-12 col-md-7 col-xl-5">
                                    <label class="form-label" for="category-dish-{{ $category->id }}">Add an existing dish</label>
                                    <select class="form-select" id="category-dish-{{ $category->id }}" name="dish" required>
                                        @foreach ($unassignedDishes as $dish)
                                            <option value="{{ $dish->id }}">{{ $dish->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6 col-md-3 col-xl-2">
                                    <label class="form-label" for="category-position-{{ $category->id }}">Display order</label>
                                    <input class="form-control" id="category-position-{{ $category->id }}" name="position" type="number" value="0" min="0" max="100000" required>
                                </div>
                                <div class="col-6 col-md-auto">
                                    <button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add dish</button>
                                </div>
                            </form>
                        @else
                            <a class="btn btn-outline-primary btn-sm" href="{{ route('workspace.catalog.dishes', $restaurant->slug) }}">Create a dish</a>
                        @endif
                    </section>
                </article>
            @empty
                <div class="tableleaf-empty-state"><p>This menu has no categories yet. Add a category to create its first section.</p></div>
            @endforelse
        </x-admin.card>
    @empty
    @endforelse
@endsection
