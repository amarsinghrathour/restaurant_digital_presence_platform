@extends('restaurant-site.layout')

@section('content')
<main class="site-content">
    <section @class(['site-hero', 'site-hero-with-cover' => $siteCover])>
        <div class="site-hero-copy">
            @if ($siteProfile?->cuisines)<p class="site-cuisines">{{ implode(' · ', $siteProfile->cuisines) }}</p>@endif
            <h1>{{ $restaurant->name }}</h1>
            @if ($openNow !== null)<p class="site-open-status">{{ $openNow ? 'Open now' : 'Currently closed' }}</p>@endif
            @if ($intro = $siteProfile?->intro ?: $restaurant->description)<p class="site-intro">{{ $intro }}</p>@endif
            <div class="site-actions">
                <a class="site-menu-link" href="{{ route('menu.show', $restaurant->slug) }}">View menu</a>
                @if ($siteProfile?->map_url)<a href="{{ $siteProfile->map_url }}">Directions</a>@endif
                @if ($siteProfile?->phone)<a href="tel:{{ preg_replace('/[^+0-9]/', '', $siteProfile->phone) }}">Call</a>@endif
                @if ($siteProfile?->whatsapp)<a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $siteProfile->whatsapp) }}">WhatsApp</a>@endif
                @if ($siteProfile?->reservation_url)<a href="{{ $siteProfile->reservation_url }}">Reservations</a>@endif
            </div>
        </div>
        @if ($siteCover)
            <img class="site-cover" src="{{ $siteCover->publicUrl($restaurant) }}" alt="{{ $siteCover->alt }}"
                width="{{ $siteCover->width }}" height="{{ $siteCover->height }}" fetchpriority="high">
        @endif
    </section>
    @if ($featuredDishes->isNotEmpty())
        <section class="site-section">
            <h2>Featured dishes</h2>
            <div class="dish-grid">
                @foreach ($featuredDishes as $dish)
                    <article class="dish">
                        @if ($image = $featuredImages->get($dish->id))
                            <img src="{{ $image->publicUrl($restaurant) }}" alt="{{ $image->alt }}"
                                loading="lazy" width="{{ $image->width }}" height="{{ $image->height }}">
                        @elseif ($dish->image)
                            <img src="{{ route('menu.media', [$restaurant->slug, basename($dish->image)]) }}"
                                alt="" loading="lazy" width="640" height="400">
                        @endif
                        <div class="dish-copy">
                            <div class="dish-head">
                                <h3><a href="{{ route('menu.dish', [$restaurant->slug, $dish->public_id]) }}">{{ $dish->name }}</a></h3>
                                <div class="dish-price">@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $dish->price_minor, 'discountMinor' => $dish->discount_price_minor])</div>
                            </div>
                            @if ($dish->description)<p>{{ $dish->description }}</p>@endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</main>
@endsection
