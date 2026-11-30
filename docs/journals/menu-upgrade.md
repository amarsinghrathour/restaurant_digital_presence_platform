# Stage 2 upgrade and compatibility journal

This is an implementation and verification design. Stage 1 adds per-restaurant roles and retains the original menu, category, dish and QR contracts. Use the [menu and pricing sprint design](menu-design.md) and [restaurant role matrix](identity-roles.md) alongside this checklist.

## Implementation sequence

| Step | Work | Compatibility checkpoint |
| --- | --- | --- |
| 1 · Capture the old shape | Run migrations through Stage 1 in a disposable MySQL database. Seed the old schema directly so model hooks from the new release cannot create missing upgrade data. Record the public and workspace behavior of the fixture. | The fixture has published and unpublished restaurants, retained QR keys, role-specific staff, enabled and disabled categories, repeated category positions, valid images, archived rows and zero and fractional prices. |
| 2 · Expand the schema | Add tenant-owned menus and ordered dish placements. Seed a designated default menu per restaurant. Add nullable ownership references on categories for the backfill. Keep the current dish category, image and price fields during this release. | A schema upgrade accepts existing rows. The original application can still read and write its original columns while the new fields are optional. |
| 3 · Backfill and reconcile | Assign each legacy category to its restaurant's default menu and copy each original item/category relationship to a placement. Include soft-deleted rows so archived data is preserved. Process by primary key, use unique keys to make writes repeatable, and verify counts before enforcing new requirements. | Exact field and foreign-key comparisons pass after one run and after a retry. An empty restaurant still has one default menu. Running again cannot reproduce a removed placement after the canonical read switch. |
| 4 · Switch application reads and writes | Make placements the source for menu navigation. Keep legacy writes synchronized during the rollout or use a brief write pause with a final reconciliation before cutover. Update public content, media checks and workspace operations in the same release. | A dish can appear in several menus. Editing shared dish details updates every placement. Removing a placement leaves the dish and its other placements intact. |
| 5 · Add variants and price records | Begin history with the current stored amount and currency where a baseline is needed. Add independent variant pricing, transactional immediate and bulk changes, and effective timestamps for future changes. | Old dishes with no variants still show their exact current price. Historic rows survive dish and variant archival. Existing prices and new prices share the same display and authorization rules. |
| 6 · Enable availability and price schedules | Evaluate recurring availability against local time. Resolve effective price changes with an idempotent scheduled operation and expose its processing health. | Expired service windows, due price changes, late workers and repeat attempts have explicit, tested behavior. |

MySQL can commit DDL independently of surrounding data changes. Keep additive DDL, data backfill and constraint enforcement in separate migration steps. Track row counts and failures before cutover. A roll-forward repair or application rollback against the expanded schema is safer after new menus and prices are live, because reversing the schema could discard their data. Retire compatibility columns only after every writer uses the new model and a tested rollback can preserve the new writes.

## Proposed relationships and invariants

- A menu has a stable external key, a tenant owner, display name, order and availability. Use a tenant-unique default menu relationship with its own foreign key to the same restaurant's menu. Constrain the database so a restaurant cannot have two defaults. Create a default on both the platform and self-service onboarding paths once approved.
- A category belongs to one menu and one restaurant. A reusable dish remains owned by one restaurant. A placement links a category and dish with both tenant-aware foreign keys, a position and a unique category/dish pair. Add composite indexes for active menus, sorted categories and sorted placements.
- The current non-null `menu_items.menu_category_id` remains a compatibility column until all consumers use placements. Keep the legacy editor writing a primary category and its placement in one transaction. Existing image paths and dish IDs carry forward.
- A variant belongs to a dish within the same restaurant. Archive variants and dishes when historical price records reference them. Separate amount validation from formatting and use minor units throughout; the existing display assumes two fractional digits.
- Price changes identify restaurant, dish or variant, old and new amount, currency, actor and effective time. Capture actual before/after amounts at transaction time. Mark any migration-created baseline clearly so audit readers can distinguish it from a staff price change. Keep scheduled changes separate from effective history until they apply.
- Reuse the Stage 1 permission gates. A menu editor may set an initial price on a newly created dish, and can manage layout and content after creation. Existing base and variant price changes require owner, manager or pricing manager. Multi-record writes authorize every target inside the selected restaurant. Test that mixed-tenant batches fail atomically.

## Compatibility test setup

Use a dedicated MySQL 8.4 database for the upgrade test. Start with the Stage 1 migration paths so the fixture actually predates Stage 2. Run the normal migrator against these tables, then check the new models and HTTP responses against the same records. Keep this test separate from migrations implicitly applied by `RefreshDatabase` when testing the new schema. Continue the regular feature tests against a freshly migrated database.

| Scenario | Assertions |
| --- | --- |
| Published default menu | The existing `/r/{slug}/menu` and `/r/{slug}` return the same visible category order, dish names, minor-unit prices and unavailable labels after upgrade. Include categories sharing a position so ID tie-breaking stays deterministic. |
| Unpublished and archived data | The unpublished restaurant's menu and media return 404. Disabled and soft-deleted rows are excluded from the public menu, while their migration metadata remains valid. |
| Stable QR key | A pre-upgrade `/q/{key}` redirects to the existing public menu after migration. Rename the slug and use the same key to reach the current URL. Downloaded SVGs still encode the same redirect endpoint. |
| Published media | The same file URL serves the same bytes for a valid placement in a published menu. A file removed from its last public placement returns 404 even if storage still contains it. Draft, disabled and cross-tenant files stay private. |
| Placement integrity | Backfilled placements match the old item/category relationship. Creating a second placement reuses the same dish ID. Direct SQL rejects cross-restaurant placements, and the management endpoint rejects their input. |
| Role continuity | Restore test users with owner, manager, menu editor, pricing manager and viewer roles. Check all ownership and price mutations against two tenants before and after cutover. |
| History and variants | The baseline amount equals the original amount. An immediate update records the previous value, actor and effective time. A variant can change independently of base price. Archived data retains its history. |
| Bulk and concurrency | A batch with an invalid target performs zero writes. Concurrent updates lock affected price rows in stable order, and the history's before/after chain matches committed amounts. Verify with independent MySQL connections. |
| Backfill replay | Compare all mapping counts and stable IDs after a second run. Demonstrate interrupted backfill recovery at a representative batch boundary. |

## Schedule and publication rules

Store weekly availability windows in the restaurant's configured IANA time zone. Evaluate them at request time against the local calendar and wall clock. Store dated exceptions such as closures separately and define their precedence over weekly windows. An overnight window has an explicit next-day ending. Use inclusive starts and exclusive ends. During a repeated DST hour, both occurrences match the same local wall-clock window. A nonexistent DST hour contains no instants. Cover both events in tests and exercise one time zone without DST.

Persist future price effective times as UTC instants and keep their scheduled records out of effective price history until activation. Use a due index, deterministic ordering by effective time and identifier, and a transaction per target that locks the target and the due records. Atomically write the price and history and mark the scheduled change applied. A retry uses existing status or a unique scheduled-change reference to avoid a second history row. Define whether late prices become visible only upon worker activation in the admin interface and monitor oldest pending work. Test before, at and after the boundary, multiple due changes, worker restart, duplicate execution, and a change cancelled before it becomes due.

Keep `/r/{slug}/menu` as the default published menu resolver. Add any alternate menu path without changing it or the public `/q/{key}` endpoint. Compute menu and media visibility from the same publication and schedule rules. If a restaurant has an unavailable default menu, the existing public URL remains valid and can show a service message or other currently available menus. URL-level tenant isolation and unpublished-restaurant checks apply before rendering any fallback.
