# Sprint 21 — Guest order placement

## Scope and acceptance

Starting commit: `ff0a673` (Sprint 20 implementation, QA follow-up, and release journal are pushed).

Implement unauthenticated guest submission from the restaurant menu using Laravel, Blade, vanilla JavaScript, and MySQL. No React app, payments, customer cancellation, GST tax invoice, or kitchen workflow is part of this stage.

- Guest ordering must be granted by the immutable restaurant plan snapshot, opted in by the restaurant, and within the plan term.
- Every submission must name an active table by its opaque `table_key`; the key must belong to the same restaurant. Do not infer trust from a query parameter alone.
- Revalidate that the restaurant is published, the submitted menu is enabled and available, each dish is available, placed in an available category on that menu, and belongs to the restaurant. Recheck price and availability at submission time.
- Accept quantities from 1 through 10. A selected serving variant must belong to the selected dish and tenant. Ignore all client-supplied names and prices.
- Snapshot restaurant/menu/table/dish/variant names, currency, quantity, current unit price, and line/order totals as integer minor units. Future catalog edits must not change submitted order details.
- Use a cryptographically random 64-character request token for duplicate suppression and the secret confirmation URL; persist only its SHA-256 digest with tenant-scoped uniqueness. On a repeated/concurrent submit with the same token, return the same order confirmation and create no duplicate lines.
- Order submission is transactional. Customer-facing confirmation/status access is bearer-token scoped, read-only, and sends no-store/no-referrer headers. Do not create a customer cancel endpoint.
- Snapshot the restaurant name as well as menu/table/item labels so a later restaurant rename does not rewrite the order confirmation.
- Keep existing “show to my waiter” behavior available when online guest ordering is off. Only present actual order submission when guest ordering and a valid active table are selected.

## Interface contract

- POST route: `guest-orders.store` at `/r/{slug}/orders`.
- Form fields: `menu_id`, `table_key`, `request_token`, and `items[n][public_id]` (dish ULID), `items[n][quantity]`, optional `items[n][variant_id]` (numeric id, verified against tenant and dish).
- On verified custom domains, the same operation is exposed only as POST `/orders`; the custom host is resolved to its restaurant server-side. Confirmation uses `/order/{request_token}` on that host and `/o/{request_token}` on the platform host. Confirmation access is tenant constrained when served by a custom domain.
- Success redirects to `guest-orders.confirmation` at `/o/{request_token}` on the platform host. Sprint 23 will extend that read-only view with live per-item status; receipts are also Sprint 23.
- Laravel validation redirects retain the submitted cart and token for correction/retry. Browser retries using the same token remain idempotent.

## Ownership and handoffs

- Principal engineer: `/root` — architecture, interface contract, security review, integration, MySQL verification, and release.
- Order backend: `/root/order_backend` — schema, models, snapshots, transactional submission, confirmation route, and backend tests. Owns backend implementation files only.
- Guest ordering UI: `/root/order_frontend` — Blade cart/order confirmation UX, progressive enhancement, and responsive styling. Owns menu Blade, cart JavaScript, public menu CSS, and frontend tests only.
- Sprint QA: `/root/sprint19_qa` — independent review of authorization, price/availability, idempotency, tenant isolation, no-cancel, token privacy, and regression coverage.
- Threat model: `/root/order_threat_model` — read-only review of token handling, custom-domain boundaries, throttling, and MySQL locking.

## Verification and release

- Focused order/domain/presentation regression: 17 tests, 183 assertions passed.
- Full suite against a disposable, health-checked MySQL 8.4.11 instance: 202 tests, 1,977 assertions passed. This includes fresh migration application, order snapshots, tenant checks, same-token idempotency, custom-domain form submission and confirmation, plan/availability validation, and existing application flows.
- `vendor/bin/pint --dirty --format agent`: passed.
- `composer validate --strict --no-check-publish`: passed.
- `node --check public/js/menu-order-reminder.js`: passed.
- `git diff --check`: passed.
- Independent QA approved: 8 tests, 94 assertions in its final targeted run; no remaining Sprint 21 blocker. A true concurrent MySQL race was not simulated, but same-tenant submissions lock the restaurant row and cross-tenant request-token collisions are globally unique and recovered after rollback with a tenant check.
- Disposable MySQL container and volume were removed after the final full suite.
- Browser visual automation is not installed in this workspace. Blade response coverage, JavaScript syntax checks, responsive CSS review, custom-domain routing tests, and server-side authorization tests passed; device/browser visual smoke remains part of staging release QA.

Tables remain paused/restored instead of hard deleted, so the order table foreign key preserves historical table references. Actual kitchen queue/status and guest item tracking remain Sprint 22; order receipts remain Sprint 23. This stage does not add payments, taxes, customer account data, or a customer cancellation path.

Implementation commit: [`1f24722`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/1f24722).
