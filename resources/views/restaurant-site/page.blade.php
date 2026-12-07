@extends('restaurant-site.layout')

@section('content')
<main class="site-content site-page">
    <h1>{{ $page->title ?: $page->type->label() }}</h1>
    @if ($page->body)<div class="site-body">{{ $page->body }}</div>@endif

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
            @if (isset($demoAboutImageUrl))
                <figure class="site-about-hero">
                    <img src="{{ $demoAboutImageUrl }}" alt="Contemporary Indian kitchen with an open clay tandoor" data-demo-fallback-image>
                    <figcaption>Warm hospitality, thoughtful cooking.</figcaption>
                </figure>
                <div class="site-about-values">
                    @foreach ($demoAboutStories as $story)
                        <article class="site-about-value">
                            <span aria-hidden="true">✳</span>
                            <h2>{{ $story[0] }}</h2>
                            <p>{{ $story[1] }}</p>
                        </article>
                    @endforeach
                </div>
                <section class="site-about-visit">
                    <p class="site-home-kicker">A seat is waiting</p>
                    <h2>Visit {{ $restaurant->name }}</h2>
                    @if ($siteProfile?->opening_hours)
                        <dl class="site-home-hours">
                            @foreach (\App\Models\RestaurantSiteProfile::DAYS as $day)
                                @php($hours = $siteProfile->opening_hours[$day] ?? null)
                                <div><dt>{{ ucfirst($day) }}</dt><dd>{{ $hours ? $hours['opens'].'–'.$hours['closes'] : 'Closed' }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </section>
            @endif
            @if ($siteProfile?->amenities)
                <h2>Amenities</h2>
                <p>{{ implode(' · ', $siteProfile->amenities) }}</p>
            @endif
            @if ($siteProfile?->payment_methods)
                <h2>Accepted payments</h2>
                <p>{{ implode(' · ', $siteProfile->payment_methods) }}</p>
            @endif
            @break
    @endswitch
</main>
@endsection
