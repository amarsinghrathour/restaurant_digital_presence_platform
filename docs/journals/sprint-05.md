# Sprint 5 · QR destinations, print exports, and privacy-minded analytics

Started 2026-12-01 from `17d0ef9`.

## Scope and ownership

| Engineer | Assignment |
| --- | --- |
| QR management | Restaurant-scoped QR records, destination resolver, admin CRUD, archive and key rotation |
| Print exports | Add the approved FPDF package, QR SVG/PNG/PDF downloads, and a print-ready card |
| Analytics | Privacy-preserving scan records, tenant reports, aggregation, and bounded retention cleanup |
| Principal | Legacy redirect integration, review, cross-feature release gate, MySQL/MariaDB verification, deployment docs |

Preserve the public `/q/{key}` route and existing restaurant `qr_key` links. Managed QR keys remain opaque and independent of restaurant slugs. A stored key must fail closed if its code is archived or its target is unavailable. Scan recording is attached only to a successful redirect and must not block a guest if the analytics insert fails. Analytics must not retain raw IP addresses, full user agents, or full referrer URLs. Store only a daily app-keyed session pseudonym, coarse device category, and normalized referrer hostname.

The user approved FPDF for printable downloads and selected Hostinger shared hosting. The single Laravel app uses Blade views for the public restaurant experience and distinct platform and restaurant admin experiences. No separate React frontend is in scope.

## Release checks

- Exercise legacy and managed destinations after restaurant and menu slug changes, and reject cross-tenant, disabled, archived, or unavailable destinations.
- Verify the admin lifecycle requires tenant capability and explicit key rotation; ordinary edits preserve the public URL.
- Test route resolution, opaque key behavior, scan limits, privacy bounds, timezone/day aggregation, and retention cleanup on MySQL and MariaDB.
- Decode the generated QR target, inspect direct SVG/PNG/PDF downloads, and test a real print/phone scan in staging before production readiness.
- Run the full test suite on MySQL and MariaDB, Pint, migration upgrade checks, and the relevant browser smoke.

## Integration notes

QR management owns `RestaurantQrCode` and its resolver. Export rendering consumes the same model and resolver output; analytics records successful redirects through the public QR route. Do not change legacy QR semantics while the new record migration is introduced.

## Principal review notes and fixes

Managed default-menu and table destinations check the current default menu's enabled state and schedule before redirecting. A failing analytics insert is handled fail-open and logged without exception messages or database bindings. The analytics report is authenticated and rate-limited. Scan cleanup runs hourly in bounded batches and reports any remaining expired backlog. The default session driver is the encrypted local file store so public sessions do not persist request IP and user-agent metadata in the database session table. Hostinger production configuration must keep storage writable and review access-log retention separately.


## Verification evidence

- QR management, print export, and analytics tests pass together: 15 tests and 190 assertions on SQLite.
- The full PHPUnit suite passed on MySQL 8.4: 92 tests, 1,085 assertions.
- The full PHPUnit suite passed on MariaDB 11.8: 92 tests, 1,085 assertions.
- `vendor/bin/pint --dirty --format agent`, `composer validate --no-check-publish`, `node --check public/js/qr-print.js`, Blade view caching, scheduler listing, QR route listing, and `git diff --check` passed.
- SVG, PNG, and generated A6 PDF QR symbols decoded to the stable canonical `/q/{key}` destination. Two PDF proofs were inspected at 160 dpi.
- GitHub Actions completed successfully for `4b9a49a`: [run 46690071281](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/actions/runs/46690071281). A physical staging scan remains before broader production acceptance.
