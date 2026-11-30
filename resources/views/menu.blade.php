<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $restaurant->description ?: 'Explore the menu at '.$restaurant->name.'.' }}">
    <meta property="og:title" content="{{ $restaurant->name }} · Menu">
    <meta property="og:description" content="{{ $restaurant->description ?: 'Explore the menu at '.$restaurant->name.'.' }}">
    <link rel="canonical" href="{{ $menu && ! $menu->is_default ? route('menu.alternate', [$restaurant->slug, $menu->slug]) : route('menu.show', ['slug' => $restaurant->slug, 'page' => 'menu']) }}">
    <title>{{ $restaurant->name }} · Menu</title>
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
    <script src="{{ asset('js/menu.js') }}" defer></script>
</head>
<body class="public-menu" style="--canvas: {{ $theme['background'] }}; --ink: {{ $theme['text'] }}; --accent: {{ $theme['accent'] }}">
<header class="menu-header">
    <p>{{ $menu?->name ?? 'Menu' }}</p>
    <h1>{{ $restaurant->name }}</h1>
    @if ($restaurant->description)<p class="intro">{{ $restaurant->description }}</p>@endif
</header>
@if ($menus->count() > 1 || (! $menuAvailable && $menus->isNotEmpty()))
    <nav class="menu-options" aria-label="Available menus">
        @foreach ($menus as $option)
            <a href="{{ $option->is_default ? route('menu.show', [$restaurant->slug, 'menu']) : route('menu.alternate', [$restaurant->slug, $option->slug]) }}"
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
    @if ($categories->isNotEmpty())
        <label class="menu-search" hidden data-search-label>Search dishes <input type="search" data-search placeholder="Dish name or ingredient"></label>
        <p hidden data-empty role="status">No dishes match your search.</p>
    @endif
    @forelse ($categories as $category)
        <section id="category-{{ $category->id }}" data-category>
            <h2>{{ $category->name }}</h2>
            @if ($category->description)<p class="category-intro">{{ $category->description }}</p>@endif
            <div class="dish-grid {{ $theme['layout'] === 'list' ? 'dish-list' : '' }}">
                @foreach ($category->placedItems as $item)
                    <article class="dish" data-dish>
                        @if ($item->image)
                            <img src="{{ route('menu.media', [$restaurant->slug, basename($item->image)]) }}" alt="" loading="lazy" width="640" height="400">
                        @endif
                        <div class="dish-copy">
                            <div class="dish-head">
                                <h3>{{ $item->name }}</h3>
                                <div class="dish-price">@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $item->price_minor, 'discountMinor' => $item->discount_price_minor])</div>
                            </div>
                            @if ($item->food_type || $item->bestseller || $item->dietary_labels)
                                <ul class="dish-labels">
                                    @if ($item->food_type)<li>{{ ucfirst(str_replace('_', '-', $item->food_type)) }}</li>@endif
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
        <p>{{ $menuAvailable ? 'The menu is being updated. Please check back soon.' : 'This menu is currently unavailable.' }}</p>
    @endforelse
</main>
<footer class="menu-footer">{{ $restaurant->name }}</footer>
</body>
</html>
