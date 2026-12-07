@extends('layouts.admin')

@section('page_title', 'Menus')
@section('page_eyebrow', 'Menu management')
@section('page_description', 'Create and organize the menus guests can browse at your restaurant.')

@section('content_body')
    <x-admin.card title="Add a menu" description="Use separate menus for breakfast, lunch, dinner, or special services.">
        @include('filament.menu-form', ['menu' => null])
    </x-admin.card>

    <x-admin.card title="Your menus" :description="$menus->count().' '.\Illuminate\Support\Str::plural('menu', $menus->count())">
        @forelse ($menus as $menu)
            <article class="border rounded-3 p-3 p-lg-4 mb-3" aria-labelledby="menu-title-{{ $menu->id }}">
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                    <div>
                        <h2 id="menu-title-{{ $menu->id }}" class="h5 mb-1">{{ $menu->name }}</h2>
                        <p class="text-body-secondary mb-0">{{ $menu->slug }} · {{ $menu->categories_count }} {{ \Illuminate\Support\Str::plural('category', $menu->categories_count) }}</p>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        @if ($menu->is_default)
                            <span class="badge text-bg-success">Default menu</span>
                        @else
                            <form method="post" action="{{ route('workspace.catalog.default', [$restaurant->slug, $menu->id]) }}">
                                @csrf
                                <button class="btn btn-outline-primary btn-sm" type="submit">Set as default</button>
                            </form>
                        @endif
                        <span class="badge {{ $menu->enabled ? 'text-bg-light' : 'text-bg-secondary' }}">{{ $menu->enabled ? 'Visible to guests' : 'Hidden from guests' }}</span>
                    </div>
                </div>

                @include('filament.menu-form', ['menu' => $menu])

                <div class="mt-3">
                    <a class="btn btn-link px-0" href="{{ route('workspace.catalog.categories', $restaurant->slug) }}">
                        Manage categories <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                    </a>
                </div>
            </article>
        @empty
            <div class="tableleaf-empty-state"><p>No menus yet. Create a menu to start organizing categories and dishes.</p></div>
        @endforelse
    </x-admin.card>
@endsection
