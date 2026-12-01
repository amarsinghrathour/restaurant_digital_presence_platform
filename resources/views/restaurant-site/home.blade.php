@extends('restaurant-site.layout')

@section('content')
<main class="site-content">
    @php($showCover = $siteCover && $theme['show_images'])
    <section @class(['site-hero', 'site-hero-with-cover' => $showCover])>
        <div class="site-hero-copy">
            @if ($siteProfile?->cuisines)<p class="site-cuisines">{{ implode(' · ', $siteProfile->cuisines) }}</p>@endif
            <h1>{{ $restaurant->name }}</h1>
            @if ($openNow !== null)<p class="site-open-status">{{ $openNow ? 'Open now' : 'Currently closed' }}</p>@endif
            @if ($intro = $siteProfile?->intro ?: $restaurant->description)<p class="site-intro">{{ $intro }}</p>@endif
            <div class="site-actions">
                <a class="site-menu-link" @unless ($isPreview ?? false) href="{{ $publicUrl('menu.show', [$restaurant->slug]) }}" @endunless>View menu</a>
                @unless ($isPreview ?? false)
                    @if ($siteProfile?->map_url)<a href="{{ $siteProfile->map_url }}">Directions</a>@endif
                    @if ($siteProfile?->phone)<a href="tel:{{ preg_replace('/[^+0-9]/', '', $siteProfile->phone) }}">Call</a>@endif
                    @if ($siteProfile?->whatsapp)<a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $siteProfile->whatsapp) }}">WhatsApp</a>@endif
                    @if ($siteProfile?->reservation_url)<a href="{{ $siteProfile->reservation_url }}">Reservations</a>@endif
                @endunless
            </div>
        </div>
        @if ($showCover)
            @include('restaurant-site.image', ['photo' => $siteCover, 'photoClass' => 'site-cover', 'highPriority' => true])
        @endif
    </section>
    @if ($featuredDishes->isNotEmpty())
        <section class="site-section">
            <h2>Featured dishes</h2>
            <div @class(['dish-grid', 'dish-list' => $theme['layout'] === 'list'])>
                @foreach ($featuredDishes as $dish)
                    <article class="dish">
                        @if ($theme['show_images'])
                            @if ($image = $featuredImages->get($dish->id))
                                @include('restaurant-site.image', ['photo' => $image])
                            @elseif ($dish->image)
                                @include('restaurant-site.image', ['photo' => null, 'legacyPath' => $dish->image])
                            @endif
                        @endif
                        <div class="dish-copy">
                            <div class="dish-head">
                                <h3>
                                    @if ($isPreview ?? false)
                                        {{ $dish->name }}
                                    @else
                                        <a href="{{ $publicUrl('menu.dish', [$restaurant->slug, $dish->public_id]) }}">{{ $dish->name }}</a>
                                    @endif
                                </h3>
                                @if ($theme['show_prices'])
                                    <div class="dish-price">@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $dish->price_minor, 'discountMinor' => $dish->discount_price_minor])</div>
                                @endif
                            </div>
                            @if ($theme['show_descriptions'] && $dish->description)<p>{{ $dish->description }}</p>@endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</main>
@endsection
