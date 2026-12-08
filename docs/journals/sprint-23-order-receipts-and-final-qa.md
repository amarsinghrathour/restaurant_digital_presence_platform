# Sprint 23 — Order receipts and final QA

## Scope and acceptance

Produce a downloadable and printable order receipt from the immutable Sprint 21 order and line snapshots. The user selected simple order receipts first, not statutory GST tax invoices; no GSTIN, tax calculation, payment collection, or customer cancellation belongs in this sprint.

- The `order_receipts` immutable plan grant, restaurant opt-in, and unexpired term are enforced server-side for every receipt read.
- A guest may download only the receipt matching the unguessable request token. Platform and verified custom-domain paths are tenant constrained. Guest receipt responses are attachment downloads, private/no-store, and no-referrer.
- Restaurant kitchen users may download receipts only for orders in their restaurant and only while entitled. The Kitchen role receives no wider menu, price, team, plan, or appearance access.
- PDF data comes exclusively from stored order and line snapshots, not current menu/table/restaurant records. Quantity, unit prices, line totals, currency, item/variant/table/restaurant labels, and order placement time remain unchanged after catalogue edits.
- Format INR values with Indian digit grouping and two minor-unit digits. Use the supported FPDF 1.9 core-font path; preserve a printable ASCII currency label (`INR`) so the symbol/font mismatch cannot corrupt amounts. Keep long orders readable over page breaks.
- Guest confirmation and kitchen cards expose a clear receipt action only when the receipt feature is enabled. No payment, GST invoice language, or cancel action is displayed.
- Complete release QA for plan opt-in/grant/expiry, platform and custom-domain QR/order path, kitchen lifecycle, guest item tracking, receipt content/privacy, and tenant isolation. Run the complete suite against MySQL 8.4.

## Interface contract

- Guest platform download: `GET guest-orders.receipt` at `/o/{requestToken}/receipt.pdf`.
- Guest custom-domain download: `GET restaurant-domain-public.order-receipt` at `/order/{requestToken}/receipt.pdf`; the verified host must match the order tenant.
- Restaurant staff download: `GET restaurant-orders.receipt` under `/app/manage/{slug}/orders/{order}/receipt.pdf`; tenant membership and Owner/Manager/Kitchen role required.
- Receipt generation returns `application/pdf` as an attachment with no-store/no-referrer/noindex headers.

## Ownership and handoffs

- Principal engineer: `/root` — architecture, receipt contract, integration, MySQL verification, final QA and push.
- Order backend: `/root/order_backend` — FPDF renderer, INR formatter, tenant/entitlement gates, guest/custom-domain/staff routes, PDF and privacy tests. Existing `setasign/fpdf` 1.9.0 is already a direct dependency; do not add packages.
- Ordering UI: `/root/order_frontend` — receipt actions on guest confirmation and kitchen order cards, feature-gated display, responsive Blade styling, presentation coverage.
- Sprint QA: `/root/sprint19_qa` — read-only final audit of token/tenant scope, entitlement and expiry, PDF snapshot correctness/pagination, no-cancel, role boundaries, and Sprint 19–23 regression evidence.

## Verification and release

