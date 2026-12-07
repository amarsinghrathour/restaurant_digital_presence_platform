@if ($theme['show_images'] && ($siteGallery->isNotEmpty() || ! empty($demoGalleryImageUrls)))
    <section class="site-home-section" data-home-section="gallery">
        <div class="site-home-section-heading">
            <div><p class="site-home-kicker">A glimpse around the table</p><h2>Made to be shared</h2></div>
        </div>
        <div class="site-home-gallery">
            @foreach ($siteGallery->take(4) as $galleryImage)
                @include('restaurant-site.image', ['photo' => $galleryImage, 'photoClass' => 'site-home-gallery-image'])
            @endforeach
            @if ($siteGallery->isEmpty())
                @foreach ($demoGalleryImageUrls as $demoGalleryImageUrl)
                    <img class="site-home-gallery-image" src="{{ $demoGalleryImageUrl }}" alt="A sample dish from the restaurant menu" loading="lazy" data-demo-fallback-image>
                @endforeach
            @endif
        </div>
    </section>
@endif
