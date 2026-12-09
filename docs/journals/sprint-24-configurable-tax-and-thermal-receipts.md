# Sprint 24 — Configurable restaurant taxes and thermal receipts

## Goal and staged acceptance

Support restaurant-managed tax lines and receipt fields, calculate tax server-side at order acceptance, and preserve those values on each order. Replace the broad A4 order receipt with a thermal-width receipt that customers and restaurant staff can download in PDF and image formats.

### Stage A — Tax profile and order snapshots

- Restaurant owners/managers can configure enabled tax keys, labels, percentage rates, inclusive/exclusive pricing, and custom receipt label/value fields.
- Rates use integer basis points; calculations use integer minor currency units and a documented rounding rule. Menu subtotal stays separate from taxes and final payable amount.
- Tax line, rate, tax mode, receipt fields, and issuer profile are snapshotted when an order is accepted. Retrying the same request token returns the same order. Later settings edits do not change a placed order or its receipt.
- Restaurant settings routes enforce tenant membership and Owner/Manager permissions. Kitchen staff can download receipts but cannot edit tax settings. No tax amounts are accepted from guest input.

### Stage B — Thermal receipt and exports

- Guest bearer-token, verified custom-domain, and staff routes retain current tenant, role, entitlement, private-cache, and token privacy checks.
- Customer and staff can download a narrow thermal receipt as PDF and raster/vector image formats supported by the existing QR export stack.
- Receipt shows snapshotted business/order fields, item rows, tax breakdown, subtotal, and final amount. It does not claim statutory tax-invoice compliance without the issuer and transaction particulars required by applicable rules.
- Narrow-layout long names, multiple tax rows, custom fields, page/feed length, and currency formatting receive automated and visual PDF/image review.

## Ownership and interface

- Principal engineer `/root`: architecture, interface, journal, integration, MySQL verification, final push.
- Backend tax engineer `/root/tax_engine`: tenant tax/receipt models, migrations, integer calculation, order snapshots, focused tests. Owns no settings routes/views or receipt rendering.
- Receipt UI engineer `/root/receipt_ui`: owner/manager settings controller/routes/Blade UI, customer and kitchen tax breakdown, thermal PDF/image renderers and format links. Owns no tax/order migrations or order-placement calculator.
- QA `/root/receipt_qa`: independent GST requirements, rounding, idempotency, tenant/role/entitlement, snapshot immutability, image/PDF, and regression audit. No implementation edits.

Backend interface agreed: `RestaurantTax` rows with `key`, `label`, `rate_basis_points`, `active`, and `position`; `RestaurantReceiptField` rows with `key`, `label`, `value`, `active`, and `position`; an inclusive/exclusive restaurant mode; orders snapshot `tax_mode`, tax rows (`key`, `label`, rate basis points, taxable minor amount, tax minor amount), receipt fields, and issuer profile. `subtotal_minor` stays pre-tax; `total_minor` and `grand_total_minor` represent final payable amount. Existing zero-tax order behavior stays unchanged.

## GST source and product boundary

CBIC Rule 46 identifies invoice particulars including supplier name, address and GSTIN; a consecutive invoice number and date; description and HSN/SAC; taxable value, tax rate and tax amount; and place-of-supply information where applicable. Restaurant-configured keys and rates provide calculation flexibility but do not alone establish a compliant GST invoice. See [CBIC tax invoice rules](https://cbic-gst.gov.in/gst-invoice-rules.html). Tax names/rates remain under restaurant control; the application does not prescribe statutory rates.

## Verification and release

- Start commit: `4c45e5f`.
- Stage A implementation: `restaurant_taxes` and `restaurant_receipt_fields` are tenant-owned, rates use basis points, duplicate keys and aggregate active rates over 100% are rejected, and inclusive/exclusive amounts are calculated in integer minor units. Guest inputs cannot override taxes. Order placement locks current settings and snapshots each tax line, receipt field, profile, mode, and final amount. Historical totals are backfilled and `RestaurantOrder` defaults the new grand total from its existing final total.
- Stage A UI: owner/manager-only settings are linked in the restaurant sidebar when the receipt feature is active. The form manages legal name, address, GSTIN, state code, series prefix, phone, tax rows, and custom receipt fields. Changes affect new orders only.
- Stage B implementation: existing `.pdf` routes now produce 80 mm thermal-width PDFs; customer/staff pages expose PDF, PNG, and SVG. Guest bearer tokens, verified custom-domain scoping, staff roles, receipt entitlement, throttling, and private/no-store response headers remain enforced. Output reads order snapshots only.
- Verification: focused order, settings, kitchen presentation, and receipt tests passed **23 tests / 268 assertions** under the local PHPUnit configuration. This includes testing that stale tax settings do not change totals when `order_receipts` is no longer entitled. `vendor/bin/pint --dirty --format agent` and `git diff --check` passed.
- Full local suite: **225 passed / 227 tests**, with two existing errors in `RestaurantCatalogUpgradeTest` because the repository's `2026_12_08_145413_create_restaurant_tables_and_link_qr_codes.php` migration drops a foreign key by name, which SQLite does not support. `phpunit.xml` forces SQLite in local tests; CI is configured for MySQL 8.4. Local MySQL execution was unavailable because Docker socket access was denied and there is no MySQL client/service. Do not treat this SQLite run as MySQL verification.
- Visual output review: a generated thermal PDF was rendered and inspected at 80 mm width. The sample includes issuer details, GSTIN, long item text, tax base/rates/amounts, custom fields, subtotal, and total without clipping. The PNG thermal image was also inspected. Temporary review artifacts were removed.
- Independent QA disposition: no in-scope blocker. QA confirmed role and tenant gates, entitlement checks, snapshot immutability, integer math/rounding, aggregate rate cap, and PDF/PNG/SVG output. Format-specific custom-domain image tests are not present; those routes share the reviewed guest controller and tenant checks.
- Statutory GST invoice gap: the settings page and receipt clearly identify the current document as an order/tax receipt. Sequential financial-year invoice numbering, item HSN/SAC, recipient particulars, and place-of-supply handling are not implemented. Do not use this release as a claim that statutory GST invoices are issued.
- Implementation commit and push: [`a8c04eb`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/a8c04eb).
- Remaining staging handoff: verify the plan entitlement, configure the restaurant's actual tax and issuer details, then place a test order and download all three formats on Hostinger/PHP 8.5 with GD enabled. Capture the MySQL 8.4 CI result after push.
