@props(['href' => null, 'label' => null])

@php
    $restaurantSlug = request()->route('slug') ?? request()->query('restaurant');
    $workspaceUrl = Route::has('workspace.overview')
        ? route('workspace.overview', filled($restaurantSlug) ? ['restaurant' => $restaurantSlug] : [])
        : url('/app');
    $backTarget = match (true) {
        request()->routeIs('workspace.overview', 'platform.admin.restaurants') => null,
        request()->routeIs('support.platform.index') => null,
        request()->routeIs('support.platform.show') => [route('support.platform.index'), 'Back to support inbox'],
        request()->routeIs('platform.admin.plan-changes.*') => [route('platform.admin.plans'), 'Back to plans'],
        request()->routeIs('restaurant-plans.*') => [$workspaceUrl, 'Back to overview'],
        request()->routeIs('support.restaurant.show') => [route('support.restaurant.index', $restaurantSlug), 'Back to support requests'],
        request()->routeIs('availability.show') => [route('availability.index', $restaurantSlug), 'Back to availability'],
        request()->routeIs('website.page', 'website.profile', 'restaurant-domains.*') => [route('website.index', $restaurantSlug), 'Back to website settings'],
        request()->routeIs('theme-studio.preview') => [route('theme-studio.index', $restaurantSlug), 'Back to theme studio'],
        request()->routeIs('workspace.qr-codes.create', 'workspace.qr-codes.edit', 'workspace.qr-prints.*', 'qr-analytics.*') => [route('workspace.qr-codes.index', $restaurantSlug), 'Back to QR codes'],
        request()->is('platform/plans*') => [route('platform.admin.restaurants'), 'Back to restaurants'],
        default => [$workspaceUrl, 'Back to overview'],
    };
@endphp

@if ($href || $backTarget)
    <nav class="tableleaf-back-link" aria-label="Page navigation">
        <a class="btn btn-outline-secondary" href="{{ $href ?? $backTarget[0] }}">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            {{ $label ?? $backTarget[1] }}
        </a>
    </nav>
@endif
