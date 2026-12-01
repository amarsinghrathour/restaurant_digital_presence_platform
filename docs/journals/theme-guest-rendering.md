# Sprint 4 guest theme rendering

All restaurant guest surfaces use the Blade layout in `resources/views/restaurant-site/layout.blade.php`. Menu, dish, homepage, and content pages share the resolved palette, local font stacks, and corner treatments. Menus use list or grid layout and sticky tabs, compact category navigation, or no category navigation. The cover header uses existing restaurant media. No frontend build or external font service is required.

Presentation flags remove their corresponding markup. Prices can be hidden while serving sizes remain visible. Toggling dietary labels does not hide allergen information or sold-out status. Images receive dimensions, appropriate loading hints, and saved alternative text. The cover-style call to action uses the foreground color chosen by the theme contrast calculation.

The theme studio renders the same menu templates in an authorized preview. Preview images use the protected image endpoints, outbound actions are disabled, and the document omits canonical, Open Graph, and structured metadata. Preview is marked `noindex` and never changes which theme is served to guests.

## Verification

Run `php artisan test --filter='GuestThemeRenderingTest|PublicRestaurantSiteTest|PublicDishTest'` to check legacy rendering, guest-wide theme flags, safe dish metadata, compact preview and private image URLs, plus the existing SSR navigation and dish checks.
