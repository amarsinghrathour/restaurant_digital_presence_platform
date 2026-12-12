# Sprint 32: Readable order numbers and additional rounds

## Scope

- Replace customer-facing ULID order identifiers with restaurant-scoped, human-readable references.
- Allow customers to add further menu items to an active table order until a bill is requested.
- Retain the kitchen-first order lifecycle and present the order reference consistently in customer, kitchen, payment, receipt, PDF, and QR surfaces.
- Correct the service feature description to reflect that orders reach the kitchen before payment.

## Decisions

- Keep the ULID as the private internal identifier and guest capability token. Customer-visible references use the restaurant initials, India financial year, and a sequential counter: `TGR-26-27-000001`.
- The financial year runs April 1 through March 31 in `Asia/Kolkata`; the counter is unique to each restaurant and financial year and restarts at the year boundary. Historical orders are backfilled in placement order.
- Follow TallyPrime's fiscal-year numbering convention (prefix/suffix plus sequential numbering that restarts for a new financial year): [TallyPrime year-end numbering guide](https://help.tallysolutions.com/tally-prime/data-management-tally-prime/moving-to-the-next-financial-year-india-change-current-period/) and [voucher numbering FAQ](https://help.tallysolutions.com/docs/faqs/faq/faq-voucher-class-voucher-number.htm).
- Add-on submissions append immutable order lines under the same order reference. Existing line statuses and the tax snapshot remain intact; new lines enter the kitchen as submitted. A submission token makes retry requests idempotent. The order closes to additions when bill request begins.

## Work and ownership

- Principal engineer: integrated order-number allocation, guest append flow, customer-facing references, security headers, routes, tests, and service copy.
- Implementation handoffs: order numbering allocator/backfill and add-on service/migration were developed as bounded parallel tasks and reviewed together before integration.
- Independent QA: reviewed the variant identity guard and regression coverage; confirmed that the same dish with different variants is accepted, while duplicate identical servings are rejected. No remaining static blockers were found.

## Acceptance and evidence

- [x] New order receives a readable FY-scoped reference; old ULID is not rendered to customers.
- [x] Existing orders receive backfilled references; per-restaurant counter and April FY rollover are covered.
- [x] Customer can submit another round to the same table order while existing items are still being prepared/served.
- [x] Original item status remains unchanged, new items enter submitted state, totals are recalculated using stored tax rates, and retries do not duplicate items.
- [x] Additions close after bill request; customer tracking reflects each item and the same order reference.
- [x] Customer order page was exercised interactively at `http://localhost:8000/o/Jx11DByDnyFFmhokP73UIwEJB9WjKV4YTheMh9BtE4ZiAwRk7Nke7YxFYC5gEese`: it displayed `TGR-26-27-000001`; adding Masala Paneer Wrap preserved the original Roasted Tomato Toast, showed the new line as submitted, and updated total to ₹505.00.
- [x] Focused MySQL suite: `php artisan test --compact tests/Feature/RestaurantOrderDisplayNumberTest.php tests/Feature/RestaurantUpiCheckoutTest.php` (16 passed, 264 assertions).
- [x] Full MySQL suite: `php artisan test --compact` (250 passed, 2,599 assertions, 42.8 seconds).
- [x] Route review: `php artisan route:list --path=order --except-vendor`; guest append endpoint is present for both standard restaurant routes and custom domains.
- [x] Formatting: `vendor/bin/pint --dirty --format agent` passed; `git diff --check` passed.
- [x] Test service health/version/schema verified: container `sas-qr-menu-mysql-test-1` was healthy; MySQL `8.4.11`, schema `tableleaf_test`. PHPUnit connection configuration targets `127.0.0.1:3307`, user `tableleaf_test`.

## Remaining notes

- Automatic UPI payment verification remains unavailable without a provider/bank integration; this sprint does not mark a payment paid from customer assertion.
- End-to-end authenticated kitchen mutation was covered by feature tests; browser review used the customer surface and local demo order.

## Commits

- Implementation: `f86b615` (`Add readable order references and order add-on rounds`).
- Journal entry first committed in `8c8c29a` and pushed with the implementation stage.
