# Sprint 33: Priced variants, grouped quantities, and partial progress

## Scope

- Preserve separately priced serving variants such as Qtr, Half, and Full.
- Group identical dish/variant selections into one order line during initial placement and later table-order rounds.
- Track progress per portion so staff can prepare, mark ready, and serve only part of a quantity.
- Show accurate grouped progress to customers and kitchen staff, while keeping receipts, order totals, and bill eligibility consistent.

## Architecture decisions

- A menu variant remains a distinct purchasable selection with its own price. The cart identity is the dish, selected variant, visible item/variant/category snapshot, and effective unit-price snapshot. Exact selections with the same snapshot merge; different variants remain separate.
- A price edit during an open order creates a separate line at the new snapshot price. Existing portions keep their original price; the application does not silently blend old and new prices into one line.
- An order line stores total quantity plus submitted, preparing, ready, and served quantity buckets. Every transition moves a bounded number of portions to the next stage and appends a status event with the moved quantity. Historical events retain a null event quantity because the old schema did not record it.
- Later rounds append new portions to the submitted bucket of the matching line without resetting existing progress. Retry tokens keep add-on requests idempotent. Same-selection legacy duplicate lines are consolidated on the next add-on; their quantity buckets, totals, and event references move to the canonical row within the same transaction.
- Bill request validates that every line's served count equals its quantity. The summary order status alone cannot authorize billing.

## Commerce pattern research

- Shopify models size-like choices as variants, each of which can have its own price: [Shopify variant guidance](https://help.shopify.com/en/manual/products/variants/add-variants).
- Shopify cart lines may share a variant ID when their other characteristics differ, so the line identity must account for characteristics as well as the variant: [Shopify cart API](https://shopify.dev/docs/api/ajax/reference/cart) and [line item key description](https://shopify.dev/docs/api/liquid/objects/line_item).
- Tableleaf applies that distinction to restaurant orders: Qtr and Half stay separate, while a repeated Qtr increments its quantity and portion-level progress.

## Owners and reviews

- Principal engineer: schema, line selection identity, placement/add-on normalization, partial transitions, bill gating, integration, and final review.
- Junior implementation handoff: Blade and browser polling updates for grouped line quantities, stage counts, and partial kitchen actions.
- Independent architecture audit: recommended quantity buckets over one-row-per-portion records; identified snapshot and append-lock constraints.
- Independent QA: approved the initial grouped-line design and re-reviewed the legacy-line consolidation, event reparenting, quantity cap, totals, and regression coverage; no blocker found.

## Acceptance and verification

- [x] Qtr/Half/Full (or other variants) keep distinct server-calculated prices.
- [x] Duplicate identical selections in the initial request collapse into one order line and add their quantities.
- [x] Reordered same variant at the same price merges across rounds; new quantity enters submitted while prior ready/served counts remain.
- [x] A variant reordered after a price edit stays at its new price on a separate line, preserving both snapshots.
- [x] Active legacy duplicate selections consolidate when another matching round arrives, including event foreign keys and prior stage counts.
- [x] Kitchen can move an explicitly selected portion count from submitted to preparing, preparing to ready, and ready to served; the server rejects zero, excessive, or unavailable quantities.
- [x] Customer status refresh reports per-stage counts and wording such as `1/2 ready · 0 served` without creating duplicate item rows.
- [x] Bill request remains blocked until every portion is served; the order transitions to served only when all units are served.
- [x] Appended rounds preserve idempotency, stored tax rates, line price snapshots, and aggregate totals.
- [x] MySQL test service verified healthy: `sas-qr-menu-mysql-test-1`, MySQL `8.4.11`, schema `tableleaf_test`.
- [x] Focused suite: `php artisan test --compact tests/Feature/RestaurantUpiCheckoutTest.php tests/Feature/RestaurantOrderWorkflowTest.php tests/Feature/RestaurantOrderWorkflowPresentationTest.php` (27 passed, 462 assertions).
- [x] Full suite: `php artisan test --compact` (254 passed, 2,664 assertions).
- [x] Formatter: `vendor/bin/pint --dirty --format agent` passed; `git diff --check` passed.
- [x] Local development DB received the additive quantity-progress migration.
- [x] Interactive customer review: on the existing demo order, adding another Roasted Tomato Toast consolidated legacy repeated lines into one `5 × Roasted tomato toast` row and one Masala Paneer Wrap row, retained order number `TGR-26-27-000001`, and updated the total to ₹1,465. Per-stage counts were visible.
- [x] Independent authenticated kitchen review for the demo tenant could not be completed: the available browser session had no staff access for that restaurant and its kitchen URL returned 404. Role enforcement, partial actions, and kitchen rendering are covered by the MySQL feature/presentation tests.

## Remaining notes

- The quantity bucket sum invariant is maintained by the order placement, append, and transition services and tested on MySQL. The database does not currently add a sum check constraint; future order-line writers must use these services or preserve the invariant.
- Existing event rows have unknown quantity deltas; only events created after this migration carry exact moved quantities.

## Commits

- Implementation: `1b773eb` (`Group order variants and track portion progress`).
- Journal: this entry is committed in the follow-up documentation commit for Sprint 33.
