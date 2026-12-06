# Sprint 10 · Shared workspace components and navigation

## Scope and contributors

- Principal engineer integrated the workspace shell, dashboard, shared components, design tokens, role-aware navigation, and route-level browser review.
- Junior engineer task `menu_availability_components` refactored availability, pricing, catalog, and Filament catalog views.
- Junior engineer task `website_theme_components` refactored theme studio, website settings, and image manager views.
- Junior engineer task `qr_team_components` refactored QR, analytics, domains, staff, and printable QR views.
- QA task `qa_ui_review` reviewed the combined view diff and found three old dashboard assertions in `RestaurantAuthorizationTest`; those assertions were updated to verify the new dashboard and role-scoped links.
- Started from `ffb842d`.

## Shared workspace UI

- Added shared Blade components for the sidebar, page headers, sections, stats, action links, and feedback. Standalone restaurant tools and the Filament dashboard now use the same component contract.
- Centralized all restaurant workspace navigation in one sidebar component, with role-aware entries, active route state, restaurant selection, branding, sign-out, and a keyboard accessible collapse control. The previous sidebar include now delegates to that component.
- Replaced inline category and dish forms on `/app` with a restaurant overview, stats, role-aware action links, and a setup checklist. The dedicated catalog remains the editing page.
- Added shared color, typography, spacing, width, border, and radius tokens; consistent page headers and cards; responsive layouts; focus styling; and table overflow behavior.
- Kept the Filament top bar and its user menu. Its duplicate navigation collapse control is hidden because the shared restaurant sidebar owns that interaction.
- Fixed catalog and pricing index back links to return to the overview instead of linking to themselves.

## Reference and decisions

- Reviewed the user's older `msart` Laravel project. Its Blade layout and include pattern and Sass variables reinforced the use of shared Blade components and design tokens. Its legacy AdminLTE styling was not carried forward.
- No database schema or dependency changes.

## Verification

- Full PHPUnit suite passed: 122 tests, 1,334 assertions.
- `vendor/bin/pint --dirty --format agent`, `node --check public/js/workspace-sidebar.js`, and `git diff --check` passed.
- Browser review verified all 11 restaurant sidebar destinations, one shared sidebar per route, route headings, and non-self back links. The overview and pricing pages were visually reviewed. The 390px mobile layout was reviewed; collapsing and reopening the sidebar worked.
- Focused QA suites from the delegated view owners passed: availability/pricing/catalog (18 tests, 210 assertions); website/theme/media (18 tests, 215 assertions); QR/domain/staff/print/analytics (29 tests, 362 assertions).

## Release status

- Implementation pushed to `main` as [`7614591`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/7614591). GitHub Actions status has not been checked.
