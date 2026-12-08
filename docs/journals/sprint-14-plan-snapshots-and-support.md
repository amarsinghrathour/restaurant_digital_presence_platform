# Sprint 14 — Immutable plan assignments and support tickets

**Date:** 2026-12-08  
**Starting commit:** `5c6b024` (Sprint 13 journal update)  
**Status:** Complete and pushed.

## Goal

Let the platform administrator manage plan offers and assign them to restaurants without in-platform payment collection. Preserve each restaurant's assigned plan as a snapshot so future catalogue edits do not silently change its entitlements. Add a tenant-scoped restaurant support conversation and a platform-admin inbox for replies and resolutions.

## Delivery

- Added an additive, retry-safe migration that backfills each existing restaurant's assigned plan name, description and limits into `restaurant_plan_snapshot`. New restaurants capture the current Starter plan; explicit assignment refreshes a snapshot atomically and records an audit event.
- Plan enforcement and the platform usage display read the assigned snapshot. Plan catalogue edits apply to a restaurant only after a platform administrator reassigns a plan. Existing restaurant records are preserved; payments remain outside this application.
- Added support tickets and append-only messages. Restaurant members can open and follow requests only for restaurants they belong to; replying to a resolved request reopens it. Platform administrators can search/filter tickets, respond, resolve, and change status.
- Added platform-guard/admin/MFA checks, membership-scoped restaurant queries, input limits, escaped shared conversation rendering, support navigation, and contextual back links.
- Kept ticket activity order reliable using MySQL microsecond timestamps; whitespace-only and non-string submissions fail validation.
- No dependency changes and no payment processing.

## Ownership and review

- Principal integration: `/root`.
- Plan assignment snapshot implementation: `/root/plan_snapshot_impl` (bounded files; no commit).
- Support ticket implementation: `/root/support_tickets_impl` (new ticket/messaging files and navigation; no commit).
- Independent QA: `/root/plans_support_qa` (read-only review; checked immutability, MySQL precision, tenancy, panel authorization/MFA, reply ordering, validation and UI navigation).

## Verification

- `vendor/bin/pint --dirty --format agent` — passed.
- Focused plan-upgrade and support lifecycle/MFA tests — 7 tests, 67 assertions passed.
- `php artisan test --compact` — 154 tests, 1,647 assertions passed.
- `php artisan route:list --path=support --except-vendor --no-interaction` — all 8 restaurant and platform support routes registered.
- Applied all three additive migrations to the configured local MySQL database; `php artisan migrate:status --database=mysql --no-interaction` reports them as `Ran`.
- Ticket tables use `timestamps(6)` and model dates retain microsecond precision.
- Migration retry safety is covered for a partially applied snapshot column, and the MySQL schema upgrade completed successfully.
- Local feature tests use the in-memory SQLite configuration; the full hosted MySQL 8.4 CI run should be recorded after push.
- Sprint implementation commit: `eb5d066` (`feat: add immutable plan assignments and support tickets`), pushed to `main`.

## Remaining risks

- Support tickets currently have no email notifications or attachments; restaurant and platform users see updates in the authenticated inboxes.
- GitHub Actions status was not available from the local session; the hosted MySQL 8.4 workflow remains the remote verification gate.

## Handoff

Plan assignment code is in `app/Models/Restaurant.php`, `app/Models/RestaurantPlan.php`, `app/Domain/Plans/EnforceRestaurantPlanLimit.php`, and `app/Http/Controllers/PlatformAdminController.php`. Support entry points are `routes/support.php` and `app/Http/Controllers/SupportTicketController.php`; messages render through `resources/views/components/admin/support-thread.blade.php`. Migrations are `2026_12_08_044044_create_support_tickets_table.php`, `2026_12_08_044045_create_support_ticket_messages_table.php`, and `2026_12_08_044050_add_restaurant_plan_snapshot_to_restaurants_table.php`.
