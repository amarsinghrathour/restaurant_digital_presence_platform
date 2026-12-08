# Sprint 15 — Plan upgrades and expiry-based downgrades

**Date:** 2026-12-08
**Starting commit:** `c33e188` (Sprint 14 journal closeout)
**Status:** Complete and pushed.

## Goal and acceptance criteria

- Restaurant owners and managers can request a higher-capacity upgrade only while their current assignment is active.
- A superadmin can approve or reject each request; a rejection includes a reason visible to the restaurant.
- Approved upgrades apply immediately and receive a new term based on the selected plan's frozen duration and limits.
- Approved downgrades freeze the selected plan snapshot and become effective at the current assignment's recorded expiry.
- The scheduler applies due downgrades idempotently only when the source assignment and expiry are unchanged. Direct plan reassignment cancels old pending or scheduled requests.
- Expired assignments block creation of plan-limited resources until a plan is renewed/reassigned. Existing restaurant content is preserved.
- Payment collection remains outside Tableleaf; no payment provider or dependency is introduced.

## Delivery and decisions

- Added a configurable plan term (`duration_days`, default 30), restaurant `plan_expires_at`, and `restaurant_plan_changes` request/review history.
- Assignment snapshots now include the plan term. Existing rows receive the term length from their assigned catalogue plan but keep a null expiry because their external renewal date is unknown. The platform can record a term by reassigning/renewing the plan.
- Upgrade eligibility is based on capacity dominance across menus, dishes, staff, QR codes, and custom domains. The same comparison is rechecked on approval so a catalogue edit cannot change an upgrade into a downgrade.
- Restaurant change requests are tenant-scoped and limited to Owner/Manager roles. Platform review uses the platform guard, admin status check, and configured MFA redirect.
- Downgrade approval captures the current target offer snapshot and source plan/expiry. `plans:activate-scheduled` runs every minute; stale changes are canceled after reassignment or renewal.
- An expired term blocks additions through the shared plan limit service, including unlimited offers; existing content stays readable and can be edited where no new plan-limited resource is created.
- Shared plan-card styling moved to `public/css/tableleaf-admin.css`; restaurant and platform requests are Blade pages using the existing admin layout and components.

## Ownership and review

- Principal integration and product decisions: `/root`.
- Lifecycle migration, model, command, and scheduler tests: `/root/plan_lifecycle_impl`.
- Blade/admin pattern review: `/root/plan_ui_review`.
- Independent QA: `/root/plan_flow_qa`. Findings on preserving source plan IDs and expired-term capacity checks were fixed and re-reviewed with no remaining defects reported.

## Verification

- `vendor/bin/pint --dirty --format agent` — passed.
- Focused plan lifecycle, plan requests, existing plan behavior, and migration coverage — 26 tests, 180 assertions passed.
- `php artisan test --compact` — 165 tests, 1,730 assertions passed.
- `php artisan route:list --path=plan-requests --except-vendor --no-interaction` — three platform review routes registered; the complete plan route listing includes restaurant request routes.
- Two additive lifecycle migrations applied to the configured local MySQL database; `php artisan migrate:status --database=mysql --no-interaction` reports both as `Ran`.
- `php artisan schedule:list --no-interaction` confirms `plans:activate-scheduled` is scheduled every minute.
- Automated feature tests use the project's in-memory SQLite test configuration. The hosted MySQL 8.4 CI result must be recorded after push.
- Implementation commit: `c0f2a32` (`feat: add restaurant plan change requests`), pushed to `main`.

## Remaining risks

- Hostinger must invoke `php artisan schedule:run` every minute as documented in `docs/deployment/hostinger-shared.md`; otherwise approved downgrades remain scheduled until the next scheduler run.
- Existing assignments have no expiry inferred from their history. A superadmin must renew/reassign a plan to start a tracked term before a downgrade can be scheduled.
- No browser screenshot review was performed in this sprint; route-rendering and lifecycle behavior are covered by feature tests.
- GitHub Actions status was not available from the local CLI session; hosted MySQL 8.4 CI remains the remote verification gate.

## Handoff

Restaurant flow: `app/Http/Controllers/RestaurantPlanController.php`, `routes/plan-changes.php`, `resources/views/plans/restaurant-index.blade.php`. Superadmin review: `app/Http/Controllers/PlatformPlanChangeController.php`, `resources/views/plans/platform-requests.blade.php`. Term enforcement is in `app/Domain/Plans/EnforceRestaurantPlanLimit.php`; scheduled activation is `app/Console/Commands/ApplyScheduledRestaurantPlanChanges.php`. Migrations are `2026_12_08_060328_add_duration_days_to_restaurant_plans_and_expiry_to_restaurants_table.php` and `2026_12_08_060329_create_restaurant_plan_changes_table.php`.