- Backend implementation now includes `RenderRestaurantOrderReceipt` using the installed FPDF 1.9.0, INR Indian digit grouping with two minor digits, Laravel `Str::ascii()` core-font text conversion with contextual fallbacks when a script transliterates to empty, configured-timezone placement time with abbreviation, wrapped item labels, repeated page headings, and multipage output.
- Routes are registered as specified. Public platform/custom-domain receipt lookups hash the bearer token and scope the custom-domain lookup to `RestaurantDomainPublicRouter::restaurantForRequest()`. Staff downloads scope order lookup to the user's restaurant membership and allow Owner, Manager, or Kitchen only.
- All routes recheck `order_receipts` against the current immutable plan grant, restaurant preference, and term. Confirmation receives `$receiptsEnabled` and nullable `$receiptUrl`; kitchen Blade receives `$receiptsEnabled`, and polling includes `receipts_enabled` for live link removal.
- Guest receipt response is an attachment with `application/pdf`, `private, no-store`, `no-referrer`, `noindex`, and `nosniff` headers. The renderer reads stored order and line snapshots only and does not include customer payment or tax invoice data.
- Focused order receipt, kitchen, guest ordering, staff-role, and UI presentation suite: 28 tests / 358 assertions passed under the repository SQLite runner. Covered opt-out, ungranted and expired plans; wrong token/domain/order; snapshot label and price drift after restaurant/menu/table/dish edits; headers; INR grouping; contextual fallback for non-Latin names; kitchen role; and 90-line pagination.
- Sprint 23 focused receipts/table/kitchen/tracking/custom-domain MySQL 8.4.11 run: **33 tests, 357 assertions passed** before the last rendering refinement. The final complete suite below includes that refinement.
- Full PHPUnit suite on disposable MySQL 8.4.11 after the final rendering refinement: **219 tests, 2,184 assertions passed**.
- PDF skill visual review found the long-order totals could occupy a nearly empty page. Pagination now reserves summary space across row layout and draws aligned row rules at the full row height. A rendered 90-line A4 receipt was inspected: 3 pages, repeated column headings, aligned rows, and the final items with subtotal/total together. Temporary PDF/PNG artifacts were removed.
- `vendor/bin/pint --dirty --format agent`, `composer validate --strict --no-check-publish`, `node --check public/js/restaurant-order-status.js`, `git diff --check`, and `php artisan route:list --except-vendor --name=receipt` passed.
- UI owner verification: `php artisan test --compact tests/Feature/RestaurantOrderWorkflowTest.php tests/Feature/RestaurantOrderWorkflowPresentationTest.php` — 10 tests / 133 assertions passed; `node --check public/js/restaurant-order-status.js`, targeted Pint, and `git diff --check` passed. Guest and kitchen actions appear only when enabled; the UI removes kitchen receipt links when polling reports receipts disabled or returns 403/404.
- UI handoff: receipt actions use backend-provided `$receiptUrl` for platform/custom guest hosts and the tenant-scoped staff route. Links have accessible labels, keyboard focus visibility, and responsive styling. No cancellation or tax-invoice wording was introduced.
- Independent QA passed **65 tests, 698 assertions** across table/QR/public menu/order/kitchen/tracking/receipt/plan/domain flows with no implementation blocker. The principal's full MySQL suite is also green as recorded above.
- The disposable MySQL 8.4.11 container was removed after verification. Browser screenshot automation is unavailable in this workspace; kitchen/customer desktop and mobile smoke remains part of staging handoff.
- Implementation commit: [`3f01741`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/3f01741).

### Independent QA disposition — `/root/sprint19_qa`

- Reviewed receipt bearer-token and custom-host scope, feature grant/preference/expiry gates, staff tenant and Owner/Manager/Kitchen boundaries, snapshot-only rendering, INR formatting, PDF pagination, response headers, and no-cancel/no-GST behavior.
- Independent combined regression against the repository SQLite test configuration passed **65 tests, 698 assertions** across table management, QR management/print, public restaurant flows, guest order placement, kitchen/tracking, receipts, plan features, and custom-domain management.
- Receipt checks cover snapshot immutability after restaurant/menu/dish edits, guest and staff attachments, token privacy, custom-domain tenant rejection, grant/opt-in/expiry denial, INR grouping and decimals, headers, and a 90-line multipage receipt. `setasign/fpdf` is installed at 1.9.0. Kitchen polling removes stale receipt links when receipts are disabled or kitchen access expires.
- No implementation blocker found. Independent regression used SQLite; the principal separately passed the required full MySQL 8.4 suite. Browser/device visual smoke remains part of staging release QA.
