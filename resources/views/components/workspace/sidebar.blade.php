@props(['restaurant' => null, 'restaurants' => null])

@php
    $workspaceRestaurant = $restaurant ?? auth()->user()?->restaurants()
        ->where('slug', request()->route('slug') ?? request()->query('restaurant'))
        ->first();
    $workspaceRestaurants = $restaurants ?? auth()->user()?->restaurants()->orderBy('name')->get() ?? collect();
    $workspaceRole = $workspaceRestaurant
        ? auth()->user()?->restaurantRole($workspaceRestaurant)
        : null;
    $restaurantSlug = $workspaceRestaurant?->slug;
    $navigationGroups = [
        'Menus and pricing' => [
            ['label' => 'Menus and dishes', 'icon' => '▤', 'route' => 'workspace.catalog.index', 'active' => ['workspace.catalog.*'], 'visible' => $workspaceRole?->canEditMenu()],
            ['label' => 'Availability', 'icon' => '◷', 'route' => 'availability.index', 'active' => ['availability.*'], 'visible' => $workspaceRole?->canEditMenu()],
            ['label' => 'Pricing', 'icon' => '₹', 'route' => 'workspace.pricing.index', 'active' => ['workspace.pricing.*'], 'visible' => $workspaceRole?->canEditPrices()],
        ],
        'Website and brand' => [
            ['label' => 'Website content', 'icon' => '⌘', 'route' => 'website.index', 'active' => ['website.*'], 'visible' => $workspaceRole?->canEditAppearance()],
            ['label' => 'Images', 'icon' => '▧', 'route' => 'site.media.index', 'active' => ['site.media.*'], 'visible' => $workspaceRole?->canEditAppearance() && Route::has('site.media.index')],
            ['label' => 'Theme studio', 'icon' => '◐', 'route' => 'theme-studio.index', 'active' => ['theme-studio.*'], 'visible' => $workspaceRole?->canEditAppearance()],
            ['label' => 'Custom domain', 'icon' => '◎', 'route' => 'restaurant-domains.index', 'active' => ['restaurant-domains.*'], 'visible' => $workspaceRole?->canEditAppearance()],
        ],
        'Guests and QR' => [
            ['label' => 'QR codes', 'icon' => '▦', 'route' => 'workspace.qr-codes.index', 'active' => ['workspace.qr-codes.*', 'workspace.qr-prints.*'], 'visible' => $workspaceRole?->canEditAppearance()],
            ['label' => 'QR analytics', 'icon' => '⌁', 'route' => 'qr-analytics.index', 'active' => ['qr-analytics.*'], 'visible' => $workspaceRole?->canEditAppearance()],
        ],
        'Team' => [
            ['label' => 'Staff', 'icon' => '♧', 'route' => 'staff.index', 'active' => ['staff.index'], 'visible' => $workspaceRole?->canManageStaff()],
        ],
    ];
@endphp

@if ($workspaceRestaurant && $workspaceRole)
    <aside class="workspace-sidebar" aria-label="Restaurant workspace" data-workspace-sidebar>
        <div class="workspace-sidebar-heading">
            <a class="workspace-brand" href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurantSlug]) }}">
                <img src="{{ asset('images/tableleaf-mark.png') }}" alt="" width="40" height="40">
                <span class="workspace-brand-copy"><strong>Tableleaf</strong><small>Restaurant workspace</small></span>
            </a>
            <button class="workspace-sidebar-toggle" type="button" data-workspace-sidebar-toggle aria-label="Collapse sidebar" aria-expanded="true">
                <span aria-hidden="true">‹</span>
            </button>
        </div>

        <div class="workspace-context">
            @if ($workspaceRestaurants->count() > 1)
                <label for="workspace-restaurant">Restaurant</label>
                <form method="get" action="{{ route('filament.restaurant.pages.workspace') }}">
                    <select id="workspace-restaurant" name="restaurant">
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
            <a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurantSlug]) }}"
                aria-label="Overview"
                title="Overview"
                @if (request()->routeIs('filament.restaurant.pages.workspace')) aria-current="page" @endif>
                <span class="workspace-nav-icon" aria-hidden="true">⌂</span><span>Overview</span>
            </a>

            @foreach ($navigationGroups as $groupName => $items)
                @php($visibleItems = collect($items)->filter(fn (array $item): bool => (bool) $item['visible'] && Route::has($item['route']))->values())
                @if ($visibleItems->isNotEmpty())
                    <span class="workspace-nav-group">{{ $groupName }}</span>
                    @foreach ($visibleItems as $item)
                        <a href="{{ route($item['route'], $restaurantSlug) }}"
                            aria-label="{{ $item['label'] }}"
                            title="{{ $item['label'] }}"
                            @if (request()->routeIs(...$item['active'])) aria-current="page" @endif>
                            <span class="workspace-nav-icon" aria-hidden="true">{{ $item['icon'] }}</span><span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                @endif
            @endforeach

            @if ($workspaceRestaurant->published_at)
                <a class="workspace-public-link" href="{{ route('menu.show', $restaurantSlug) }}" aria-label="View guest menu" title="View guest menu">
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
<script src="{{ asset('js/workspace-sidebar.js') }}" defer></script>
