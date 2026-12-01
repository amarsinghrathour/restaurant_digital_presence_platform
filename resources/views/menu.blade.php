@extends('restaurant-site.layout')

@section('body-class', 'public-menu')

@section('content')
@php
    $isPreview = $isPreview ?? false;
    $cover = $theme['header_style'] === 'cover' && $theme['show_images'] ? $siteCover : null;
@endphp
<header @class(['menu-header', 'menu-header-with-cover' => $cover])>
    <div class="menu-header-copy">
        <p>{{ $menu?->name ?? 'Menu' }}</p>
        <h1>{{ $restaurant->name }}</h1>
        @if (($tableLabel ?? '') !== '')<p class="table-context">{{ $tableLabel }}</p>@endif
        @if ($restaurant->description)<p class="intro">{{ $restaurant->description }}</p>@endif
    </div>
    @if ($cover)
        @include('restaurant-site.image', ['photo' => $cover, 'photoClass' => 'menu-header-photo', 'highPriority' => true])
    @endif
</header>
@if ($menus->count() > 1 || (! $menuAvailable && $menus->isNotEmpty()))
    <nav class="menu-options" aria-label="Available menus">
        @foreach ($menus as $option)
            <a @unless ($isPreview) href="{{ ($option->is_default ? $publicUrl('menu.show', [$restaurant->slug]) : $publicUrl('menu.alternate', [$restaurant->slug, $option->slug])).(($tableLabel ?? '') !== '' ? '?table='.urlencode($tableLabel) : '') }}" @endunless
                @if ($option->is($menu)) aria-current="page" @endif>{{ $option->name }}</a>
        @endforeach
    </nav>
@endif
@if ($theme['navigation'] !== 'hidden' && $categories->isNotEmpty())
    <nav class="category-nav" aria-label="Menu categories">
        @foreach ($categories as $category)
            <a href="#category-{{ $category->id }}">{{ $category->name }}</a>
        @endforeach
    </nav>
@endif
<main class="menu-body">
    @if ($menuAvailable)
        <form class="menu-filters" method="get" @unless ($isPreview) action="{{ $menuUrl }}" @endunless>
            @if (($tableLabel ?? '') !== '')<input type="hidden" name="table" value="{{ $tableLabel }}">@endif
            <label>Search dishes<input type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="Dish name or ingredient" @disabled($isPreview)></label>
            @if ($theme['show_labels'])
                <label>Food type<select name="food" @disabled($isPreview)>
                    <option value="">All dishes</option>
                    @foreach ($foodTypes as $value => $label)<option value="{{ $value }}" @selected($food === $value)>{{ $label }}</option>@endforeach
                </select></label>
            @endif
            <button type="submit" @disabled($isPreview)>Apply filters</button>
            @if (! $isPreview && ($query !== '' || $food !== ''))<a href="{{ $menuUrl }}{{ ($tableLabel ?? '') !== '' ? '?table='.urlencode($tableLabel) : '' }}">Clear filters</a>@endif
        </form>
    @endif
    @forelse ($categories as $category)
        <section id="category-{{ $category->id }}" data-category>
            <h2>{{ $category->name }}</h2>
            @if ($theme['show_images'] && ($categoryImage = $categoryImages->get($category->id)?->first()))
                @include('restaurant-site.image', ['photo' => $categoryImage, 'photoClass' => 'menu-category-photo'])
            @endif
            @if ($theme['show_descriptions'] && $category->description)<p class="category-intro">{{ $category->description }}</p>@endif
            <div @class(['dish-grid', 'dish-list' => $theme['layout'] === 'list'])>
                @foreach ($category->placedItems as $item)
                    <article class="dish" data-dish>
                        @if ($theme['show_images'])
                            @if ($dishImage = $dishImages->get($item->id)?->first())
                                @include('restaurant-site.image', ['photo' => $dishImage])
                            @elseif ($item->image)
                                @include('restaurant-site.image', ['photo' => null, 'legacyPath' => $item->image])
                            @endif
                        @endif
                        <div class="dish-copy">
                            <div class="dish-head">
                                <h3>
                                    @if ($item->public_id && ! $isPreview)
                                        <a href="{{ $publicUrl('menu.dish', [$restaurant->slug, $item->public_id]) }}">{{ $item->name }}</a>
                                    @else
                                        {{ $item->name }}
                                    @endif
                                </h3>
                                @if ($theme['show_prices'])
                                    <div class="dish-price">@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $item->price_minor, 'discountMinor' => $item->discount_price_minor])</div>
                                @endif
                            </div>
                            @if ($theme['show_labels'] && ($item->food_type || $item->bestseller || $item->dietary_labels))
                                <ul class="dish-labels">
                                    @if ($item->food_type)<li>{{ $foodTypes[$item->food_type] ?? $item->food_type }}</li>@endif
                                    @if ($item->bestseller)<li>Bestseller</li>@endif
                                    @foreach ($item->dietary_labels ?? [] as $label)<li>{{ $label }}</li>@endforeach
                                </ul>
                            @endif
                            @include('restaurant-site.serving-sizes', ['variants' => $item->variants])
                            @if ($theme['show_descriptions'] && $item->description)<p>{{ $item->description }}</p>@endif
                            @if ($item->allergens)<p class="dish-meta">Allergens: {{ implode(', ', $item->allergens) }}</p>@endif
                            @if ($item->preparation_minutes)<p class="dish-meta">{{ $item->preparation_minutes }} min preparation</p>@endif
                            @unless ($item->available)<span class="availability">Currently unavailable</span>@endunless
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <p>{{ ! $menuAvailable ? 'This menu is currently unavailable.' : (($query !== '' || $food !== '') ? 'No dishes match your filters.' : 'The menu is being updated. Please check back soon.') }}</p>
    @endforelse
</main>
@endsection
