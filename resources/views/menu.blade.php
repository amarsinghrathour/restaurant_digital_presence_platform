<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $restaurant->description ?: 'Explore the menu at '.$restaurant->name.'.' }}">
    <meta property="og:title" content="{{ $restaurant->name }} · Menu">
    <meta property="og:description" content="{{ $restaurant->description ?: 'Explore the menu at '.$restaurant->name.'.' }}">
    <link rel="canonical" href="{{ route('menu.show', ['slug' => $restaurant->slug, 'page' => 'menu']) }}">
    <title>{{ $restaurant->name }} · Menu</title>
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
    <script src="{{ asset('js/menu.js') }}" defer></script>
</head>
<body class="public-menu" style="--canvas: {{ $theme['background'] }}; --ink: {{ $theme['text'] }}; --accent: {{ $theme['accent'] }}">
<header class="menu-header">
    <p>Menu</p>
    <h1>{{ $restaurant->name }}</h1>
    @if ($restaurant->description)<p class="intro">{{ $restaurant->description }}</p>@endif
</header>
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
            <div class="dish-grid {{ $theme['layout'] === 'list' ? 'dish-list' : '' }}">
                @foreach ($category->items as $item)
                    <article class="dish" data-dish>
                        @if ($item->image)
                            <img src="{{ route('menu.media', [$restaurant->slug, basename($item->image)]) }}" alt="" loading="lazy" width="640" height="400">
                        @endif
                        <div class="dish-copy">
                            <div class="dish-head"><h3>{{ $item->name }}</h3><span>{{ $restaurant->currency === 'INR' ? '₹' : $restaurant->currency.' ' }}{{ number_format($item->price_minor / 100, 2) }}</span></div>
                            @if ($item->description)<p>{{ $item->description }}</p>@endif
                            @unless ($item->available)<span class="availability">Currently unavailable</span>@endunless
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <p>The menu is being updated. Please check back soon.</p>
    @endforelse
</main>
<footer class="menu-footer">{{ $restaurant->name }}</footer>
</body>
</html>
