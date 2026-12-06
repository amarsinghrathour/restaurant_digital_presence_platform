@if ($featuredDishes->isNotEmpty())
    <section class="site-home-section" data-home-section="featured_dishes">
        <div class="site-home-section-heading">
            <div><p class="site-home-kicker">From our kitchen</p><h2>Guest favourites</h2></div>
            <a class="site-home-text-link" @unless ($isPreview ?? false) href="{{ $publicUrl('menu.show', [$restaurant->slug]) }}" @endunless>Explore every dish <span aria-hidden="true">↗</span></a>
        </div>
        <div @class(['site-featured-grid', 'site-featured-list' => $theme['layout'] === 'list'])>
            @foreach ($featuredDishes as $dish)
                <article class="site-featured-card">
                    @if ($theme['show_images'])
                        @if ($image = $featuredImages->get($dish->id))
                            @include('restaurant-site.image', ['photo' => $image, 'photoClass' => 'site-featured-image'])
                        @elseif ($dish->image)
                            @include('restaurant-site.image', ['photo' => null, 'legacyPath' => $dish->image, 'photoClass' => 'site-featured-image'])
                        @endif
                    @endif
                    <div class="site-featured-copy">
                        <div class="site-featured-title">
                            <h3>@if ($isPreview ?? false){{ $dish->name }}@else<a href="{{ $publicUrl('menu.dish', [$restaurant->slug, $dish->public_id]) }}">{{ $dish->name }}</a>@endif</h3>
                            @if ($theme['show_prices'])<span>@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $dish->price_minor, 'discountMinor' => $dish->discount_price_minor])</span>@endif
                        </div>
                        @if ($theme['show_descriptions'] && $dish->description)<p>{{ $dish->description }}</p>@endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endif
