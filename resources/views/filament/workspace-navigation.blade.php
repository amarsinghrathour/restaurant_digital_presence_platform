@php
    $workspaceRestaurant = $restaurant ?? auth()->user()?->restaurants()
        ->where('slug', request()->route('slug'))
        ->first();
    $workspaceRestaurants = isset($restaurants)
        ? $restaurants
        : auth()->user()?->restaurants()->orderBy('name')->get() ?? collect();
    $workspaceRole = $workspaceRestaurant
        ? auth()->user()?->restaurantRole($workspaceRestaurant)
        : null;
@endphp

@if ($workspaceRestaurant && $workspaceRole)
    <aside class="workspace-sidebar" aria-label="Restaurant workspace">
        <a class="workspace-brand" href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $workspaceRestaurant->slug]) }}">
            <span class="workspace-brand-mark" aria-hidden="true">T</span>
            <span><strong>Tableleaf</strong><small>Restaurant workspace</small></span>
        </a>

        <div class="workspace-context">
            @if ($workspaceRestaurants->count() > 1)
                <label for="workspace-restaurant">Restaurant</label>
                <form method="get" action="{{ route('filament.restaurant.pages.workspace') }}">
                    <select id="workspace-restaurant" name="restaurant" onchange="this.form.submit()">
                        @foreach ($workspaceRestaurants as $membership)
                            <option value="{{ $membership->slug }}" @selected($workspaceRestaurant->is($membership))>{{ $membership->name }}</option>
                        @endforeach
                    </select>
                    <button class="workspace-switch-submit" type="submit">Switch restaurant</button>
                </form>
            @else
                <span class="workspace-context-label">Restaurant</span>
                <strong>{{ $workspaceRestaurant->name }}</strong>
            @endif
        </div>

        <nav class="workspace-nav" aria-label="Restaurant tools">
            <a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $workspaceRestaurant->slug]) }}"
                @if (request()->routeIs('filament.restaurant.pages.workspace')) aria-current="page" @endif>
                <span class="workspace-nav-icon" aria-hidden="true">⌂</span><span>Overview</span>
            </a>

            @if ($workspaceRole->canEditMenu())
                <a href="{{ route('workspace.catalog.index', $workspaceRestaurant->slug) }}"
                    @if (request()->routeIs('workspace.catalog.*')) aria-current="page" @endif>
                    <span class="workspace-nav-icon" aria-hidden="true">▤</span><span>Menus and dishes</span>
                </a>
                <a href="{{ route('availability.index', $workspaceRestaurant->slug) }}"
                    @if (request()->routeIs('availability.*')) aria-current="page" @endif>
                    <span class="workspace-nav-icon" aria-hidden="true">◷</span><span>Availability</span>
                </a>
            @endif

            @if ($workspaceRole->canEditPrices())
                <a href="{{ route('workspace.pricing.index', $workspaceRestaurant->slug) }}"
                    @if (request()->routeIs('workspace.pricing.*')) aria-current="page" @endif>
                    <span class="workspace-nav-icon" aria-hidden="true">₹</span><span>Pricing</span>
                </a>
            @endif

            @if ($workspaceRole->canEditAppearance())
                <span class="workspace-nav-group">Website and brand</span>
                <a href="{{ route('website.index', $workspaceRestaurant->slug) }}"
                    @if (request()->routeIs('website.*')) aria-current="page" @endif>
                    <span class="workspace-nav-icon" aria-hidden="true">⌘</span><span>Website content</span>
                </a>
                @if (Route::has('site.media.index'))
                    <a href="{{ route('site.media.index', $workspaceRestaurant->slug) }}"
                        @if (request()->routeIs('site.media.*')) aria-current="page" @endif>
                        <span class="workspace-nav-icon" aria-hidden="true">▧</span><span>Images</span>
                    </a>
                @endif
                <a href="{{ route('theme-studio.index', $workspaceRestaurant->slug) }}"
                    @if (request()->routeIs('theme-studio.*')) aria-current="page" @endif>
                    <span class="workspace-nav-icon" aria-hidden="true">◐</span><span>Theme studio</span>
                </a>
                <a href="{{ route('restaurant-domains.index', $workspaceRestaurant->slug) }}"
                    @if (request()->routeIs('restaurant-domains.*')) aria-current="page" @endif>
                    <span class="workspace-nav-icon" aria-hidden="true">◎</span><span>Custom domain</span>
                </a>

                <span class="workspace-nav-group">Guests and QR</span>
                <a href="{{ route('workspace.qr-codes.index', $workspaceRestaurant->slug) }}"
                    @if (request()->routeIs('workspace.qr-codes.*', 'workspace.qr-prints.*')) aria-current="page" @endif>
                    <span class="workspace-nav-icon" aria-hidden="true">▦</span><span>QR codes</span>
                </a>
                <a href="{{ route('qr-analytics.index', $workspaceRestaurant->slug) }}"
                    @if (request()->routeIs('qr-analytics.*')) aria-current="page" @endif>
                    <span class="workspace-nav-icon" aria-hidden="true">⌁</span><span>QR analytics</span>
                </a>
            @endif

            @if ($workspaceRole->canManageStaff())
                <span class="workspace-nav-group">Team</span>
                <a href="{{ route('staff.index', $workspaceRestaurant->slug) }}"
                    @if (request()->routeIs('staff.index')) aria-current="page" @endif>
                    <span class="workspace-nav-icon" aria-hidden="true">♧</span><span>Staff</span>
                </a>
            @endif

            @if ($workspaceRestaurant->published_at)
                <a class="workspace-public-link" href="{{ route('menu.show', $workspaceRestaurant->slug) }}">
                    <span class="workspace-nav-icon" aria-hidden="true">↗</span><span>View guest menu</span>
                </a>
            @endif
        </nav>

        <div class="workspace-sidebar-footer">
            <span>{{ str($workspaceRole->value)->replace('_', ' ')->title() }}</span>
            @if (Route::has('filament.restaurant.auth.logout'))
                <form method="post" action="{{ route('filament.restaurant.auth.logout') }}">
                    @csrf
                    <button type="submit">Sign out</button>
                </form>
            @endif
        </div>
    </aside>
@endif
