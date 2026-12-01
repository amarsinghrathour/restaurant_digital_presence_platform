<x-filament-panels::page>
    @php($role = auth()->user()->restaurantRole($restaurant))
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    @if ($errors->any())
        <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    @if ($restaurants->count() > 1)
        <form method="get" action="{{ url('/app') }}" class="editor-actions">
            <label>Restaurant <select name="restaurant">
                @foreach ($restaurants as $membership)
                    <option value="{{ $membership->slug }}" @selected($restaurant->is($membership))>{{ $membership->name }}</option>
                @endforeach
            </select></label>
            <x-filament::button type="submit">Switch restaurant</x-filament::button>
        </form>
    @endif
    <x-filament::section :heading="$restaurant->name" :description="$restaurant->published_at ? 'Published' : 'Draft'">
        <div class="editor-actions">
            @if ($restaurant->published_at)
                <x-filament::button tag="a" :href="route('menu.show', $restaurant->slug)">Open public menu</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="route('workspace.qr', $restaurant->slug)">Download QR code</x-filament::button>
            @endif
            @if ($role?->canManageStaff() && Route::has('staff.index'))
                <x-filament::button tag="a" color="gray" :href="route('staff.index', $restaurant->slug)">Manage staff</x-filament::button>
            @endif
            @if ($role?->canEditAppearance())
                <x-filament::button tag="a" color="gray" :href="route('website.index', $restaurant->slug)">Website content</x-filament::button>
                @if (Route::has('site.media.index'))
                    <x-filament::button tag="a" color="gray" :href="route('site.media.index', $restaurant->slug)">Site images</x-filament::button>
                @endif
            @endif
            @if ($role?->canEditMenu())
                <x-filament::button tag="a" color="gray" :href="route('workspace.catalog.index', $restaurant->slug)">Manage menus</x-filament::button>
                @if (Route::has('availability.index'))
                    <x-filament::button tag="a" color="gray" :href="route('availability.index', $restaurant->slug)">Availability schedules</x-filament::button>
                @endif
            @endif
            @if ($role?->canEditPrices() && Route::has('workspace.pricing.index'))
                <x-filament::button tag="a" color="gray" :href="route('workspace.pricing.index', $restaurant->slug)">Pricing and variants</x-filament::button>
            @endif
            <span>{{ $restaurant->categories->count() }} categories · {{ $restaurant->items->count() }} dishes</span>
        </div>
    </x-filament::section>
    <x-filament::section heading="Categories">
        @if ($role?->canEditMenu())
            @foreach ($restaurant->categories as $category)
                <details class="record-list">
                    <summary>{{ $category->name }} @if ($category->menu) · {{ $category->menu->name }} @endif</summary>
                    @include('filament.category-form', ['category' => $category])
                    <form method="post" action="{{ route('workspace.archive-category', [$restaurant->slug, $category->id]) }}">
                        @csrf @method('DELETE')
                        <x-filament::button color="danger" type="submit">Archive category</x-filament::button>
                    </form>
                </details>
            @endforeach
            @include('filament.category-form', ['category' => null])
        @else
            <ul class="record-list">
                @forelse ($restaurant->categories as $category)
                    <li>{{ $category->name }} · {{ $category->enabled ? 'Visible' : 'Hidden' }}</li>
                @empty
                    <li>No categories yet.</li>
                @endforelse
            </ul>
        @endif
    </x-filament::section>
    <x-filament::section heading="Dishes">
        @if ($role?->canEditMenu() && $restaurant->categories->isNotEmpty())
            @include('filament.item-form', ['item' => null])
        @elseif ($restaurant->categories->isEmpty())
            <p>Add a category to place dishes on a menu.</p>
        @endif
        @foreach ($restaurant->items as $item)
            <details class="record-list">
                <summary>{{ $item->name }} · {{ $restaurant->currency }} {{ number_format($item->price_minor / 100, 2) }}</summary>
                @if ($role?->canEditMenu())
                    @if ($restaurant->categories->isNotEmpty())
                        @include('filament.item-form', ['item' => $item])
                    @endif
                    <form action="{{ route('workspace.archive', [$restaurant->slug, $item->id]) }}" method="post">
                        @csrf @method('DELETE')
                        <x-filament::button color="danger" type="submit">Archive dish</x-filament::button>
                    </form>
                @elseif ($role?->canEditPrices())
                    @include('filament.price-form', ['item' => $item])
                @else
                    <p>{{ $item->available ? 'Available' : 'Unavailable' }}</p>
                    @if (filled($item->description))
                        <p>{{ $item->description }}</p>
                    @endif
                @endif
            </details>
        @endforeach
    </x-filament::section>
    @if ($role?->canEditAppearance())
        <x-filament::section heading="Appearance">
            @php($draft = $restaurant->theme_draft ?? [])
            <form method="post" action="{{ route('workspace.theme', $restaurant->slug) }}" class="editor-grid" data-theme-editor data-presets="{{ json_encode($presets) }}">
                @csrf
                <label>Template<select name="preset">
                    @foreach ($presets as $key => $preset)
                        <option value="{{ $key }}" @selected(($draft['preset'] ?? 'modern') === $key)>{{ $preset['label'] }}</option>
                    @endforeach
                </select></label>
                <label>Layout<select name="layout">
                    <option value="grid" @selected(($draft['layout'] ?? 'grid') === 'grid')>Grid</option>
                    <option value="list" @selected(($draft['layout'] ?? 'grid') === 'list')>List</option>
                </select></label>
                <label>Accent color <small>(optional hex override)</small><input name="accent" value="{{ $draft['accent'] ?? '' }}" pattern="#[a-fA-F0-9]{6}" placeholder="#9a3412"></label>
                <label>Restaurant introduction<textarea name="description" maxlength="1000">{{ $draft['description'] ?? $restaurant->description }}</textarea></label>
                <div class="theme-preview editor-wide" data-preview>
                    <strong>{{ $restaurant->name }}</strong>
                    <div data-preview-items>
                        @forelse ($restaurant->items->take(2) as $previewItem)
                            <span>{{ $previewItem->name }}</span>
                        @empty
                            <span>Menu preview</span>
                        @endforelse
                    </div>
                </div>
                <div class="editor-actions editor-wide">
                    <x-filament::button type="submit" name="action" value="draft" color="gray">Save draft</x-filament::button>
                    <x-filament::button type="submit" name="action" value="publish">Publish</x-filament::button>
                </div>
            </form>
            <script src="{{ asset('js/theme-editor.js') }}" defer></script>
        </x-filament::section>
    @endif
</x-filament-panels::page>
