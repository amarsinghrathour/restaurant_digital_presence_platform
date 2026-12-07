@php($showCover = ($siteCover || $demoCoverImageUrl) && $theme['show_images'])
<section @class(['site-home-hero', 'site-home-hero-no-image' => ! $showCover]) data-home-section="hero">
    <div class="site-home-hero-copy">
        @if ($siteProfile?->cuisines)
            <p class="site-home-eyebrow">{{ implode(' · ', $siteProfile->cuisines) }}</p>
        @else
            <p class="site-home-eyebrow">Welcome to {{ $restaurant->name }}</p>
        @endif
        <h1>{{ $restaurant->name }}</h1>
        @if ($openNow !== null)
            <p @class(['site-home-open', 'is-open' => $openNow])><span aria-hidden="true"></span>{{ $openNow ? 'Open now' : 'Currently closed' }}</p>
        @endif
        @if ($intro = $siteProfile?->intro ?: $restaurant->description)
            <p class="site-home-intro">{{ $intro }}</p>
        @endif
        <div class="site-home-actions">
            <a class="site-home-primary" @unless ($isPreview ?? false) href="{{ $publicUrl('menu.show', [$restaurant->slug]) }}" @endunless>
                Explore the menu <span aria-hidden="true">↗</span>
            </a>
            @if ($siteProfile?->map_url)
                <a class="site-home-secondary" @unless ($isPreview ?? false) href="{{ $siteProfile->map_url }}" @endunless>Find us</a>
            @elseif ($storyPage)
                <a class="site-home-secondary" @unless ($isPreview ?? false) href="{{ $publicUrl('site.page', [$restaurant->slug, 'about']) }}" @endunless>Our story</a>
            @endif
        </div>
        <div class="site-home-contact-links" aria-label="Contact the restaurant">
            @if ($siteProfile?->phone)<a @unless ($isPreview ?? false) href="tel:{{ preg_replace('/[^+0-9]/', '', $siteProfile->phone) }}" @endunless>Call the restaurant</a>@endif
            @if ($siteProfile?->whatsapp)<a @unless ($isPreview ?? false) href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $siteProfile->whatsapp) }}" @endunless>WhatsApp</a>@endif
            @if ($siteProfile?->reservation_url)<a @unless ($isPreview ?? false) href="{{ $siteProfile->reservation_url }}" @endunless>Reserve a table</a>@endif
        </div>
    </div>
    @if ($showCover)
        <div class="site-home-hero-media">
            @if ($siteCover)
                @include('restaurant-site.image', ['photo' => $siteCover, 'photoClass' => 'site-home-cover', 'photoAlt' => $siteCover->alt ?: $restaurant->name.' dining', 'highPriority' => true])
            @else
                <img class="site-home-cover" src="{{ $demoCoverImageUrl }}" alt="Modern Indian dining spread with copper curry bowls and charred naan" fetchpriority="high" data-demo-fallback-image>
            @endif
            <span class="site-home-media-caption">A table worth gathering around</span>
        </div>
    @endif
</section>
