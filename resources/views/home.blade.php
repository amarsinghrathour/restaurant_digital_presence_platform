@php
    $restaurantUser = auth()->guard('web')->user();
    $hasRestaurantWorkspace = $restaurantUser?->restaurants()->exists() ?? false;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Build a branded restaurant website, manage your menu and share it with a table-ready QR code using Tableleaf.">
    <meta name="theme-color" content="#fbf9f4">
    <title>Tableleaf — Your restaurant’s digital identity</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@500&family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/saas-landing.css') }}">
</head>
<body class="saas-landing">
<a class="saas-skip-link" href="#main-content">Skip to content</a>
<div class="saas-page">
    <header class="saas-header">
        <div class="saas-container saas-header-inner">
            <a class="saas-brand" href="{{ route('home') }}" aria-label="Tableleaf home">
                <span class="saas-brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M19.3 4.7c-6.5-.4-11.8 1.1-14.1 4.9-1.8 3 .1 6.4 3.5 6.5 4.7.2 8.3-4.6 10.6-11.4Z" fill="currentColor"/>
                        <path d="M5.5 19.2c2.6-4.7 6.4-8.2 11.1-10.6" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.6"/>
                    </svg>
                </span>
                <span>Tableleaf</span>
            </a>

            <nav class="saas-navigation" aria-label="Account navigation">
                @if ($hasRestaurantWorkspace)
                    <a class="saas-button saas-button-small saas-restaurant-link" href="{{ route('workspace.overview') }}"><span class="saas-desktop-label">Open workspace</span><span class="saas-mobile-label">Workspace</span></a>
                @else
                    <a class="saas-button saas-button-small saas-restaurant-link" href="{{ route('filament.restaurant.auth.login') }}"><span class="saas-desktop-label">Restaurant sign in</span><span class="saas-mobile-label">Sign in</span></a>
                @endif
                @if (! $hasRestaurantWorkspace && config('platform.public_registration_enabled'))
                    <a class="saas-button saas-button-small" href="{{ route('restaurant.registration.create') }}">Start free</a>
                @endif
            </nav>
        </div>
    </header>

    <main id="main-content" class="saas-container saas-main">
        <section class="saas-hero" aria-labelledby="saas-hero-title">
            <div class="saas-hero-copy">
                <p class="saas-eyebrow">Restaurant websites · QR menus · Table service</p>
                <h1 id="saas-hero-title">Your restaurant’s QR identity, live in minutes.</h1>
                <p class="saas-hero-description">Bring your menu, restaurant story and table QR codes together in a polished online home guests can open on any phone.</p>

                @if ($hasRestaurantWorkspace)
                    <div class="saas-registration-closed">
                        <a class="saas-button saas-claim-button" href="{{ route('workspace.overview') }}">Open workspace</a>
                        <p>You’re signed in. Continue to your restaurant workspace.</p>
                    </div>
                @elseif (config('platform.public_registration_enabled'))
                    <form class="saas-claim-form" method="get" action="{{ route('restaurant.registration.create') }}">
                        <label class="saas-claim-field" for="restaurant-slug">
                            <span class="saas-claim-prefix" aria-hidden="true">tableleaf.co/r/</span>
                            <span class="saas-visually-hidden">Choose your restaurant menu URL</span>
                            <input id="restaurant-slug" name="slug" type="text" placeholder="your-restaurant" maxlength="100"
                                pattern="[a-z0-9]+(?:-[a-z0-9]+)*" autocomplete="off" autocapitalize="none" spellcheck="false" required>
                        </label>
                        <button class="saas-button saas-claim-button" type="submit">Claim &amp; register</button>
                    </form>
                @else
                    <div class="saas-registration-closed">
                        <a class="saas-button saas-claim-button" href="{{ route('filament.restaurant.auth.login') }}">Restaurant sign in</a>
                        <p>New restaurant registration is currently by invitation. Sign in to open your existing workspace.</p>
                    </div>
                @endif

                @if (! $hasRestaurantWorkspace)
                    <div class="saas-hero-links">
                        <a href="{{ route('filament.restaurant.auth.login') }}">Open existing workspace</a>
                        <span class="saas-link-separator" aria-hidden="true">·</span>
                        @if (config('platform.public_registration_enabled'))
                            <span>Start with the Starter plan · No payment setup required</span>
                        @else
                            <span>Invitation-only pilot · Restaurant sign-in is open</span>
                        @endif
                    </div>
                @endif
            </div>

            <div class="saas-showcase" aria-label="Restaurant storefront examples">
                <article class="saas-showcase-card">
                    <img src="{{ asset('images/demo/dish-tandoori-lamb.jpg') }}" alt="Tandoori lamb chops from the Modern Indian sample menu" width="1254" height="1254" fetchpriority="high">
                    <div class="saas-showcase-copy">
                        <span class="saas-showcase-kicker">Theme 01 · Modern Indian</span>
                        <h2>Zayka Studio</h2>
                        <p>Bold dish photography and clear course navigation.</p>
                    </div>
                </article>

                <article class="saas-showcase-card">
                    <img src="{{ asset('images/demo/tableleaf-demo-food.png') }}" alt="A sample spread of Indian restaurant dishes" width="1536" height="1024" loading="lazy">
                    <div class="saas-showcase-copy">
                        <span class="saas-showcase-kicker saas-showcase-kicker-copper">Theme 02 · Garden bistro</span>
                        <h2>The Green Room</h2>
                        <p>Editorial menu rows with familiar rupee pricing.</p>
                    </div>
                </article>
            </div>
        </section>

        <section class="saas-steps" aria-label="How Tableleaf works">
            <article class="saas-step">
                <span class="saas-step-number">Step 01</span>
                <h2>Set up your restaurant</h2>
                <p>Choose a menu link, add your details and shape your storefront.</p>
            </article>
            <article class="saas-step">
                <span class="saas-step-number">Step 02</span>
                <h2>Build your menu</h2>
                <p>Organize dishes, prices and availability in your workspace.</p>
            </article>
            <article class="saas-step">
                <span class="saas-step-number">Step 03</span>
                <h2>Share your QR code</h2>
                <p>Print table codes and let guests open your menu in a scan.</p>
            </article>
        </section>
    </main>

    <footer class="saas-footer">
        <div class="saas-container saas-footer-inner">
            <div class="saas-footer-branding">
                <a href="{{ route('home') }}">Tableleaf</a>
                <p>Restaurant identity and QR menu platform</p>
                <small>© {{ now()->year }} Tableleaf. Made for memorable meals.</small>
            </div>
            <nav class="saas-footer-links" aria-label="Footer navigation">
                @if ($hasRestaurantWorkspace)
                    <a href="{{ route('workspace.overview') }}">Open workspace</a>
                @else
                    <a href="{{ route('filament.restaurant.auth.login') }}">Restaurant sign in</a>
                @endif
                @if (! $hasRestaurantWorkspace && config('platform.public_registration_enabled'))
                    <a href="{{ route('restaurant.registration.create') }}">Register a restaurant</a>
                @endif
            </nav>
        </div>
    </footer>
</div>
</body>
</html>
