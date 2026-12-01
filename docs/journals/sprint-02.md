# Sprint 2 · Menus, pricing and availability

Started 2026-11-30 from `6ac6d3e`.

| Engineer | Handoff |
| --- | --- |
| Catalog | [Migration, default menu and reusable placements](menu-upgrade.md) |
| Pricing | [Variants, pricing changes and scheduler](menu-pricing.md) |
| Availability | [Weekly, overnight and dated schedule rules](menu-availability.md) |
| Principal | Workspace forms, public resolution, same-instant schedule checks, image visibility, legacy QR compatibility |

The [catalog design](menu-design.md) defines the MySQL upgrade and compatibility contracts. Existing restaurants keep their dish IDs, prices, images and QR keys. The default menu retains `/r/{slug}/menu`. Alternate menus use `/r/{slug}/menus/{menuSlug}`. Category archival hides the category while keeping dishes and their other placements intact.

Menu and pricing managers use the capabilities from Sprint 1. Changing a dish image locks the item row to identify the current image before replacement. Public media requires at least one currently visible placement. Menu, QR and media routes have independent rate budgets.

## Verification

The isolated MySQL upgrade run replays the pre-sprint schema and tests live default and alternate public routes, old QR redirects, scheduling and media. The full suite passed on both MySQL 8.4 and MariaDB 11.8 with 49 tests and 535 assertions on each. Laravel registers scheduled pricing activation every minute.

## Remaining rollout work

Use numeric position controls for menu, category and placement ordering in this sprint. Category photography, multi-image presentation, public filters and drag-and-drop ordering belong with the following public and editor work. Multi-language menus remain after the initial production release. Deploy the scheduler to activate future prices. Independent load and concurrency exercises remain production gates.

## Deployment and frontend decisions

The user selected Hostinger shared hosting. MySQL 8.4 remains the application default and the CI matrix also covers MariaDB 11.8 for the shared-hosting option. The user requested a Laravel-only implementation, so Stage 3 extends Blade and the existing separate Filament views. PHP renders the full guest experience and the shared-hosting deployment requires no Node server.

The [hosted MySQL and MariaDB workflow](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/actions/runs/46483956144) passed on the catalog commit.
