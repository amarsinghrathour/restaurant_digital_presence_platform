<div>
    <!-- Because you are alive, everything is possible. - Thich Nhat Hanh -->
</div>
@extends('layouts.admin')

@section('page_title', 'Dishes')
@section('page_eyebrow', 'Menu management')
@section('page_description', 'Maintain one dish library, including descriptions, availability, pricing, dietary details, and photos.')

@section('content_body')
    @push('admin_js')
        <script src="{{ asset('js/image-preview.js') }}?v={{ filemtime(public_path('js/image-preview.js')) }}" defer></script>
    @endpush

    @if ($restaurant->categories->isEmpty())
        <x-admin.card title="Add a category before creating dishes" description="Every dish needs a primary category. Create one now, then return here to add dishes.">
            <a class="btn btn-primary" href="{{ route('workspace.catalog.categories', $restaurant->slug) }}">Go to categories</a>
        </x-admin.card>
    @else
        <x-admin.card title="Add a dish" description="Dish details and photos stay together here. You can also place a dish in more than one category.">
            @include('filament.item-form', ['item' => null])
        </x-admin.card>
    @endif

    <x-admin.card title="Dish library" :description="$dishes->count().' '.\Illuminate\Support\Str::plural('dish', $dishes->count())">
        @forelse ($dishes as $dish)
            <article class="border rounded-3 p-3 p-lg-4 mb-3" aria-labelledby="dish-title-{{ $dish->id }}">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <h2 class="h5 mb-1" id="dish-title-{{ $dish->id }}">{{ $dish->name }}</h2>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            @foreach ($dish->placedCategories as $category)
                                <span class="badge text-bg-light">{{ $category->name }}</span>
                            @endforeach
                            <span class="badge {{ $dish->available ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $dish->available ? 'Available' : 'Unavailable' }}</span>
                            @if ($dish->featured)
                                <span class="badge text-bg-primary">Featured</span>
                            @endif
                        </div>
                    </div>
                    <form method="post" action="{{ route('workspace.archive', [$restaurant->slug, $dish->id]) }}" onsubmit="return confirm('Archive this dish?');">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="return_to" value="dishes">
                        <button class="btn btn-outline-danger btn-sm" type="submit"><i class="bi bi-archive me-1" aria-hidden="true"></i>Archive dish</button>
                    </form>
                </div>

                <details>
                    <summary class="text-primary fw-semibold">Edit dish details</summary>
                    <div class="mt-3">@include('filament.item-form', ['item' => $dish])</div>
                </details>
            </article>
        @empty
            <div class="tableleaf-empty-state">
                <p>No dishes in your library yet. Add your first dish with a name, category, and price.</p>
            </div>
        @endforelse
    </x-admin.card>
@endsection
