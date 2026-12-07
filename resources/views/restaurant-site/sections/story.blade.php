@if ($storyPage && filled($storyPage->body))
    @php($storyImage = $theme['show_images'] ? $siteGallery->first() : null)
    @php($storyDemoImage = $theme['show_images'] && ! $storyImage ? ($demoGalleryImageUrls[0] ?? null) : null)
    <section @class(['site-home-story', 'has-image' => $storyImage || $storyDemoImage, 'story-style-'.$theme['story_style']]) data-home-section="story">
        <div class="site-home-story-mark" aria-hidden="true">“</div>
        <div class="site-home-story-copy">
            <p class="site-home-kicker">The people and craft behind the plate</p>
            <h2>{{ $storyPage->title ?: 'Our story' }}</h2>
            <p>{{ \Illuminate\Support\Str::limit($storyPage->body, 520) }}</p>
            @unless ($isPreview ?? false)<a class="site-home-text-link" href="{{ $publicUrl('site.page', [$restaurant->slug, 'about']) }}">Meet us <span aria-hidden="true">↗</span></a>@endunless
        </div>
        @if ($storyImage)
            @include('restaurant-site.image', ['photo' => $storyImage, 'photoClass' => 'site-home-story-image'])
        @elseif ($storyDemoImage)
            <img class="site-home-story-image" src="{{ $storyDemoImage }}" alt="{{ $restaurant->name }} kitchen and dining room" loading="lazy" data-demo-fallback-image>
        @endif
    </section>
@endif
