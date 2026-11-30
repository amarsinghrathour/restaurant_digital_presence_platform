# Sprint 2 preparation · Menu and pricing

Start implementation after Sprint 1 is reviewed. The current `menu_categories` and `menu_items` remain tenant-owned. Migration and public compatibility are the riskiest pieces.

## Data and migration

- Add a tenant-owned menu record with an immutable external identifier and one default menu per restaurant. Backfill the default from each existing restaurant. Preserve the current menu endpoint as a resolver for that default.
- Associate categories to menus and reusable dishes to category placements with tenant-aware foreign keys. Copy each existing dish/category relationship once and preserve the existing ordering. Add indexes for active category and item lookups before cutting over reads.
- Keep stable dish IDs for image and history associations. Archive dishes and categories while preserving history. Deleting placements changes navigation without modifying the reusable dish.
- Record price changes in append-only rows with restaurant, item or variant, old and new minor units, currency, actor and effective time. Treat future prices as scheduled records until activation. Maintain one deterministic current price in a transaction.
- Store restaurant time zones as IANA identifiers. Evaluate weekly schedules from local calendar time. For overnight windows, evaluate the next day against the preceding day’s opening interval. Record dated holiday or seasonal overrides separately.

## Integration ownership

- Menu data and upgrade engineer owns schema, backfill, tenant constraints, and default menu resolution.
- Pricing engineer owns amounts, variants, effective-time rules, history and bulk updates, with test coverage for failed batches and concurrent edits.
- Scheduling engineer owns local availability evaluation and tests. The principal integrates staff authorization, admin and public surfaces, and verifies functionality on MySQL.

## Test cases

Capture an existing fixture with two restaurants and different menus before running the migration. Compare dish count, category order, amount, availability, and existing QR URLs after upgrade. Test a dish appearing in multiple menus and rejection of cross-tenant placement per request and at the database layer. For prices test exact decimal conversion, limits, variants, discounts, audit actor, scheduled activation, rollback of a rejected batch, and simultaneous writer ordering. For availability test intervals spanning midnight, overlapping overrides, daylight-saving boundaries, and unavailable states.
