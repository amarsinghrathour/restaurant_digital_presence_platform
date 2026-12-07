# Sprint 13 — CI theme JSON key-order portability

**Date:** 2026-12-07  
**Starting commit:** `ef1cad3` (Sprint 12 journal update)  
**Status:** Fix pushed to `main` in [`3fbb636`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/3fbb636); MySQL-only CI pushed in [`9ba9954`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/9ba9954).

## Goal

Fix CI's failing `RestaurantHomeSectionsTest` without weakening its assertion that preview requests leave the published theme unchanged.

## Delivery

- Normalize only the top-level keys of the expected and persisted theme arrays before the strict equality assertion.
- Preserve strict comparisons for every value and retain ordering inside nested lists, including configured home-section order.
- Limit database CI to the project's selected MySQL 8.4 target and remove MariaDB from active CI and deployment guidance.
- No production code or dependency changed; the failure comes from database JSON object key order being reflected in PHP associative arrays.

## Ownership and review

- Lead implementation: `/root`.
- QA review: `/root/theme_ci_qa` (read-only); confirmed that the diff is key order and recommended top-level-only normalization.
- CI database audit: `/root/ci_db_matrix_audit` (read-only); confirmed the minimal MySQL-only workflow change and identified current runbook claims to update.

## Verification

- `vendor/bin/pint --dirty --format agent` — passed.
- `php artisan test --compact tests/Feature/RestaurantHomeSectionsTest.php` — 5 tests, 35 assertions passed.
- `php artisan test --compact` — 145 tests, 1,565 assertions passed.
- `git diff --check` — passed.
- Ruby YAML parser accepted `.github/workflows/ci.yml` after removing the MariaDB matrix entry.
- GitHub Actions MySQL 8.4 run after the MySQL-only workflow change — pending. The GitHub CLI could not retrieve run status because the unauthenticated Actions API returned HTTP 403 rate limiting.

## Remaining risks

- The local focused test does not reproduce the CI driver-specific key ordering, so database-independent behavior is covered by comparing the persisted associative object independent of top-level key order while preserving nested list order. Check the GitHub Actions status page when API access is available to confirm the final hosted result.

## Handoff

The assertion is in `tests/Feature/RestaurantHomeSectionsTest.php`, in the preview immutability test. The theme JSON cast is defined on `App\Models\Restaurant`.
