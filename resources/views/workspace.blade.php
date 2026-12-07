@extends('layouts.admin')

@section('page_title', 'Restaurant overview')
@section('page_eyebrow', 'Restaurant workspace')
@section('page_description', 'Manage your menu, guest experience, and restaurant details from one place.')

@section('page_actions')
    @if ($restaurant->published_at)
        <a class="btn btn-primary" href="{{ route('menu.show', $restaurant->slug) }}" target="_blank" rel="noopener">View guest menu <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i></a>
    @else
        <span class="badge text-bg-secondary">Website draft</span>
    @endif
@stop

@section('content_body')
    @if ($restaurants->count() > 1)
        <x-admin.card class="mb-4">
            <form class="d-flex flex-wrap align-items-end gap-3" method="get" action="{{ route('workspace.overview') }}">
                <div class="flex-grow-1" style="max-width: 32rem">
                    <label class="form-label" for="overview-restaurant">Restaurant</label>
                    <select class="form-select" id="overview-restaurant" name="restaurant">
                        @foreach ($restaurants as $membership)
                            <option value="{{ $membership->slug }}" @selected($restaurant->is($membership))>{{ $membership->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-outline-primary" type="submit">Switch restaurant</button>
            </form>
        </x-admin.card>
    @endif

    <section class="tableleaf-stat-grid" aria-label="Restaurant overview">
        <div class="tableleaf-stat"><div class="tableleaf-stat-label">Menus</div><div class="tableleaf-stat-value">{{ $restaurant->menus->count() }}</div><div class="tableleaf-stat-detail">Organize dishes by service</div></div>
        <div class="tableleaf-stat"><div class="tableleaf-stat-label">Categories</div><div class="tableleaf-stat-value">{{ $restaurant->categories->count() }}</div><div class="tableleaf-stat-detail">Browseable menu sections</div></div>
        <div class="tableleaf-stat"><div class="tableleaf-stat-label">Dishes</div><div class="tableleaf-stat-value">{{ $restaurant->items->count() }}</div><div class="tableleaf-stat-detail">Items across your menus</div></div>
        <div class="tableleaf-stat"><div class="tableleaf-stat-label">Website</div><div class="tableleaf-stat-value">{{ $restaurant->published_at ? 'Published' : 'Draft' }}</div><div class="tableleaf-stat-detail">{{ $restaurant->published_at ? 'Guests can scan your QR code' : 'Review content before publishing' }}</div></div>
    </section>

    <div class="row g-4">
        <div class="col-12 col-xl-7">
            <x-admin.card title="Manage {{ $restaurant->name }}" description="Your changes appear on the guest menu when published.">
                <div class="row g-3">
                    @if ($role?->canEditMenu())
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('workspace.catalog.index', $restaurant->slug) }}"><i class="bi bi-journal-richtext" aria-hidden="true"></i><span><strong>Menus</strong><small>Manage menus; use the sidebar for categories and dishes</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('availability.index', $restaurant->slug) }}"><i class="bi bi-clock-history" aria-hidden="true"></i><span><strong>Availability</strong><small>Set serving schedules and overrides</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                    @endif
                    @if ($role?->canEditPrices())
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('workspace.pricing.index', $restaurant->slug) }}"><i class="bi bi-tags" aria-hidden="true"></i><span><strong>Pricing</strong><small>Update prices and variants</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                    @endif
                    @if ($role?->canEditAppearance())
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('website.index', $restaurant->slug) }}"><i class="bi bi-globe2" aria-hidden="true"></i><span><strong>Website content</strong><small>Restaurant profile and pages</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('site.media.index', $restaurant->slug) }}"><i class="bi bi-images" aria-hidden="true"></i><span><strong>Images</strong><small>Manage photos guests see</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('theme-studio.index', $restaurant->slug) }}"><i class="bi bi-palette" aria-hidden="true"></i><span><strong>Theme studio</strong><small>Set the look of your menu</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('workspace.qr-codes.index', $restaurant->slug) }}"><i class="bi bi-qr-code" aria-hidden="true"></i><span><strong>QR codes</strong><small>Create and print menu codes</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('qr-analytics.index', $restaurant->slug) }}"><i class="bi bi-graph-up" aria-hidden="true"></i><span><strong>QR analytics</strong><small>Review visits to your menu</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('restaurant-domains.index', $restaurant->slug) }}"><i class="bi bi-link-45deg" aria-hidden="true"></i><span><strong>Custom domain</strong><small>Connect a restaurant domain</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                    @endif
                    @if ($role?->canManageStaff())
                        <div class="col-12 col-md-6"><a class="workspace-admin-action" href="{{ route('staff.index', $restaurant->slug) }}"><i class="bi bi-people" aria-hidden="true"></i><span><strong>Staff</strong><small>Invite people and manage access</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                    @endif
                </div>
            </x-admin.card>
        </div>
        <div class="col-12 col-xl-5">
            <x-admin.card title="Next steps" description="A short checklist to get your restaurant ready for guests.">
                <ol class="workspace-admin-checklist">
                    <li><span class="workspace-admin-check {{ $restaurant->menus->isNotEmpty() && $restaurant->items->isNotEmpty() ? 'is-complete' : '' }}">{{ $restaurant->menus->isNotEmpty() && $restaurant->items->isNotEmpty() ? '✓' : '1' }}</span><span><strong>Add a menu</strong><small>Arrange categories and dishes.</small></span>@if ($role?->canEditMenu())<a href="{{ route('workspace.catalog.index', $restaurant->slug) }}">Open</a>@endif</li>
                    <li><span class="workspace-admin-check {{ $restaurant->published_at ? 'is-complete' : '' }}">{{ $restaurant->published_at ? '✓' : '2' }}</span><span><strong>Set up restaurant page</strong><small>Add contact details and photos.</small></span>@if ($role?->canEditAppearance())<a href="{{ route('website.index', $restaurant->slug) }}">Open</a>@endif</li>
                    <li><span class="workspace-admin-check {{ $restaurant->published_at ? 'is-complete' : '' }}">{{ $restaurant->published_at ? '✓' : '3' }}</span><span><strong>Publish your menu</strong><small>Review the guest experience.</small></span>@if ($role?->canEditAppearance())<a href="{{ route('theme-studio.index', $restaurant->slug) }}">Review</a>@endif</li>
                </ol>
            </x-admin.card>
        </div>
    </div>
