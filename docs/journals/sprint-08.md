# Sprint 8 · Admin experience and brand

## Scope and contributors

- Implemented by the workspace navigation, media preview, branding, and MFA configuration workstreams; principal review and release integration by the lead engineer.
- QA review completed by the sprint QA agent. No blocking findings.
- Started from `f22cf35`.

## Branding and administrator MFA

- Generated a transparent Tableleaf mark and a branded administrator login illustration. The same identity appears on the platform administrator and restaurant Filament panels.
- Added login branding hooks and shared logo presentation using Filament 5.12 APIs.
- Made platform administrator MFA configurable through `PLATFORM_MFA_REQUIRED`. The local `.env.example` keeps it disabled to support the owner's local workflow. The Hostinger production runbook requires `PLATFORM_MFA_REQUIRED=true` and platform-admin enrollment before client review or public launch.
- No database migration or runtime dependency was added.

## Image previews

- The dedicated website image manager previews selected image files and shows their filename and size before upload.
- Dish image editing previews the current authorized image and a newly selected replacement, with unpublished state communicated in the editor.

## Navigation and page return paths

### Behavior

- Added role-aware navigation to Filament's restaurant-panel sidebar and a shared Blade sidebar for standalone restaurant administration screens.
- Links use the selected restaurant context. The Filament Overview item keeps `?restaurant={slug}`; feature links use that restaurant's slug in their route.
- Visibility follows `RestaurantRole` capabilities: menu editors see menu and availability links; pricing managers see pricing; owners and managers see website, image, theme, domain, QR, and analytics links; owners and managers see staff management. Route authorization remains enforced by the existing controllers.
- Standalone pages have a labeled return link to their logical parent, with Overview as the fallback. The Overview page returns to the Tableleaf home page. No link depends on browser history, so a direct page entry has a valid destination.
- The standalone sidebar collapses into a horizontal navigation row on smaller screens and keeps keyboard focus indicators. Public restaurant and guest menu navigation remains separate.
- The QR scan route was not changed; it continues resolving the QR key to its restaurant menu destination.

### Files

- `app/Filament/Pages/Workspace.php`
- `app/Providers/Filament/RestaurantPanelProvider.php`
- `public/css/workspace.css`
- `resources/views/filament/workspace-navigation.blade.php`
- `resources/views/filament/workspace-back-link.blade.php`
- `resources/views/filament/workspace.blade.php`
- `resources/views/filament/catalog.blade.php`
- `resources/views/availability/index.blade.php`
- `resources/views/availability/show.blade.php`
- `resources/views/pricing/index.blade.php`
- `resources/views/qr-analytics/index.blade.php`
- `resources/views/qr-codes/index.blade.php`
- `resources/views/qr-codes/editor.blade.php`
- `resources/views/qr-print/card.blade.php`
- `resources/views/restaurant-domains/index.blade.php`
- `resources/views/staff/index.blade.php`
- `resources/views/theme-studio/index.blade.php`
- `resources/views/theme-studio/preview-errors.blade.php`
- `resources/views/website-admin/index.blade.php`
- `tests/Feature/RestaurantWorkspaceNavigationTest.php`

The dedicated website image-management view includes the shared sidebar and back-link partials alongside the preview workflow.

### Verification

- Confirmed installed Filament version `5.12.3` and used its `Panel::navigationGroups()`, `Panel::navigationItems()`, and `NavigationItem` APIs.
- `vendor/bin/pint --dirty --format agent` passed; it formatted the restaurant panel provider.
- `php artisan test --compact tests/Feature/RestaurantWorkspaceNavigationTest.php` passed: 3 tests, 26 assertions. Coverage includes role-specific link visibility, current restaurant routing, restaurant selection, and nested-page return path.
- Focused QA suite passed: 23 tests, 267 assertions across branding, platform authentication, workspace navigation, image management, restaurant flow, and QR management.
- Platform MFA-required mode passed separately: 5 tests, 23 assertions (`PLATFORM_MFA_REQUIRED=true`). Optional local mode was covered by the focused suite.
- `node --check public/js/image-preview.js` and `git diff --check` passed.
- QR behavior was verified: scanning a restaurant QR redirects to its public restaurant menu. The guest menu remains server-rendered in Laravel Blade.
- Local MySQL migration state was verified: all migrations are applied. Platform and restaurant login pages and the public menu returned HTTP 200 from the running Laravel server.
- The full PHPUnit suite uses in-memory SQLite as configured in `phpunit.xml`; MySQL connection and migration readiness were checked separately.

## Release status

- Hostinger shared hosting remains the production target; payments remain disabled while plans and limits are implemented.
- Sprint implementation was pushed to `main` as [`357ee34`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/357ee34fdba124d4bfe941f7708d00eb3d902a03).
- GitHub Actions status could not be queried from this session because `gh` could not connect to `api.github.com`.
- No secrets or `.env` values belong in this journal. Local MFA override is ignored and is not committed.
