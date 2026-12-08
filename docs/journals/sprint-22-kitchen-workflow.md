# Sprint 22 — Kitchen workflow and guest item tracking

## Scope and acceptance

Build the kitchen queue and per-item order lifecycle on top of Sprint 21 orders. Keep the application Laravel and Blade based, use MySQL-compatible schema constraints, retain immutable order and line snapshots, and require the assigned plan feature flags at each relevant read/write boundary.

- Staff queue and polling are limited to Owner, Manager, and Kitchen roles in the restaurant tenant. Kitchen is a least-privilege role with no catalog, price, staff, plan, or appearance permissions.
- Item statuses advance one step only: `submitted → preparing → ready → served`. No customer status mutation route exists. Every successful transition records the actor, previous and next states, and timestamp in an append-only event row and the shared restaurant audit log.
- Restaurant order status is maintained as an aggregate of its item statuses. Status updates run in a transaction with restaurant, order, and item locks; prices, quantities, and submitted labels are not changed.
- Kitchen screens and polling require `kitchen_display`. Guest token polling requires `customer_order_tracking`, stays read-only, is tenant-bound on custom domains, and returns no price, totals, or token digest.
- Custom domains allow only GET `/order/{requestToken}/status` for public status reads. Existing platform-host confirmation and custom-domain submission/confirmation routes remain in place.

## Interface contract

- `GET restaurant-orders.kitchen`: `/app/manage/{slug}/orders/kitchen`; Blade view receives `$restaurant`, `$orders` (with lines), and `$pollUrl`.
- `GET restaurant-orders.kitchen.poll`: JSON `data` is a list of `{order, lines}` records. Order fields are `id`, `number`, `status`, `table_name`, `placed_at`, `updated_at`. Line fields are `id`, `name`, `variant_name`, `quantity`, `status`, and `updated_at`.
- `POST restaurant-orders.lines.status`: `/app/manage/{slug}/orders/{order}/lines/{line}/status`; form field `status`; request is accepted only when it is the immediate next state.
- `GET guest-orders.status`: `/o/{requestToken}/status`; JSON `data` contains one `{order, lines}` record, adding `restaurant_name` to the order fields. It is bearer-token protected, read-only, and sends `private, no-store` plus `no-referrer` headers.
- Confirmation view data now includes `$customerTrackingEnabled` and nullable `$statusUrl`. The custom route name is `restaurant-domain-public.order-status`, at `/order/{requestToken}/status`.

## Ownership and handoffs

- Principal engineer: `/root` — architecture, integration, MySQL verification, release, and final QA sign-off.
- Order backend: `/root/order_backend` — status schema, transitions, role, endpoints, route boundaries, and focused feature tests.
- Ordering UI: `/root/order_frontend` — kitchen and guest tracking Blade views, responsive presentation, and browser polling behavior. Backend response and route contracts were sent directly and recorded above.
- Decision confirmed by principal review: Kitchen may advance through the full monotonic lifecycle including `served`; it remains restricted to kitchen status operations.

## Verification and remaining work

- Sprint 22 focused workflow and presentation suite on disposable MySQL 8.4.11: **10 tests, 126 assertions passed**. Coverage includes the complete item lifecycle, non-regressing multi-line aggregation, role authorization including Manager mutation and unaffiliated mutation denial, plan expiry, cache/referrer headers, tenant isolation, snapshot immutability, and custom-domain tracking.
- Full PHPUnit suite on disposable MySQL 8.4.11: **212 tests, 2,103 assertions passed**. The upgrade regression explicitly runs the Sprint 22 migrations and their rollback.
- An initial MySQL rollback run exposed that the Sprint 22 unique key also served as the existing line-to-order child index. The rollback now drops the event table first, retains an explicit `(restaurant_id, restaurant_order_id)` index for the existing foreign key, and then safely removes the Sprint 22 unique key. The explicit migration rollback and the catalog upgrade regression both pass on MySQL.
- Independent QA passed its focused and broad SQLite regressions (10 tests / 123 assertions and 27 tests / 306 assertions before the final three mutation assertions); the reviewer confirmed the final role, plan-expiry, and cache-header additions. No implementation blocker remains.
- `vendor/bin/pint --dirty --format agent`, `composer validate --strict --no-check-publish`, `node --check public/js/restaurant-order-status.js`, `git diff --check`, and `php artisan route:list --except-vendor --path=app/manage` all passed.
- The disposable MySQL container was removed after verification. Browser screenshot automation is not installed in this workspace; visual smoke at desktop/mobile sizes remains part of the staging handoff.
- Direct HTTP 429 boundary coverage is not included; kitchen and guest polling routes have explicit 120/minute throttles. Status mutation is independently throttled at 60/minute.
- Implementation commit: [`13385d7`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/13385d7).

### Ordering UI handoff — `/root/order_frontend`

- Added the responsive Blade kitchen queue with per-line next-step POST forms, five-second polling, clear empty/error states, and no customer cancellation or price/quantity mutation controls.
- Added the feature-gated guest tracking panel to order confirmation. It polls the platform or custom-domain `$statusUrl`, displays aggregate and per-item progress, and retains the receipt/back-to-menu experience.
- Polling is vanilla JavaScript with no build/runtime dependency. It skips hidden tabs, avoids overlapping requests, updates statuses in place, and reloads the kitchen queue when order/line membership changes.
- Added responsive styles and presentation coverage for feature gating, queue/form contract, variants/quantities, progress states, and the Kitchen role's full `ready → served` progression.
- UI verification: presentation coverage and Sprint 22 workflow tests pass on MySQL; `node --check public/js/restaurant-order-status.js` and `git diff --check` passed. Browser screenshot automation is unavailable here, so device visual smoke remains a staging check.

### Independent QA disposition — `/root/sprint19_qa`

- Reviewed role and tenant authorization, plan feature gates, one-step item transitions, aggregate status progression, immutable price/quantity snapshots, audit events, customer bearer scope, cache/referrer headers, custom-domain routes, and five-second polling behavior.
- The first review found that Kitchen was denied the `served` transition while the kitchen UI offered it. Product decision confirmed Kitchen may perform the full lifecycle; the backend authorization and regression coverage now agree with the interface.
- The first review also found an aggregate regression when a served line had unfinished siblings. The aggregate now treats `served` as in-progress until every line reaches the appropriate terminal stage; a multi-line regression test covers the case.
- Independent combined PHPUnit run against the repository SQLite test configuration: **25 tests, 283 assertions passed** across workflow, presentation, guest order, guest presentation, and custom-domain management suites.
- `node --check public/js/restaurant-order-status.js` and `git diff --check` passed. Route listing confirmed kitchen queue/poll/mutation and platform/custom-domain status endpoints.
- Follow-up added explicit Manager allowance and mutation; MenuEditor/PricingManager/Viewer and unaffiliated denial including mutation; expired-plan checks at kitchen read, poll, write, and guest tracking endpoints; and guest tracking `Cache-Control` assertions.
- Independent SQLite runs passed 10 focused tests / 123 assertions and 27 broad tests / 306 assertions before the final Manager and unaffiliated mutation assertions. The final parent MySQL focused run includes both added mutation assertions (10 tests / 126 assertions) and the complete suite (212 tests / 2,103 assertions).
- QA found no implementation blocker. Direct HTTP 429 boundary coverage remains a documented optional test; throttling middleware is configured. UI visual/device smoke remains a staging check because browser automation is unavailable in this workspace.