@stop

@push('admin_css')
    <style>
        .workspace-admin-action { display:flex; min-height:5rem; align-items:center; gap:.9rem; padding:1rem; border:1px solid var(--tableleaf-border); border-radius:var(--tableleaf-radius-sm); color:var(--tableleaf-text); text-decoration:none; }
        .workspace-admin-action:hover { border-color:#9bb5a2; background:var(--bs-secondary-bg); color:var(--tableleaf-forest); }
        .workspace-admin-action > i:first-child { color:var(--tableleaf-forest); font-size:1.3rem; }
        .workspace-admin-action > i:last-child { margin-left:auto; color:var(--tableleaf-muted); }
        .workspace-admin-action span, .workspace-admin-checklist li > span:nth-child(2) { display:grid; gap:.2rem; }
        .workspace-admin-action small, .workspace-admin-checklist small { color:var(--tableleaf-muted); font-size:.8125rem; }
        .workspace-admin-checklist { display:grid; gap:0; margin:0; padding:0; list-style:none; }
        .workspace-admin-checklist li { display:flex; align-items:center; gap:.85rem; padding:1rem 0; border-bottom:1px solid var(--tableleaf-border); }
        .workspace-admin-checklist li:last-child { border-bottom:0; }
        .workspace-admin-checklist li a { margin-left:auto; font-weight:600; }
        .workspace-admin-check { display:grid; width:2rem; height:2rem; flex:0 0 2rem; place-items:center; border-radius:50%; background:var(--bs-secondary-bg); color:var(--tableleaf-muted); font-weight:700; }
        .workspace-admin-check.is-complete { background:#e7f4eb; color:var(--tableleaf-forest); }
    </style>
@endpush
