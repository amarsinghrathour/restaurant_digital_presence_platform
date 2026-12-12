# Sprint 31 — Kitchen-first orders and after-meal billing

**Status:** Implementation and QA complete; release commit pending.

## Scope and acceptance criteria

- Submit a customer order directly to the kitchen without requiring payment first.
- Track every order line through submitted, preparing, ready, and served.
- Let Kitchen staff prepare and mark items ready; reserve serving and payment confirmation for Owner, Manager, or Waiter roles.
- Allow customers to request the bill only after all items are served.
- After bill request, let customers choose portal UPI or payment at the restaurant. Start the configured UPI validity window only when the customer selects UPI.
- Support optional payment screenshot upload for UPI review, stored privately and never treated as confirmation of payment.
- Let authorized restaurant staff review evidence and confirm cash, card, other, or UPI payment with an audit record.
- Preserve old order receipt links through a migration backfill; prevent zero-total orders from entering payment QR generation.
- Keep platform-host and restaurant custom-domain customer flows consistent.

## Implementation decisions

- Added bill-request time, private evidence metadata, and payment-window snapshots to restaurant orders. Historical orders receive a bill-request timestamp during migration so their existing receipts remain reachable.
- New orders remain payable at the restaurant by default and enter the kitchen immediately. Zero-balance orders use `not_required` payment status.
- Added a distinct Waiter staff role. Kitchen can prepare and mark ready, while Waiter can mark served and confirm payments.
- Portal UPI QR generation is delayed until the bill is requested and UPI is selected. VPA/payee/validity are snapshotted at order time.
- Payment screenshots are restricted to image formats and size/dimension limits, stored on the private local disk under opaque names, and streamed only through a tenant-scoped staff route. Upload does not update payment status. Switching from portal UPI to waiter payment clears stale UPI evidence.
- Customer status polling reloads the bill and payment actions when service/payment state changes. Receipt access becomes available after bill request.

## Ownership and handoffs

- **Principal engineer:** integrated domain workflow, role authorization, persistence, customer and staff views, routes, audit trail, and regression coverage.
- **Independent QA agent:** reviewed the lifecycle, roles, bill gate, QR timing, evidence privacy, custom-domain scoping, and zero-total regression. No blockers found.
- **QA note resolved:** a zero-value order could reach QR generation. It now remains `not_required`, displays no balance due after bill request, and rejects UPI selection.

## Verification evidence

- MySQL test service: `sas-qr-menu-mysql-test-1`, healthy; MySQL **8.4.11**; schema **`tableleaf_test`** (isolated test schema, not the application schema).
- Focused workflow suite: `php artisan test --compact tests/Feature/RestaurantUpiCheckoutTest.php tests/Feature/RestaurantOrderWorkflowTest.php tests/Feature/RestaurantOrderWorkflowPresentationTest.php tests/Feature/RestaurantOrderReceiptTest.php` — **27 tests, 414 assertions passed**.
- Full suite: `php artisan test --compact` — **244 tests, 2,515 assertions passed**.
- Formatting: `vendor/bin/pint --dirty --format agent` — passed.
- Route inspection: `php artisan route:list --path=payment --except-vendor` and `php artisan route:list --path=bill --except-vendor` — expected platform, custom-domain, and staff routes registered.
- `git diff --check` — passed.
- Interactive browser review was unavailable because the local site at `http://localhost:8000/` was not running (`ERR_CONNECTION_REFUSED`).

## Remaining risks and limits

- UPI payment confirmation remains manual; neither a UPI URI nor a screenshot proves payment.
- Screenshot evidence is optional and currently accepted for portal UPI. The waiter can record direct cash/card/UPI collection in the staff payment screen.
- Browser-level visual checks should be repeated after starting the local app. Automated Laravel feature coverage passed.

## Release

- Implementation commit: `a048766` (`feat: add kitchen-first ordering and bill settlement`).
- Journal commit: recorded in the following documentation commit.
- Push: pending.
