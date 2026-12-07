@extends('restaurant-site.layout')

@section('content')
<main class="site-content site-page">
    @if ($page->type->value === 'about')
        <section class="site-about-intro">
            <div class="site-about-copy">
                <p class="site-home-kicker">A little about us</p>
                <h1>{{ $page->title ?: 'Made for gathering' }}</h1>
                @if ($page->body)<div class="site-body">{{ $page->body }}</div>@endif
            </div>
            @if ($theme['show_images'] && ($aboutImage ?? null))
                @include('restaurant-site.image', ['photo' => $aboutImage, 'photoClass' => 'site-about-photo', 'photoAlt' => $aboutImage->alt ?: $restaurant->name.' kitchen'])
            @elseif ($theme['show_images'] && isset($demoAboutImageUrl))
                <img class="site-about-photo" src="{{ $demoAboutImageUrl }}" alt="A sample dish from {{ $restaurant->name }}" data-demo-fallback-image>
            @endif
        </section>
        <section class="site-about-values" aria-label="What makes us special">
            @foreach ($aboutStories ?? [] as [$number, $title, $description])
                <article class="site-about-value"><span class="site-about-value-number">{{ $number }}</span><div><h2>{{ $title }}</h2><p>{{ $description }}</p></div></article>
            @endforeach
        </section>
        @if ($siteProfile?->amenities)
            <p class="site-about-note">{{ implode(' · ', $siteProfile->amenities) }}</p>
        @endif
        <section class="site-about-visit" aria-labelledby="about-visit-title">
            <div class="site-about-visit-copy">
                <p class="site-home-kicker">A seat is waiting</p>
                <h2 id="about-visit-title">Visit {{ $restaurant->name }}</h2>
                @if ($siteProfile?->address)<address>{{ $siteProfile->address }}</address>@endif
                <div class="site-home-actions">
                    @if ($siteProfile?->map_url)<a class="site-home-primary" href="{{ $siteProfile->map_url }}">Get directions <span aria-hidden="true">↗</span></a>@endif
                    <a class="site-home-secondary" href="{{ $publicUrl('menu.show', [$restaurant->slug]) }}">Browse menu</a>
                </div>
            </div>
            @if ($siteProfile?->opening_hours)
                <dl class="site-home-hours"><dt>Visit &amp; hours</dt>
                    @foreach (\App\Models\RestaurantSiteProfile::DAYS as $day)
                        @php($hours = $siteProfile->opening_hours[$day] ?? null)
                        <div><dt>{{ ucfirst($day) }}</dt><dd>{{ $hours ? $hours['opens'].'–'.$hours['closes'] : 'Closed' }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </section>
    @else
        <h1>{{ $page->title ?: $page->type->label() }}</h1>
        @if ($page->body)<div class="site-body">{{ $page->body }}</div>@endif
    @endif

    @switch($page->type->value)
        @case('gallery')
            @if ($theme['show_images'] && $siteGallery->isNotEmpty())
                <div class="site-gallery">
                    @foreach ($siteGallery as $image)
                        @include('restaurant-site.image', ['photo' => $image])
                    @endforeach
                </div>
            @endif
            @break
        @case('contact')
            @if ($siteProfile)
                <ul class="site-detail-list">
                    @if ($siteProfile->phone)<li><a href="tel:{{ preg_replace('/[^+0-9]/', '', $siteProfile->phone) }}">{{ $siteProfile->phone }}</a></li>@endif
                    @if ($siteProfile->whatsapp)<li><a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $siteProfile->whatsapp) }}">WhatsApp</a></li>@endif
                    @if ($siteProfile->email)<li><a href="mailto:{{ $siteProfile->email }}">{{ $siteProfile->email }}</a></li>@endif
                    @if ($siteProfile->reservation_url)<li><a href="{{ $siteProfile->reservation_url }}">Reservations</a></li>@endif
                    @foreach ($siteProfile->social_links ?? [] as $network => $url)
                        <li><a href="{{ $url }}">{{ ucfirst($network) }}</a></li>
                    @endforeach
                </ul>
            @endif
            @break
        @case('location')
            @if ($siteProfile?->address)<address>{{ $siteProfile->address }}</address>@endif
            @if ($siteProfile?->map_url)<p><a href="{{ $siteProfile->map_url }}">Get directions</a></p>@endif
            @break
        @case('hours')
            @if ($siteProfile?->opening_hours)
                <dl class="site-hours">
                    @foreach (\App\Models\RestaurantSiteProfile::DAYS as $day)
                        @php($hours = $siteProfile->opening_hours[$day] ?? null)
                        <div>
                            <dt>{{ ucfirst($day) }}</dt>
                            <dd>{{ $hours ? $hours['opens'].'–'.$hours['closes'] : 'Closed' }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
            @break
        @case('about')
            @if ($siteProfile?->payment_methods)
                <h2>Accepted payments</h2>
                <p>{{ implode(' · ', $siteProfile->payment_methods) }}</p>
            @endif
            @break
    @endswitch
</main>
@endsection
