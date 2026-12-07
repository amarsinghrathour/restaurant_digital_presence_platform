<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($isPreview ?? false)
        <meta name="robots" content="noindex, nofollow">
    @else
        <meta name="description" content="{{ $metaDescription }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $restaurant->name }}">
        <meta property="og:title" content="{{ $metaTitle }}">
        <meta property="og:description" content="{{ $metaDescription }}">
        <meta property="og:url" content="{{ $canonicalUrl }}">
        @if ($ogImage)<meta property="og:image" content="{{ $ogImage }}">@endif
        <link rel="canonical" href="{{ $canonicalUrl }}">
    @endif
    <title>{{ $metaTitle }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}?v={{ filemtime(public_path('css/menu.css')) }}-{{ filesize(public_path('css/menu.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/restaurant-site.css') }}?v={{ filemtime(public_path('css/restaurant-site.css')) }}-{{ filesize(public_path('css/restaurant-site.css')) }}">
    @unless ($isPreview ?? false)
        <script type="application/ld+json">@json($structuredData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
    @endunless
    @stack('head')
</head>
@php($isPreview = $isPreview ?? false)
<body class="restaurant-site @yield('body-class')"
    data-theme-heading="{{ $theme['typography_heading'] }}"
    data-theme-body="{{ $theme['typography_body'] }}"
    data-theme-header="{{ $theme['header_style'] }}"
    data-theme-radius="{{ $theme['radius'] }}"
    data-theme-navigation="{{ $theme['navigation'] }}"
    data-theme-category-style="{{ $theme['category_style'] }}"
    data-theme-dish-style="{{ $theme['dish_style'] }}"
    data-theme-story-style="{{ $theme['story_style'] }}"
    data-theme-brand-position="{{ $theme['brand_position'] }}"
    data-theme-footer-style="{{ $theme['footer_style'] }}"
    data-order-key="tableleaf-order-{{ $restaurant->slug }}"
    style="--canvas: {{ $theme['background'] }}; --ink: {{ $theme['text'] }}; --surface: {{ $theme['surface'] }}; --muted: {{ $theme['muted'] }}; --accent: {{ $theme['accent'] }}; --accent-ink: {{ $theme['accent_ink'] }}">
@if ($isPreview)<p class="site-preview-status" role="status">Theme preview{{ ($demoContentPreview ?? false) ? ' · Sample content shown where restaurant details are missing' : '' }}</p>@endif
<a class="site-skip" href="#restaurant-content">Skip to restaurant content</a>
<header @class(['site-header', 'site-header-centered' => $theme['brand_position'] === 'centered'])>
    <a class="site-brand" @unless ($isPreview) href="{{ $publicUrl('site.home', [$restaurant->slug]) }}" @endunless>
        @if ($siteLogo && $theme['show_logo'])
            @include('restaurant-site.image', ['photo' => $siteLogo, 'photoAlt' => '', 'lazy' => false])
        @endif
        <span>{{ $restaurant->name }}</span>
    </a>
    <nav class="site-nav" aria-label="Restaurant">
        <a @unless ($isPreview) href="{{ $publicUrl('site.home', [$restaurant->slug]) }}" @endunless @if ($activePage === 'home') aria-current="page" @endif>Home</a>
        <a @unless ($isPreview) href="{{ $publicUrl('menu.show', [$restaurant->slug]) }}" @endunless @if ($activePage === 'menu') aria-current="page" @endif>Menu</a>
        @foreach ($sitePages as $navigationPage)
            @continue(in_array($navigationPage->type->value, ['privacy', 'terms'], true))
            <a @unless ($isPreview) href="{{ $publicUrl('site.page', [$restaurant->slug, $navigationPage->type->value]) }}" @endunless
                @if ($activePage === $navigationPage->type->value) aria-current="page" @endif>{{ $navigationPage->title ?: $navigationPage->type->label() }}</a>
        @endforeach
    </nav>
</header>
<div id="restaurant-content" tabindex="-1">
    @yield('content')
</div>
<footer class="site-footer">
    <div>
        <a class="site-footer-brand" @unless ($isPreview) href="{{ $publicUrl('site.home', [$restaurant->slug]) }}" @endunless>{{ $restaurant->name }}</a>
        @if ($siteProfile?->address)<p>{{ $siteProfile->address }}</p>@endif
        @if ($theme['footer_style'] === 'hospitality' && $siteProfile?->opening_hours)
            <p class="site-footer-hours">{{ collect($siteProfile->opening_hours)->take(2)->map(fn ($hours, $day) => ucfirst($day).' '.$hours['opens'].'–'.$hours['closes'])->implode(' · ') }}</p>
        @endif
    </div>
    @php($legalPages = $sitePages->filter(fn ($page) => in_array($page->type->value, ['privacy', 'terms'], true)))
    @if ($legalPages->isNotEmpty())
        <nav aria-label="Legal">
            @foreach ($legalPages as $legal)
                <a @unless ($isPreview) href="{{ $publicUrl('site.page', [$restaurant->slug, $legal->type->value]) }}" @endunless
                    @if ($activePage === $legal->type->value) aria-current="page" @endif>{{ $legal->title ?: $legal->type->label() }}</a>
            @endforeach
        </nav>
    @endif
    @if ($theme['footer_style'] === 'hospitality')<span class="site-footer-credit">A warm welcome, powered by Tableleaf</span>@endif
</footer>
<nav class="site-mobile-nav" aria-label="Quick restaurant links">
    <a @unless ($isPreview) href="{{ $publicUrl('site.home', [$restaurant->slug]) }}" @endunless @if ($activePage === 'home') aria-current="page" @endif><span aria-hidden="true">⌂</span>Home</a>
    <a @unless ($isPreview) href="{{ $publicUrl('menu.show', [$restaurant->slug]) }}" @endunless @if ($activePage === 'menu') aria-current="page" @endif><span aria-hidden="true">≡</span>Menu</a>
    @if ($sitePages->first(fn ($page) => $page->type->value === 'about'))
        <a @unless ($isPreview) href="{{ $publicUrl('site.page', [$restaurant->slug, 'about']) }}" @endunless @if ($activePage === 'about') aria-current="page" @endif><span aria-hidden="true">✳</span>About</a>
    @elseif (in_array('visit', $theme['home_sections'], true) && $siteProfile && ($siteProfile->address || $siteProfile->opening_hours || $siteProfile->phone || $siteProfile->reservation_url || $siteProfile->map_url))
        <a @unless ($isPreview) href="{{ $publicUrl('site.home', [$restaurant->slug]) }}#visit-us" @endunless><span aria-hidden="true">⌖</span>Visit</a>
    @endif
</nav>
@stack('scripts')
<script src="{{ asset('js/restaurant-demo-images.js') }}" defer></script>
</body>
</html>
