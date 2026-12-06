<x-filament-panels::page class="workspace-overview">
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    @php($role = auth()->user()->restaurantRole($restaurant))

    <div class="workspace-dashboard-shell">
        <x-workspace.sidebar :restaurant="$restaurant" :restaurants="$restaurants" />

        <div class="workspace-dashboard-main">
            @include('filament.workspace-back-link')
            <x-workspace.feedback />

            @if ($restaurants->count() > 1)
                <form class="workspace-restaurant-switcher" method="get" action="{{ route('filament.restaurant.pages.workspace') }}">
                    <label for="overview-restaurant">Restaurant</label>
                    <select id="overview-restaurant" name="restaurant">
                        @foreach ($restaurants as $membership)
                            <option value="{{ $membership->slug }}" @selected($restaurant->is($membership))>{{ $membership->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit">Switch restaurant</button>
                </form>
            @endif

            <x-workspace.page-header
                eyebrow="Restaurant workspace"
                :title="$restaurant->name"
                description="Keep your menu, guest experience, and restaurant details up to date."
            >
                @if ($restaurant->published_at)
                    <a class="workspace-button workspace-button-primary" href="{{ route('menu.show', $restaurant->slug) }}" target="_blank" rel="noopener">View guest menu <span aria-hidden="true">↗</span></a>
                @else
                    <span class="workspace-status workspace-status-draft">Website draft</span>
                @endif
            </x-workspace.page-header>

            <section class="workspace-stat-grid" aria-label="Restaurant overview">
                <x-workspace.stat label="Menus" :value="$restaurant->menus->count()" detail="Organize dishes by service" />
                <x-workspace.stat label="Categories" :value="$restaurant->categories->count()" detail="Browseable menu sections" />
                <x-workspace.stat label="Dishes" :value="$restaurant->items->count()" detail="Items across your menus" />
                <x-workspace.stat
                    label="Website"
                    :value="$restaurant->published_at ? 'Published' : 'Draft'"
                    :detail="$restaurant->published_at ? 'Guests can scan your QR code' : 'Review content before publishing'"
                    :tone="$restaurant->published_at ? 'success' : 'attention'"
                />
            </section>

            <div class="workspace-dashboard-grid">
                <x-workspace.section
                    class="workspace-dashboard-card"
                    title="Manage your restaurant"
                    description="Choose a workspace to continue. Your changes appear on the guest menu when published."
                >
                    <div class="workspace-action-grid">
                        @if ($role?->canEditMenu())
                            <x-workspace.action-link :href="route('workspace.catalog.index', $restaurant->slug)" title="Menus and dishes" description="Edit menus, categories, and dishes" icon="▤" />
                            @if (Route::has('availability.index'))
                                <x-workspace.action-link :href="route('availability.index', $restaurant->slug)" title="Availability" description="Set serving schedules and overrides" icon="◷" />
                            @endif
                        @endif
                        @if ($role?->canEditPrices() && Route::has('workspace.pricing.index'))
                            <x-workspace.action-link :href="route('workspace.pricing.index', $restaurant->slug)" title="Pricing" description="Update prices and variants" icon="₹" />
                        @endif
                        @if ($role?->canEditAppearance())
                            <x-workspace.action-link :href="route('website.index', $restaurant->slug)" title="Website content" description="Update your restaurant profile and pages" icon="⌘" />
                            @if (Route::has('site.media.index'))
                                <x-workspace.action-link :href="route('site.media.index', $restaurant->slug)" title="Images" description="Manage the photos guests see" icon="▧" />
                            @endif
                            <x-workspace.action-link :href="route('theme-studio.index', $restaurant->slug)" title="Theme studio" description="Set the look of your public menu" icon="◐" />
                            <x-workspace.action-link :href="route('workspace.qr-codes.index', $restaurant->slug)" title="QR codes" description="Create and print guest menu codes" icon="▦" />
                            <x-workspace.action-link :href="route('qr-analytics.index', $restaurant->slug)" title="QR analytics" description="Review visits to your menu" icon="⌁" />
                        @endif
                        @if ($role?->canManageStaff())
                            <x-workspace.action-link :href="route('staff.index', $restaurant->slug)" title="Staff" description="Invite people and manage access" icon="♧" />
                        @endif
                    </div>
                </x-workspace.section>

                <x-workspace.section
                    class="workspace-dashboard-next-steps"
                    title="Next steps"
                    description="A short checklist to get your restaurant ready for guests."
                >
                    <ol class="workspace-checklist">
                        <li @class(['is-complete' => $restaurant->categories->isNotEmpty() && $restaurant->items->isNotEmpty()])>
                            <span class="workspace-checklist-marker" aria-hidden="true">{{ $restaurant->categories->isNotEmpty() && $restaurant->items->isNotEmpty() ? '✓' : '1' }}</span>
                            <span><strong>Add a menu</strong><small>Arrange categories and dishes in the menu editor.</small></span>
                            @if ($role?->canEditMenu())<a href="{{ route('workspace.catalog.index', $restaurant->slug) }}">Open</a>@endif
                        </li>
                        <li @class(['is-complete' => $role?->canEditAppearance() && $restaurant->published_at])>
                            <span class="workspace-checklist-marker" aria-hidden="true">{{ $restaurant->published_at ? '✓' : '2' }}</span>
                            <span><strong>Set up your restaurant page</strong><small>Add contact details, photos, and opening hours.</small></span>
                            @if ($role?->canEditAppearance())<a href="{{ route('website.index', $restaurant->slug) }}">Open</a>@endif
                        </li>
                        <li @class(['is-complete' => (bool) $restaurant->published_at])>
                            <span class="workspace-checklist-marker" aria-hidden="true">{{ $restaurant->published_at ? '✓' : '3' }}</span>
                            <span><strong>Publish your menu</strong><small>Share the QR code after your menu is ready.</small></span>
                            @if ($role?->canEditAppearance())<a href="{{ route('theme-studio.index', $restaurant->slug) }}">Review</a>@endif
                        </li>
                    </ol>
                </x-workspace.section>
            </div>
        </div>
    </div>
</x-filament-panels::page>
