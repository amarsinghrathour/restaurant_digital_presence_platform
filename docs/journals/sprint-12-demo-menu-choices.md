# Sprint 12 — Demo menu choice and dish photography

**Date:** 2026-12-07  
**Starting commit:** `1e8380b` (Sprint 11 documentation)  
**Status:** Implementation complete; final verification and push pending.

## Goal

Make the public restaurant demo menu useful for comparing menu presentation and food imagery by showing two dishes in every category with distinct photos.

## Delivery

- Added ten locally served demo dish photos under `public/images/demo/`, with a different image for each dish.
- Updated the sample catalog used by empty restaurant previews so each category contains two dishes, with separate images, prices, and descriptions.
- Expanded the local/testing-only `DemoRestaurantWebsiteSeeder` to provide two dishes in each of its five categories. `firstOrCreate` keeps repeated runs safe and existing tenant data is not overwritten.
- Added feature coverage for repeatable seeding, two dishes per category, distinct local image files, public menu rendering, and empty-theme preview samples.
- Kept the feature in Laravel and Blade; no runtime or frontend dependencies were added.

## Ownership and review

- Lead implementation: `/root`.
- Demo data audit: `/root/menu_demo_data_audit` (read-only); confirmed the real demo menu uses the guarded website seeder and remains tenant-scoped.
- Sample catalog audit: `/root/menu_variant_audit` (read-only); recommended adding dish choices rather than duplicating menu UI components for diners.
- Image and tenancy QA: `/root/menu_images_qa` (read-only); confirmed no tenant mutation path and identified the fallback behavior for unknown demo dishes.

## Verification

- `vendor/bin/pint --dirty --format agent` — passed.
- `php artisan test --compact tests/Feature/DemoRestaurantMenuTest.php tests/Feature/PublicRestaurantSiteTest.php tests/Feature/GuestThemeRenderingTest.php` — 15 tests, 236 assertions passed.
- `git diff --check` — passed.
- `php artisan config:show database.default` — `mysql` in the local application environment.
- Seeded the local MySQL demo twice to confirm repeatability.
- Browser review of `http://localhost:8000/r/tableleaf-demo/menu` confirmed five categories, two dishes per category, and visible dish photos.

## Remaining risks

- A newly added demo dish without an explicit sample mapping or uploaded photo falls back to the first sample photo. All ten seeded dishes have explicit unique photo mappings.

## Handoff

Demo sample definitions live in `app/Domain/Restaurants/RestaurantDesignSamples.php`; persistent local demo records are defined in `database/seeders/DemoRestaurantWebsiteSeeder.php`. Image files are under `public/images/demo/`. The feature tests are in `tests/Feature/DemoRestaurantMenuTest.php`.
