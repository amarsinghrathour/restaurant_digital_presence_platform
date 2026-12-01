<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $metaDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $restaurant->name }}">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    @if ($ogImage)<meta property="og:image" content="{{ $ogImage }}">@endif
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <title>{{ $metaTitle }}</title>
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
    <link rel="stylesheet" href="{{ asset('css/restaurant-site.css') }}">
    <script type="application/ld+json">@json($structuredData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
    @stack('head')
</head>
<body class="restaurant-site @yield('body-class')" style="--canvas: {{ $theme['background'] }}; --ink: {{ $theme['text'] }}; --accent: {{ $theme['accent'] }}">
<a class="site-skip" href="#restaurant-content">Skip to restaurant content</a>
<header class="site-header">
    <a class="site-brand" href="{{ route('site.home', $restaurant->slug) }}">
        @if ($siteLogo)
            <img src="{{ $siteLogo->publicUrl($restaurant) }}" alt="" width="{{ $siteLogo->width }}" height="{{ $siteLogo->height }}">
        @endif
        <span>{{ $restaurant->name }}</span>
    </a>
    <nav class="site-nav" aria-label="Restaurant">
        <a href="{{ route('site.home', $restaurant->slug) }}" @if ($activePage === 'home') aria-current="page" @endif>Home</a>
        <a href="{{ route('menu.show', $restaurant->slug) }}" @if ($activePage === 'menu') aria-current="page" @endif>Menu</a>
        @foreach ($sitePages as $navigationPage)
            @continue(in_array($navigationPage->type->value, ['privacy', 'terms'], true))
            <a href="{{ route('site.page', [$restaurant->slug, $navigationPage->type->value]) }}"
                @if ($activePage === $navigationPage->type->value) aria-current="page" @endif>{{ $navigationPage->title ?: $navigationPage->type->label() }}</a>
        @endforeach
    </nav>
</header>
<div id="restaurant-content" tabindex="-1">
    @yield('content')
</div>
<footer class="site-footer">
    <div>
        <a class="site-footer-brand" href="{{ route('site.home', $restaurant->slug) }}">{{ $restaurant->name }}</a>
        @if ($siteProfile?->address)<p>{{ $siteProfile->address }}</p>@endif
    </div>
    @php($legalPages = $sitePages->filter(fn ($page) => in_array($page->type->value, ['privacy', 'terms'], true)))
    @if ($legalPages->isNotEmpty())
        <nav aria-label="Legal">
            @foreach ($legalPages as $legal)
                <a href="{{ route('site.page', [$restaurant->slug, $legal->type->value]) }}"
                    @if ($activePage === $legal->type->value) aria-current="page" @endif>{{ $legal->title ?: $legal->type->label() }}</a>
            @endforeach
        </nav>
    @endif
</footer>
@stack('scripts')
</body>
</html>
