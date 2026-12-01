# Sprint 3 · Public Blade pages and SEO

The public restaurant experience remains inside Laravel. `PublicRestaurantSiteController` renders the homepage and enabled information pages with the same Blade layout as menus and dish details. Server-rendered navigation, metadata, featured dishes, opening status and sitemap work without JavaScript.

| Contract | Implementation |
| --- | --- |
| Public routes | `site.home` at `/r/{slug}`, `site.page` at `/r/{slug}/{type}`, `site.sitemap` at `/r/{slug}/sitemap.xml` |
| Visibility | A restaurant requires a publication timestamp. Information pages require the allowlisted page type and an enabled row owned by that restaurant. |
| Layout | `restaurant-site.layout` uses the published theme and site profile. Use `@section('content')`, optional `@section('body-class')`, and `@push('head')` or `@push('scripts')` for page-specific assets. |
| Metadata | `PublicRestaurantSite::viewData()` builds title, description, canonical URL, Open Graph fields and escaped Restaurant JSON-LD. Canonical URLs use the configured application origin. |
| Home and gallery | The homepage uses uploaded branding and contact details, with featured dishes limited to available placements. The gallery renders optimized assets only from its own restaurant. |
| Sitemap | Lists the homepage, default menu, enabled alternate menus and enabled information pages. |

The current opening status uses weekly profile hours in the restaurant’s time zone and carries overnight openings into the next day. Menu and category scheduling separately controls guest access to menu items and images. Both share the persisted restaurant time zone.

## Verification

`php artisan test --filter=PublicRestaurantSiteTest` passed with four tests and 38 assertions locally. Coverage includes scope and publication, ordered navigation, benign rendering of HTML-like text, canonical URLs using the configured origin, valid JSON-LD and XML, and featured items with local overnight opening status. The shared-hosting verification still needs a real published URL and uploaded assets from the deployment environment.
