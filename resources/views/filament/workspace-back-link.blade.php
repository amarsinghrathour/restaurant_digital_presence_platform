@php
    $workspaceBackRestaurant = $restaurant ?? auth()->user()?->restaurants()
        ->where('slug', request()->route('slug'))
        ->first();
    $workspaceBackTarget = match (true) {
        request()->routeIs('filament.restaurant.pages.workspace') => ['home', [], 'Back to Tableleaf home'],
        request()->routeIs('workspace.catalog.*') => ['workspace.catalog.index', [$workspaceBackRestaurant?->slug], 'Back to menus'],
        request()->routeIs('workspace.pricing.*') => ['workspace.pricing.index', [$workspaceBackRestaurant?->slug], 'Back to pricing'],
        request()->routeIs('availability.show') => ['availability.index', [$workspaceBackRestaurant?->slug], 'Back to availability'],
        request()->routeIs('availability.*') => ['filament.restaurant.pages.workspace', ['restaurant' => $workspaceBackRestaurant?->slug], 'Back to overview'],
        request()->routeIs('website.page', 'website.profile') => ['website.index', [$workspaceBackRestaurant?->slug], 'Back to website settings'],
        request()->routeIs('restaurant-domains.*') => ['website.index', [$workspaceBackRestaurant?->slug], 'Back to website settings'],
        request()->routeIs('theme-studio.preview') => ['theme-studio.index', [$workspaceBackRestaurant?->slug], 'Back to theme studio'],
        request()->routeIs('theme-studio.*') => ['filament.restaurant.pages.workspace', ['restaurant' => $workspaceBackRestaurant?->slug], 'Back to overview'],
        request()->routeIs('workspace.qr-codes.create', 'workspace.qr-codes.edit', 'workspace.qr-prints.*') => ['workspace.qr-codes.index', [$workspaceBackRestaurant?->slug], 'Back to QR codes'],
        request()->routeIs('qr-analytics.*') => ['workspace.qr-codes.index', [$workspaceBackRestaurant?->slug], 'Back to QR codes'],
        request()->routeIs('staff.*') => ['filament.restaurant.pages.workspace', ['restaurant' => $workspaceBackRestaurant?->slug], 'Back to overview'],
        request()->routeIs('site.media.*') => ['filament.restaurant.pages.workspace', ['restaurant' => $workspaceBackRestaurant?->slug], 'Back to overview'],
        default => ['filament.restaurant.pages.workspace', ['restaurant' => $workspaceBackRestaurant?->slug], 'Back to overview'],
    };
@endphp

@if ($workspaceBackRestaurant || $workspaceBackTarget[0] === 'home')
    @if (Route::has($workspaceBackTarget[0]))
    <nav class="workspace-back" aria-label="Page navigation">
        <a href="{{ route($workspaceBackTarget[0], $workspaceBackTarget[1]) }}">
            <span aria-hidden="true">←</span> {{ $workspaceBackTarget[2] }}
        </a>
    </nav>
    @endif
@endif
