# Sprint 26 — Demo restaurant all-feature plan and QA walkthrough

## Scope and acceptance

Prepare `tableleaf-demo` to exercise every restaurant service feature and walk customer and restaurant flows against MySQL.

- The demo receives an active, immutable plan snapshot with all five features granted: table management, guest ordering, kitchen display, customer order tracking, and order receipts.
- Restaurant preferences opt in to each granted feature.
- The demo's table QR resolves to the published menu with the active table key.
- The demo seeding command is repeatable and restricted to local/testing environments.
- QA records issues, implementation fixes them, and an independent review plus the MySQL suite passes before release.

## Owners and stages

- Principal engineer `/root`: staged plan, live local DB integration, migration review, MySQL verification, journal, and release.
- Demo setup engineer `/root/demo_premium_impl`: local-only premium assignment and linked table QR seeders, with regression coverage.
- Customer journey QA `/root/demo_customer_audit`: public menu, table selection, order, tracking, and receipt review.
- Restaurant journey QA `/root/demo_restaurant_audit`: plan gates, table/kitchen/receipt setup, and demo QR review.
- Independent QA disposition `/root/demo_customer_audit`: final code review and test-evidence review.

## Findings and decisions

1. The demo content seeder did not assign premium entitlements or enable restaurant preferences. The plan gate requires both the immutable plan snapshot and restaurant opt-in.
2. The demo table QR had only a label and no linked `RestaurantTable`, so it could not carry a `table_key` into ordering after table management was enabled.
3. Initial MySQL regression exposed a plan term of 36,500 days exceeding the platform's 3,650-day limit and MySQL `TIMESTAMP` support. The demo plan now uses the supported 3,650-day maximum.
4. The new `DemoRestaurantPremiumSeeder` composes the website and QR seeders, creates/updates the local-only `Tableleaf Demo Premium` plan, assigns a fresh immutable snapshot, opts in to all features, and provides unlimited capacity.
5. The real local `tableleaf` database had 12 pending, additive feature migrations. Their `up()` operations were reviewed; migrations preserve existing catalog/order data and backfill legacy table QR labels into linked tables. They were applied before seeding the requested local demo assignment.

## Implementation handoff

- `database/seeders/DemoRestaurantPremiumSeeder.php`: one-command local/test demo provisioning.
- `database/seeders/DemoRestaurantQrSeeder.php`: create/reuse active Patio 4 and link the demo table QR.
- `tests/Feature/DemoRestaurantMenuTest.php`: repeatability, all five grants/preferences, active plan term, active table, and resolver `table_key` regression.
- Local setup command: `php artisan db:seed --class=DemoRestaurantPremiumSeeder --no-interaction` (the default `APP_ENV` is `local`).

The demo premium plan is never created in production because the seeder aborts outside `local` and `testing` environments. No login credentials or default password were added.

## QA and verification

- Customer journey review: **41 tests / 495 assertions passed** across public pages, menu/table selection, order submission/idempotency, tracking, tax snapshots, and PDF/PNG/SVG receipts. No customer-flow defect found in covered behavior.
- Restaurant audit found the unlinked table QR and missing demo feature setup; both were corrected and covered by the new regression test.
- Focused MySQL 8.4.11 suite after the fix: **27 tests / 310 assertions passed**.
- Full MySQL 8.4.11 suite, rerun serially: **228 tests / 2,285 assertions passed**.
- An overlapping full-suite/QA run against the shared test schema failed from migration table races; that run was discarded. The serial rerun above is the release evidence.
- Live local HTTP walkthrough: `/r/tableleaf-demo`, `/r/tableleaf-demo/menu`, and `/r/tableleaf-demo/about` returned 200. The Patio 4 QR returned 302 to `/r/tableleaf-demo/menu?table_key=…`, and following the redirect returned 200. The rendered menu identified Patio 4 and included the guest order form.
- Local MySQL verification: assigned plan slug is `tableleaf-demo-premium`; all five service gates are active; the plan term is future dated; the QR links to an active table.
- `vendor/bin/pint --dirty --format agent` passed.
- Independent QA reviewed the implementation and confirmed environment guard, idempotency, all five gates, and table QR resolution.

## Remaining handoff

The local demo currently has no restaurant team members. Authenticated restaurant behavior is covered by feature tests, but a live signed-in browser walkthrough of the demo workspace could not be performed without a demo owner account. No default or guessable account was created. The public demo page and customer QR entry were checked over local HTTP; this work did not perform a pixel-level browser screenshot review.

### Follow-up: existing test restaurant

- Read-only local DB inspection found `QA Restaurant` (`qa-restaurant`) with one verified owner account, a password hash, Starter plan, and no published public site. Member email and password were not inspected or changed.
- Its public menu is unpublished by design, so customer testing remains on `tableleaf-demo`.
- Independent QA confirmed the existing feature tests use isolated test users and cover the restaurant workspace, service opt-ins, tables, QR codes, ordering, kitchen status, receipts, and receipt settings without using the stored account.
- Focused MySQL 8.4.11 authenticated restaurant/customer suite: **68 tests / 710 assertions passed**, including panel login state and workspace navigation.
- No application defect was found. The in-app browser was opened at the QA workspace, but this tool session could not inspect its authenticated DOM. The owner password was not read or reset; automated workspace checks use isolated `actingAs` fixtures.
- At the user's request, `qa-restaurant` was assigned the active `tableleaf-demo-premium` snapshot and all five restaurant opt-ins. The local transaction recorded `restaurant.plan_assigned` with `assigned_via=codex_local_qa` and a null actor because no platform-admin session was available; no account credentials were read or changed.
- The test tenant remains unpublished and its empty catalog, tables, QR codes, and orders were left unchanged. The user can inspect the enabled service preferences in the already-open authenticated workspace; public ordering remains exercised on `tableleaf-demo`.

Implementation commit: [`b8fb3d2`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/b8fb3d2), pushed to `main`.
