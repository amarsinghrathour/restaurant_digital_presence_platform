@if ($homeCategories->isNotEmpty())
    <section class="site-home-section" data-home-section="browse_categories">
        <div class="site-home-section-heading">
            <div><p class="site-home-kicker">A little something for everyone</p><h2>Browse the menu</h2></div>
            <a class="site-home-text-link" @unless ($isPreview ?? false) href="{{ $publicUrl('menu.show', [$restaurant->slug]) }}" @endunless>See the full menu <span aria-hidden="true">↗</span></a>
        </div>
        <div class="site-category-grid">
            @foreach ($homeCategories as $category)
                @php
                    $categoryImage = $categoryImages->get($category->id);
                    $categoryMenu = $category->menu;
                    $categoryMenuUrl = $categoryMenu?->is_default || ! $categoryMenu
                        ? $publicUrl('menu.show', [$restaurant->slug])
                        : $publicUrl('menu.alternate', [$restaurant->slug, $categoryMenu->slug]);
                @endphp
                <a @class(['site-category-card', 'has-image' => $theme['show_images'] && $categoryImage]) @unless ($isPreview ?? false) href="{{ $categoryMenuUrl }}#category-{{ $category->id }}" @endunless>
                    @if ($theme['show_images'] && $categoryImage)
                        @include('restaurant-site.image', ['photo' => $categoryImage, 'photoClass' => 'site-category-image', 'photoAlt' => $categoryImage->alt ?: $category->name])
                    @else
                        <span class="site-category-image site-category-art" aria-hidden="true"></span>
                    @endif
                    <span class="site-category-shade" aria-hidden="true"></span>
                    <span class="site-category-copy">
                        <strong>{{ $category->name }}</strong>
                        @if ($theme['show_descriptions'] && $category->description)<span>{{ $category->description }}</span>@endif
                        <small>{{ $category->available_items_count }} {{ \Illuminate\Support\Str::plural('dish', $category->available_items_count) }}</small>
                    </span>
                    <span class="site-category-arrow" aria-hidden="true">↗</span>
                </a>
            @endforeach
        </div>
    </section>
@endif
