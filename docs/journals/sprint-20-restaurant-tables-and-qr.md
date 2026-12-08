# Sprint 20 — Restaurant opt-in, managed tables, and QR entry

## Scope and ownership

- Principal engineer: `/root` — schema integration, QR compatibility, public menu context, review, and release.
- Restaurant feature opt-in: `/root/restaurant_feature_opt_in` — plan-granted feature settings, owner/manager controls, route, navigation, and tests.
- Table management: `/root/restaurant_table_management` — tenant-scoped table CRUD, lifecycle controls, audit events, Blade page, and tests.
- QA: `/root/sprint19_qa` — independent review of expiry behavior, paused-table QR behavior, transaction authorization, public routing, and regressions.
- Starting commit: `839b2f8`.

## Product and implementation decisions

- Restaurants can enable only features granted by their assigned plan snapshot. Feature dependencies remain enforced; table service is unavailable after plan expiry.
- Managed tables use restaurant-scoped names and opaque ULID public keys. Tables are paused instead of deleted, preserving printed QR references.
- Existing table QR labels are migrated into tenant-owned table records, and QR codes retain their printed route key while resolving to the current managed table.
- New table QR codes require table-management entitlement and opt-in, and bind to a restaurant-owned active table. A code for a paused table falls back to the menu. A disabled restaurant feature also leaves the printed code opening the menu without assigning a table.
- Printable table-card labels use the current managed table name, so renaming a table is reflected in future print and download operations.
- Generic menu QR opens the menu. When guest ordering is enabled, the guest must choose an active table before a later order submission. Table context is carried through menu and dish navigation and validated against the restaurant; arbitrary query strings cannot assign a table.
- Verified custom-domain QR redirects retain the opaque table context. Existing table QR appearance can still be edited while the feature is off if its table binding does not change.
- Sprint 20 provides table selection only. Order submission and immutable order snapshots are Sprint 21; kitchen status and guest tracking remain in Sprints 22–23. The first generated document remains a simple order receipt, not a statutory GST invoice.

## Verification and QA handoff

- Focused public-menu, feature-settings, table-management, QR management/print/analytics, and custom-domain suites: 46 tests, 455 assertions passed.
- Full suite against a disposable MySQL 8.4 database: 194 tests, 1,883 assertions passed.
- `vendor/bin/pint --dirty --format agent`: passed.
- `composer validate --strict --no-check-publish`: passed.
- `git diff --check`: passed.
- Independent QA approved with no remaining blockers. QA verified expired-plan enforcement, tenant scoping, QR assignment checks inside the locked transaction, paused QR edit behavior, dish navigation, and custom-domain redirects.
- Disposable MySQL container and volume were removed after verification.

## Remaining work

No Sprint 20 blocker remains. Sprint 21 must implement the transactional guest cart/order submission, immutable order and line snapshots, table/menu/item validation, tracking token storage, repeat-submission protection, and no-cancel behavior before guests can submit actual orders.

## Release

Implementation commits: [`1f13990`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/1f13990) and [`3a3b0e1`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/3a3b0e1). The sprint journal index records this stage as pushed.
