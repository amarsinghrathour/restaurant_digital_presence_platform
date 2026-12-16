@extends('restaurant-site.layout')

@section('body-class', 'public-menu')

@section('content')
@php
    $isPreview = $isPreview ?? false;
    $cover = $theme['header_style'] === 'cover' && $theme['show_images'] ? $siteCover : null;
    $tableQuery = filled($tableKey ?? null) ? '?'.http_build_query(['table_key' => $tableKey]) : '';
    $canPlaceGuestOrder = $guestOrderingEnabled && filled($tableKey) && $menuAvailable && ! $isPreview;
@endphp
<header @class(['menu-header', 'menu-header-with-cover' => $cover])>
    <div class="menu-header-copy">
        <p>{{ $menu?->name ?? 'Our kitchen' }}</p>
        <h1>Dining menu</h1>
        @if (($tableLabel ?? '') !== '')<p class="table-context">{{ $tableLabel }}</p>@endif
        @if ($restaurant->description)<p class="intro">{{ $restaurant->description }}</p>@endif
    </div>
    @if ($cover)
        @include('restaurant-site.image', ['photo' => $cover, 'photoClass' => 'menu-header-photo', 'highPriority' => true])
    @endif
</header>
@if ($guestOrderingEnabled && ! $isPreview)
    <section class="menu-table-picker" aria-label="Choose a table for ordering">
        @if ($requiresTableSelection)
            <div>
                <p class="menu-table-picker-eyebrow">Table service</p>
                <h2>Which table are you at?</h2>
                <p>Choose your table so the menu is ready for table service. If you scanned a table QR code, it is selected automatically.</p>
            </div>
            @if ($activeTables->isNotEmpty())
                <form method="get" action="{{ request()->url() }}" class="menu-table-picker-form">
                    <label for="table-key">Your table</label>
                    <select id="table-key" name="table_key" required>
                        <option value="">Choose a table</option>
                        @foreach ($activeTables as $activeTable)
                            <option value="{{ $activeTable->public_key }}">{{ $activeTable->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit">Continue to menu</button>
                </form>
            @else
                <p class="menu-table-picker-unavailable" role="status">Table ordering is not ready yet. Please ask restaurant staff to set up the tables.</p>
            @endif
        @else
            <div>
                <p class="menu-table-picker-eyebrow">Table service</p>
                <p class="menu-table-picker-current" role="status">Ordering for <strong>{{ $tableLabel }}</strong></p>
            </div>
            @if ($activeTables->count() > 1)
                <details class="menu-table-picker-change">
                    <summary>Change table</summary>
                    <form method="get" action="{{ request()->url() }}" class="menu-table-picker-form">
                        <label for="change-table-key">Your table</label>
                        <select id="change-table-key" name="table_key" required>
                            @foreach ($activeTables as $activeTable)
                                <option value="{{ $activeTable->public_key }}" @selected($activeTable->public_key === $tableKey)>{{ $activeTable->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit">Update table</button>
                    </form>
                </details>
            @endif
        @endif
    </section>
@endif
@if ($menus->count() > 1 || (! $menuAvailable && $menus->isNotEmpty()))
    <nav class="menu-options" aria-label="Available menus">
        @foreach ($menus as $option)
            <a @unless ($isPreview) href="{{ ($option->is_default ? $publicUrl('menu.show', [$restaurant->slug]) : $publicUrl('menu.alternate', [$restaurant->slug, $option->slug])).$tableQuery }}" @endunless
                @if ($option->is($menu)) aria-current="page" @endif>{{ $option->name }}</a>
        @endforeach
    </nav>
@endif
<div @class(['menu-layout', 'menu-layout-preview' => $isPreview])>
<div class="menu-main-column">
@if ($theme['navigation'] !== 'hidden' && $categories->isNotEmpty())
    <nav @class(['category-nav', 'category-nav-tabs' => $theme['navigation'] === 'tabs', 'category-nav-compact' => $theme['navigation'] === 'compact']) aria-label="Menu categories">
        @foreach ($categories as $category)
            <a @class(['category-card', 'category-style-'.$theme['category_style']]) href="#category-{{ $category->id }}">
                <span class="category-card-name">{{ $category->name }}</span>
                @if ($theme['show_descriptions'] && $category->description)
                    <span class="category-card-description">{{ $category->description }}</span>
                @endif
                <span class="category-card-count">{{ $category->placedItems->count() }} {{ \Illuminate\Support\Str::plural('dish', $category->placedItems->count()) }}</span>
            </a>
        @endforeach
    </nav>
@endif
<main class="menu-body">
    @if ($menuAvailable)
        <form class="menu-filters" method="get" @unless ($isPreview) action="{{ $menuUrl }}" @endunless>
            @if (filled($tableKey ?? null))<input type="hidden" name="table_key" value="{{ $tableKey }}">@endif
            <label>Search dishes<input type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="Dish name or ingredient" @disabled($isPreview)></label>
            @if ($theme['show_labels'])
                <label>Food type<select name="food" @disabled($isPreview)>
                    <option value="">All dishes</option>
                    @foreach ($foodTypes as $value => $label)<option value="{{ $value }}" @selected($food === $value)>{{ $label }}</option>@endforeach
                </select></label>
            @endif
            <button type="submit" @disabled($isPreview)>Apply filters</button>
            @if (! $isPreview && ($query !== '' || $food !== ''))<a href="{{ $menuUrl }}{{ $tableQuery }}">Clear filters</a>@endif
        </form>
    @endif
    @forelse ($categories as $category)
        <section id="category-{{ $category->id }}" data-category>
            <h2>{{ $category->name }}</h2>
            @if ($theme['show_descriptions'] && $category->description)<p class="category-intro">{{ $category->description }}</p>@endif
            <div @class(['dish-grid', 'dish-list' => $theme['layout'] === 'list'])>
                @foreach ($category->placedItems as $item)
                    <article @class(['dish', 'dish-style-'.$theme['dish_style']]) data-dish>
                        @if ($theme['show_images'] && $theme['dish_style'] !== 'minimal')
                            @if ($dishImage = $dishImages->get($item->id)?->first())
                                @include('restaurant-site.image', ['photo' => $dishImage])
                            @elseif ($item->image)
                                @include('restaurant-site.image', ['photo' => null, 'legacyPath' => $item->image])
                            @elseif (isset($demoImageUrl) || $item->demo_image_url)
                                <img class="dish-photo" src="{{ $item->demo_image_url ?? $demoImageUrl('dish', $item) }}" alt="{{ $item->name }}" loading="lazy" data-demo-fallback-image>
                            @endif
                        @endif
                        <div class="dish-copy">
                            <div class="dish-head">
                                <h3>
                                    @if ($item->public_id && ! $isPreview)
                                        <a href="{{ $publicUrl('menu.dish', [$restaurant->slug, $item->public_id]).$tableQuery }}">{{ $item->name }}</a>
                                    @else
                                        {{ $item->name }}
                                    @endif
                                </h3>
                                @if ($theme['show_prices'])
                                    <div class="dish-price">@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $item->price_minor, 'discountMinor' => $item->discount_price_minor])</div>
                                @endif
                            </div>
                            @if ($theme['show_labels'] && ($item->food_type || $item->bestseller || $item->dietary_labels))
                                <ul class="dish-labels">
                                    @if ($item->food_type)<li>{{ $foodTypes[$item->food_type] ?? $item->food_type }}</li>@endif
                                    @if ($item->bestseller)<li>Bestseller</li>@endif
                                    @foreach ($item->dietary_labels ?? [] as $label)<li>{{ $label }}</li>@endforeach
                                </ul>
                            @endif
                            @include('restaurant-site.serving-sizes', ['variants' => $item->variants])
                            @if ($canPlaceGuestOrder && $item->variants->isNotEmpty())
                                <label class="guest-order-variant-label" for="order-variant-{{ $item->public_id }}">Choose a serving</label>
                                <select class="guest-order-variant" id="order-variant-{{ $item->public_id }}" data-order-variant required>
                                    <option value="">Choose a serving</option>
                                    @foreach ($item->variants as $variant)
                                        <option value="{{ $variant->id }}" data-variant-name="{{ $variant->name }}" data-price-minor="{{ $variant->discount_price_minor ?? $variant->price_minor }}">{{ $variant->name }} · {{ $restaurant->currency === 'INR' ? '₹' : $restaurant->currency.' ' }}{{ number_format(($variant->discount_price_minor ?? $variant->price_minor) / 100, 2) }}</option>
                                    @endforeach
                                </select>
                            @endif
                            @if ($theme['show_descriptions'] && $item->description)<p>{{ $item->description }}</p>@endif
                            @if ($item->allergens)<p class="dish-meta">Allergens: {{ implode(', ', $item->allergens) }}</p>@endif
                            @if ($item->preparation_minutes)<p class="dish-meta">{{ $item->preparation_minutes }} min preparation</p>@endif
                            @unless ($item->available)<span class="availability">Currently unavailable</span>@endunless
                            @if (! $isPreview && $item->available && $item->public_id)
                                <button class="dish-order-add" type="button" data-order-add data-order-id="{{ $item->public_id }}" data-order-name="{{ $item->name }}" data-order-price-minor="{{ $item->discount_price_minor ?? $item->price_minor }}" data-order-currency="{{ $restaurant->currency }}" hidden>{{ $canPlaceGuestOrder ? 'Add to order' : 'Add to My Order' }}</button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <p>{{ ! $menuAvailable ? 'This menu is currently unavailable.' : (($query !== '' || $food !== '') ? 'No dishes match your filters.' : 'The menu is being updated. Please check back soon.') }}</p>
    @endforelse
</main>
 </div>
 @unless ($isPreview)
    <aside class="menu-order-panel" aria-labelledby="menu-order-title">
        <div class="menu-order-panel-heading"><span aria-hidden="true">✳</span><p>Your table</p></div>
        <h2 id="menu-order-title">{{ $isAppendingOrder ? 'Add to order' : 'My Order' }} <span data-order-count>0</span></h2>
        <p class="menu-order-panel-help">{{ $isAppendingOrder ? 'Send another round to the kitchen for this table.' : ($canPlaceGuestOrder ? 'Review your choices before sending them to the kitchen.' : 'Save your favourites as you browse. Show your list to your waiter when you’re ready.') }}</p>
        <button class="menu-order-show-button" type="button" data-order-open>{{ $canPlaceGuestOrder ? 'Review your order' : 'Show to my waiter' }}</button>
        <p class="order-reminder-empty" data-order-empty>{{ $canPlaceGuestOrder ? 'No dishes added yet. Add dishes to build your order.' : 'No dishes added yet. Add a dish to start your reminder.' }}</p>
        <ul class="order-reminder-list" data-order-list></ul>
        <div class="menu-order-panel-footer"><span data-order-summary>0 dishes</span><button type="button" data-order-clear>Clear list</button></div>
    </aside>
 @endunless
 </div>
@unless ($isPreview)
    <button class="order-reminder-trigger" type="button" data-order-open data-order-trigger hidden>
        {{ $canPlaceGuestOrder ? 'Review order' : 'My Order' }} <span class="order-reminder-count" data-order-count aria-live="polite">0</span>
    </button>
    <dialog class="order-reminder-dialog" data-order-dialog aria-labelledby="order-reminder-title">
        <div class="order-reminder-heading">
            <div>
                <p class="order-reminder-eyebrow">{{ $canPlaceGuestOrder ? 'Table service' : 'Your table reminder' }}</p>
                <h2 id="order-reminder-title">{{ $isAppendingOrder ? 'Add to order' : ($canPlaceGuestOrder ? 'Review your order' : 'My Order') }}</h2>
            </div>
            <button class="order-reminder-close" type="button" data-order-close aria-label="Close order reminder">×</button>
        </div>
        <p class="order-reminder-help">{{ $isAppendingOrder ? 'Choose more dishes for this table. Current prices will be confirmed when they reach the kitchen.' : ($canPlaceGuestOrder ? 'Check the items and quantities below. The restaurant confirms current prices when you submit.' : 'Use this list to remember what you would like and show it to your waiter.') }}</p>
        @if ($canPlaceGuestOrder)
            <form class="guest-order-submit" method="post" action="{{ $isAppendingOrder ? $publicUrl('guest-orders.append-items', ['requestToken' => $appendOrderToken]) : $publicUrl('guest-orders.store', [$restaurant->slug]) }}" data-guest-order-form data-order-error="{{ $errors->any() ? 'true' : 'false' }}" data-order-storage-key="tableleaf-order-{{ $restaurant->slug }}-{{ $tableKey }}-{{ $menu->id }}">
                @csrf
                <input type="hidden" name="table_key" value="{{ $tableKey }}">
                <input type="hidden" name="menu_id" value="{{ $menu->id }}">
                @if ($isAppendingOrder)
                    <input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">
                @else
                    <input type="hidden" name="request_token" value="{{ old('request_token', $requestToken) }}">
                @endif
                <div data-order-inputs></div>
                @unless ($isAppendingOrder)
                    <div class="form-group mt-3">
                        <label class="form-label" for="customer-phone-e164">WhatsApp number <span class="text-muted">(optional)</span></label>
                        <input class="form-control" id="customer-phone-e164" name="customer_phone_e164" type="tel" inputmode="tel" autocomplete="tel" placeholder="+919876543210" value="{{ old('customer_phone_e164') }}" pattern="\+[1-9][0-9]{7,14}">
                        <div class="form-check mt-2">
                            <input class="form-check-input" id="whatsapp-order-updates-opt-in" name="whatsapp_order_updates_opt_in" type="checkbox" value="1" @checked(old('whatsapp_order_updates_opt_in'))>
                            <label class="form-check-label" for="whatsapp-order-updates-opt-in">Send me order and preparation updates on WhatsApp from {{ $restaurant->name }}. I confirm this is my number and can opt out at any time.</label>
                        </div>
                    </div>
                @endunless
                @foreach ($errors->all() as $error)
                    <p class="guest-order-error" role="alert">{{ $error }}</p>
                @endforeach
                <p class="guest-order-feedback" data-order-feedback role="status" hidden></p>
                <button class="menu-order-show-button guest-order-submit-button" type="submit" data-order-submit disabled>{{ $isAppendingOrder ? 'Send additional items to kitchen' : 'Place order' }}</button>
            </form>
            <noscript><p class="guest-order-feedback">Turn on JavaScript to add dishes to your order.</p></noscript>
        @endif
        <p class="order-reminder-empty" data-order-empty>{{ $canPlaceGuestOrder ? 'No dishes added yet. Add dishes from the menu to build your order.' : 'No dishes added yet. Add dishes from the menu to build your reminder.' }}</p>
        <ul class="order-reminder-list" data-order-list></ul>
        <div class="order-reminder-footer"><span data-order-summary>0 dishes</span><button type="button" data-order-clear>Clear list</button></div>
    </dialog>
    <script src="{{ asset('js/menu-order-reminder.js') }}" defer></script>
@endunless
@endsection
