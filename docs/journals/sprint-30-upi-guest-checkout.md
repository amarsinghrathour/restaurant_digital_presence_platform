# Sprint 30: UPI guest checkout and payment review

## Scope and acceptance criteria

Add optional UPI QR collection to the existing premium table guest-ordering flow. A restaurant with `guest_ordering` enabled can save its UPI ID and a QR validity window. Each non-zero guest order snapshots the UPI payee, VPA, amount basis, and expiry; the customer can open a UPI app or download the generated SVG QR. The QR is created from the order's server-calculated INR grand total. Payment remains pending until staff verify the credit in their UPI app and manually confirm it. Pending orders do not enter kitchen preparation or item status transitions. Existing orders remain independent of later restaurant setting changes. Zero-value orders and restaurants without a UPI ID retain the existing pay-at-restaurant flow.

## Stages and owners

1. **Data and UPI QR generation** — Junior implementation agents `upi_schema_impl` and `upi_qr_service`; principal review/integration. Added nullable restaurant UPI configuration and immutable payment snapshot fields to orders. Reused the installed Endroid QR Code 6.2 API; no dependency was added.
2. **Restaurant settings and customer checkout** — Principal integration. Added settings to the service-features page, UPI URI and customer QR, SVG download, manual-payment and expiry messaging, and custom-domain QR routing.
3. **Staff payment review and kitchen gating** — Principal integration. Added the owner/manager payment queue, audit records for status changes, payment details on thermal receipts, UPI sidebar navigation, and pending-payment exclusion from the kitchen. Pending queue is prioritized and paginated.
4. **Independent QA and regression fixes** — `cart_feature_qa` reviewed tenant boundaries and payment integrity read-only. Its zero-total and hidden-pending findings were fixed. Cross-restaurant access, staff roles, payment transitions, expiry and free orders have regression coverage.

## Decisions and handoffs

- Reused the existing `guest_ordering` plan entitlement and restaurant opt-in. The restaurant must use INR for UPI.
- The customer cannot mark an order paid. Only a restaurant owner or manager can confirm after checking the UPI transaction. Payment references are optional and validated.
- A QR is available for the configured 1–120 minute window. Expiry hides and disables the server-hosted QR, but cannot invalidate a copy already saved on a customer's device. Staff can confirm late payments after verifying the transaction.
- No payment gateway or bank verification integration is included; automatic payment confirmation is intentionally absent.
- A non-empty UPI ID makes non-zero guest orders use UPI prepayment. Restaurants wanting pay-at-restaurant can clear their UPI ID. Zero-total orders skip UPI.
- Independent QA found no immediate tenant-isolation bypass. UI behavior was checked through rendered response assertions; no interactive browser walkthrough was available in this run.

## Verification evidence

- Test service: `sas-qr-menu-mysql-test-1`, MySQL **8.4.11**, schema **`tableleaf_test`** on `127.0.0.1:3307`. Confirmed via `docker compose ps mysql-test` and authenticated `SELECT VERSION(), DATABASE()` before testing. No SQLite, MariaDB, or application schema was used.
- Focused service and UPI suites: `php artisan test --compact tests/Feature/RestaurantUpiCheckoutTest.php tests/Feature/RestaurantServiceFeaturesTest.php` — **13 passed, 118 assertions**.
- Ordering, kitchen, receipt, UPI, and service regression suites: `php artisan test --compact tests/Feature/RestaurantGuestOrderTest.php tests/Feature/RestaurantOrderWorkflowTest.php tests/Feature/RestaurantOrderReceiptTest.php tests/Feature/RestaurantUpiCheckoutTest.php tests/Feature/RestaurantServiceFeaturesTest.php` — **39 passed, 421 assertions**.
- Full MySQL suite: `php artisan test --compact` — **241 passed, 2,414 assertions**.
- `vendor/bin/pint --dirty --format agent` — passed.
- `git diff --check` — passed.
- `php artisan route:list --path=app/manage --name=restaurant-orders.payments --except-vendor` — both payment review routes registered.

## Remaining limitations

- Payment success is manually verified; the app cannot independently validate a bank transfer from a static UPI URI.
- An already-downloaded QR cannot be revoked when the payment window closes.
- Interactive browser testing against a staffed live restaurant account was not available; feature tests exercised both customer and restaurant HTTP workflows.

## Release record

- Feature commit: `5d84250` (`feat: add manual UPI guest checkout`).
- Published to `origin/main`; push completed successfully on 2026-12-12.
