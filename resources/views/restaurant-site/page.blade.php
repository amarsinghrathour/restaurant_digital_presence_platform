@extends('restaurant-site.layout')

@section('content')
<main class="site-content site-page">
    <h1>{{ $page->title ?: $page->type->label() }}</h1>
    @if ($page->body)<div class="site-body">{{ $page->body }}</div>@endif

    @switch($page->type->value)
        @case('gallery')
            @if ($siteGallery->isNotEmpty())
                <div class="site-gallery">
                    @foreach ($siteGallery as $image)
                        <img src="{{ $image->publicUrl($restaurant) }}" alt="{{ $image->alt }}" loading="lazy" width="{{ $image->width }}" height="{{ $image->height }}">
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
