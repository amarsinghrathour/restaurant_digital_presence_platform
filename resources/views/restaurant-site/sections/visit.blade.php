@if ($siteProfile && ($siteProfile->address || $siteProfile->opening_hours || $siteProfile->phone || $siteProfile->reservation_url || $siteProfile->map_url))
    <section class="site-home-visit" id="visit-us" data-home-section="visit">
        <div class="site-home-visit-intro">
            <p class="site-home-kicker">Your seat is waiting</p>
            <h2>Come by for a while.</h2>
            @if ($siteProfile->address)<address>{{ $siteProfile->address }}</address>@endif
            <div class="site-home-actions">
                @if ($siteProfile->map_url)<a class="site-home-primary" @unless ($isPreview ?? false) href="{{ $siteProfile->map_url }}" @endunless>Get directions <span aria-hidden="true">↗</span></a>@endif
                @if ($siteProfile->reservation_url)<a class="site-home-secondary" @unless ($isPreview ?? false) href="{{ $siteProfile->reservation_url }}" @endunless>Reserve a table</a>@endif
                @if ($siteProfile->phone)<a class="site-home-secondary" @unless ($isPreview ?? false) href="tel:{{ preg_replace('/[^+0-9]/', '', $siteProfile->phone) }}" @endunless>Call us</a>@endif
            </div>
        </div>
        @if ($siteProfile->opening_hours)
            <dl class="site-home-hours">
                <dt>Opening hours</dt>
                @foreach (\App\Models\RestaurantSiteProfile::DAYS as $day)
                    @php($hours = $siteProfile->opening_hours[$day] ?? null)
                    @if ($hours)
                        <div><dt>{{ ucfirst($day) }}</dt><dd>{{ $hours['opens'] }} – {{ $hours['closes'] }}</dd></div>
                    @else
                        <div><dt>{{ ucfirst($day) }}</dt><dd>Closed</dd></div>
                    @endif
                @endforeach
            </dl>
        @endif
    </section>
@endif
