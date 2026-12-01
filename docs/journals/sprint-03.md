# Sprint 3 · Public restaurant website

Started 2026-12-01 from `63139b1`.

| Engineer | Handoff |
| --- | --- |
| Profile | [Profile and page editor](public-profile.md) |
| Media | [Private optimized restaurant images](public-media.md) |
| Pages | [Shared Blade layout, SEO, sitemap and public pages](public-pages.md) |
| Principal | Stable public dish IDs, server-side menu filters, asset integration, release tests and mobile browser verification |

## Decisions

- Keep platform admin, restaurant admin and public guests in one Laravel application, with separate Filament and Blade views. Hostinger runs PHP without a frontend server.
- Preserve the default menu, alternate menu, QR and legacy image routes. The restaurant root now renders a branded homepage. Dish detail URLs use backfilled ULIDs and require a currently visible placement.
- Normalize restaurant media to WebP, keep it in private storage and authorize every public file against publication and entity visibility. Existing dish image paths remain usable.
- Use the configured application origin for canonical URLs and XML sitemaps. Guest filters use standard server-rendered HTML forms.

## Verification

The 390px mobile preview covered the branded home page, featured dish, menu navigation, keyboard submission of filtering, and dish detail. The dish page had no horizontal overflow. Hostinger GD/WebP support, production Core Web Vitals, and a physical phone scan remain staging checks.

All 64 tests and 707 assertions passed on disposable MySQL 8.4 and MariaDB 11.8 databases. Route caching, Pint and whitespace checks passed.
