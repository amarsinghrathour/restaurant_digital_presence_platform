# Sprint journal: AdminLTE Blade consolidation

**Status:** Implementation and QA complete; pushed to `origin/main`  
**Lead:** Principal engineer (root agent)  
**Goal:** Replace the inconsistent authenticated admin interfaces with one responsive Laravel AdminLTE Blade shell while preserving Laravel/MySQL behavior and avoiding a separate frontend runtime.

**Code commit:** `f506306` (`feat: consolidate admin UI on Blade AdminLTE`)
**Journal completion commit:** `63cff10` (`docs: record AdminLTE sprint verification`)

## Follow-up: sidebar icons and branded footer

**Status:** Complete; pushed with the sidebar icon and footer refinement

- Replaced unavailable Font Awesome sidebar classes with AdminLTE's configured Bootstrap Icons for restaurant and platform navigation.
- Added a shared Tableleaf footer with the brand mark, “Good menus make room for good moments.”, a current-year copyright, and a responsive stacked layout on narrow screens.
- Browser review on the restaurant pricing page confirmed visible sidebar glyphs and footer text including `© 2026`; footer styles are shared across the restaurant and platform Blade shell.
- Independent route/render probes passed (2 tests, 14 assertions): tenant and platform HTML contain the expected icon classes and shared footer; AdminLTE icon alignment and the mobile stacked footer CSS were confirmed. The QA agent had no authenticated browser session, so platform screenshot review remains open.
- Verification: Pint passed; full suite passed (129 tests, 1,360 assertions); Blade cache/clear and `git diff --check` passed.
- Asset note: Bootstrap Icons resolve through the configured jsDelivr fallback because this checkout does not include the local icon font package; offline icon availability remains a separate deployment asset task.

## Sprint contract

- Blade views extend `resources/views/layouts/admin.blade.php`.
- Shared page header, card, feedback, and back-link components live under `resources/views/components/admin/`.
- AdminLTE v4 is integrated through `jeroennoten/laravel-adminlte` 4.1.0, compatible with this Laravel 13 app. Filament remains only for authentication/MFA until auth screens are deliberately migrated.
- App runs on PHP/Laravel; frontend runtime/build is not required. AdminLTE's optional third-party assets currently use documented CDN fallback; Google Fonts are disabled. A self-hosted asset pass remains a production deployment requirement if the Hostinger site must run without those CDNs.
- Public restaurant-facing menu/site templates remain separate from authenticated admin UI.
- Keep middleware, authorization, form methods, validation, and route behavior intact during view conversions.

## Work and handoffs

| Slice | Owner | Scope | Status / evidence |
|---|---|---|---|
| Shared shell and design tokens | Lead | AdminLTE config, shell, shared components, CSS, dynamic role-aware sidebar | Complete; Blade cache and browser overview checks passed |
| Restaurant overview | Lead | Replace routed `/app` Filament content page with Laravel controller and Blade view | Complete; `/app?restaurant=qa-restaurant` renders the new shell and role-aware links |
| Availability and pricing | Junior engineer | `resources/views/availability/**`, `resources/views/pricing/**` | Complete; view cache and 11-route browser traversal passed |
| Website, theme, media, domains, staff | Junior engineer | Assigned Blade admin views | Complete; route traversal, theme preview, and responsive visual review passed |
| QR analytics, QR codes, print | Junior engineer | QR admin and print pages | Complete; route traversal, print-card view, and PDF download passed |
| Superadmin content | Junior engineer | Restaurant onboarding and plan management pages/routes | Complete; HTTP feature tests cover roles, plan limits, assignments, and audit |
| Catalog | Follow-up | Remaining tenant catalog editor | Complete; shared menu form retained and route renders through the shared shell |
| Login state and errors | Lead + QA | Same-guard login redirects, visible bad-credential errors, and guard isolation | Complete; six focused QA tests pass |
| Independent QA | QA engineer | Route access, navigation, responsive UI, forms/previews/print, auth regressions | Complete; full suite and focused auth rerun passed |

## Decisions and risks

- AdminLTE 4 is the maintained package line matching Laravel 13; the older `msart` project used a hand-built AdminLTE 3 Blade layout, useful as a reuse pattern but not copied wholesale.
- The shared sidebar is populated from the active guard and restaurant role. The platform namespace and restaurant namespace remain separate (`/platform`, `/app`).
- Login screens remain Blade-rendered Filament pages, customized with one `PanelLogin` subclass. Authenticated restaurant users return to their first restaurant URL; platform users return to `/platform`; invalid credentials render Filament's visible generic validation message. Both guards remain separate.
- Deployment on Hostinger shared hosting still needs verification for PHP extensions, writable storage/cache, cron/queue expectations, and asset/CDN policy before calling the whole product production-ready.

## Verification log

- `php artisan test --compact`: passed, 129 tests and 1,360 assertions.
- `php artisan test --compact --filter=PanelLoginStateTest`: passed, 6 tests and 26 assertions; existing user with wrong password displays the generic credentials error, same-guard login redirects correctly, and cross-guard requests stay isolated.
- `php artisan view:cache` then `php artisan view:clear`: passed.
- `php artisan route:list --path=app` and `--path=platform`: passed; 65 tenant routes and 7 platform routes, including separate login URLs.
- `vendor/bin/pint --dirty --format agent`, PHP lint across app/routes/config/bootstrap, and `git diff --check`: passed.
- `php artisan adminlte:status`: core assets/translations installed; config mismatch is expected because it is branded/customized. Optional vendor assets are not installed; AdminLTE uses its CDN fallback for those assets. Google Fonts CDN is disabled.
- Browser traversed all 11 restaurant sidebar destinations. Each loaded the shared shell and detail pages had a working back link. Narrow viewport had no horizontal overflow; sidebar collapse worked. Theme preview refreshed, QR card rendered, PDF downloaded, platform login path displayed, and an authenticated visit to `/app/login` returned to `/app?restaurant=qa-restaurant`.
- Platform content routes and their onboarding/plans/authorization flows passed feature tests. No platform-authenticated browser session was available for screenshot review; the platform page visuals still warrant a signed-in manual pass.

## Next steps

1. Commit and push this finished UI/login stage; record the resulting commit here.
2. Before production, validate Hostinger's PHP extensions, writable storage/cache, cron/queue expectations, and decide whether to self-host AdminLTE's optional vendor assets.
3. Complete a signed-in visual review of the platform restaurants and plans pages when a platform browser session is available.
