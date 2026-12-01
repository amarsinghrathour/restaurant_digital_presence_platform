@extends('restaurant-site.layout')

@section('body-class', 'public-menu')

@section('content')
<header class="menu-header">
    <p>{{ $menu?->name ?? 'Menu' }}</p>
    <h1>{{ $restaurant->name }}</h1>
    @if ($restaurant->description)<p class="intro">{{ $restaurant->description }}</p>@endif
</header>
@if ($menus->count() > 1 || (! $menuAvailable && $menus->isNotEmpty()))
    <nav class="menu-options" aria-label="Available menus">
        @foreach ($menus as $option)
            <a href="{{ $option->is_default ? route('menu.show', $restaurant->slug) : route('menu.alternate', [$restaurant->slug, $option->slug]) }}"
                @if ($option->is($menu)) aria-current="page" @endif>{{ $option->name }}</a>
        @endforeach
    </nav>
@endif
@if ($categories->isNotEmpty())
    <nav class="category-nav" aria-label="Menu categories">
        @foreach ($categories as $category)
            <a href="#category-{{ $category->id }}">{{ $category->name }}</a>
        @endforeach
    </nav>
@endif
<main class="menu-body">
    @if ($menuAvailable)
        <form class="menu-filters" method="get" action="{{ $menuUrl }}">
            <label>Search dishes<input type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="Dish name or ingredient"></label>
            <label>Food type<select name="food">
                <option value="">All dishes</option>
                @foreach ($foodTypes as $value => $label)<option value="{{ $value }}" @selected($food === $value)>{{ $label }}</option>@endforeach
            </select></label>
            <button type="submit">Apply filters</button>
            @if ($query !== '' || $food !== '')<a href="{{ $menuUrl }}">Clear filters</a>@endif
        </form>
    @endif
    @forelse ($categories as $category)
        <section id="category-{{ $category->id }}" data-category>
            <h2>{{ $category->name }}</h2>
            @if ($categoryImage = $categoryImages->get($category->id)?->first())
                <img class="menu-category-photo" src="{{ $categoryImage->publicUrl($restaurant) }}" alt="{{ $categoryImage->alt ?? '' }}" loading="lazy" width="{{ $categoryImage->width }}" height="{{ $categoryImage->height }}">
            @endif
            @if ($category->description)<p class="category-intro">{{ $category->description }}</p>@endif
            <div class="dish-grid {{ $theme['layout'] === 'list' ? 'dish-list' : '' }}">
                @foreach ($category->placedItems as $item)
                    <article class="dish" data-dish>
                        @if ($dishImage = $dishImages->get($item->id)?->first())
                            <img src="{{ $dishImage->publicUrl($restaurant) }}" alt="{{ $dishImage->alt ?? '' }}" loading="lazy" width="{{ $dishImage->width }}" height="{{ $dishImage->height }}">
                        @elseif ($item->image)
                            <img src="{{ route('menu.media', [$restaurant->slug, basename($item->image)]) }}" alt="" loading="lazy" width="640" height="400">
                        @endif
                        <div class="dish-copy">
                            <div class="dish-head">
                                <h3>@if ($item->public_id)<a href="{{ route('menu.dish', [$restaurant->slug, $item->public_id]) }}">{{ $item->name }}</a>@else{{ $item->name }}@endif</h3>
                                <div class="dish-price">@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $item->price_minor, 'discountMinor' => $item->discount_price_minor])</div>
                            </div>
                            @if ($item->food_type || $item->bestseller || $item->dietary_labels)
                                <ul class="dish-labels">
                                    @if ($item->food_type)<li>{{ $foodTypes[$item->food_type] ?? $item->food_type }}</li>@endif
                                    @if ($item->bestseller)<li>Bestseller</li>@endif
                                    @foreach ($item->dietary_labels ?? [] as $label)<li>{{ $label }}</li>@endforeach
                                </ul>
                            @endif
                            @if ($item->variants->isNotEmpty())
                                <dl class="dish-variants">
                                    @foreach ($item->variants as $variant)
                                        <div><dt>{{ $variant->name }}</dt><dd>@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $variant->price_minor, 'discountMinor' => $variant->discount_price_minor])</dd></div>
                                    @endforeach
                                </dl>
                            @endif
                            @if ($item->description)<p>{{ $item->description }}</p>@endif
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
