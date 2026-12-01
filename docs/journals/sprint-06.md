# Sprint 6 · Plans, limits, and verified custom domains

Started 2026-12-01 from `4b9a49a`.

## Scope and ownership

| Engineer | Assignment |
| --- | --- |
| Plans core | Editable plan data, restaurant assignment, usage counts, transactional capacity enforcement |
| Platform UI | Separate authenticated platform-admin plan editor and assignment screen |
| Custom domains | Tenant domain management, DNS TXT ownership check, verified-host routing, Hostinger TLS state |
| Principal | Integration review, migration and limits tests on MySQL/MariaDB, production/deployment boundary |

The user selected plans and server-enforced limits with payments disabled. The application remains a Laravel monolith, using Blade and the existing Filament panels. There is no payment SDK, checkout flow, or billing credential. Existing restaurants receive a starter assignment through the migration and retain all data if a plan is downgraded. A limit blocks new records at the server-side write boundary.

Domain ownership and service availability are separate states. An unverified domain never resolves a restaurant. DNS ownership is proved with a tenant-specific TXT challenge. TLS readiness is a separate status that Hostinger must supply manually after hPanel has mapped the domain and issued HTTPS. The code must not claim TLS is provisioned.

## Sprint 6 verification and handoff

- Over-limit writes for menus, dishes, staff, active QR codes, and custom domains fail at their server-side write paths. Existing data is retained after downgrade; retiring a plan blocks new assignment while existing tenants retain their capped access.
- Plan editing and assignment require platform admin and MFA, write audit events, and preserve usage. Payments remain disabled.
- DNS ownership, custom host routing, tenant boundaries, TLS challenge signing, pinned requests, pending-claim expiry, and stable printed QR redirects have feature coverage.
- Full suites passed on SQLite, MySQL 8.4, and MariaDB 11.8: each run completed **115 tests and 1,266 assertions**. A MySQL 8.4 run exposed an overlong generated domain index name; it is now explicitly named within MySQL's identifier limit.
- Sprint 6 commit [`baac615`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/baac61520bfaca1c8200555169c5ffccb49ba03c) is pushed to `main`; [GitHub Actions](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/actions/runs/46702935637) passed.
- Hostinger hPanel instructions are in [custom-domains.md](custom-domains.md). Actual DNS, addon-domain mapping, TLS issuance, and deployment to the user's account remain staging tasks because no hosting account or domain credentials were supplied.

## Plans core contract and focused checks

The `restaurant_plans` table stores editable `name`, `slug`, `description`, `position`, `active`, and capacities `max_menus`, `max_dishes`, `max_staff`, `max_qr_codes`, and `max_custom_domains`. A `null` capacity means unlimited. The migration adds a non-null `restaurants.restaurant_plan_id`, assigns existing and new restaurants to Starter, and preserves their existing menu and catalog data. Starter begins at 3 menus, 100 dishes, 3 staff seats, 5 active QR codes, and no custom domains. Growth begins at 10, 500, 15, 50, and 1. Enterprise starts unlimited. These editable defaults do not enable payments.

`RestaurantPlanUsage::forRestaurant(Restaurant)` returns integer counts for `menus`, `dishes`, `staff`, `qr_codes`, and `custom_domains`. Staff usage includes non-owner members plus unexpired pending invitations. QR usage includes active codes. `EnforceRestaurantPlanLimit::ensureAvailable(Restaurant, string $resource, int $additional = 1)` rejects writes above the assigned active plan and reports validation errors under `plan_limit`. Callers serialize creates by locking the restaurant row in the same transaction. Lowering a cap does not delete or hide existing records; edits remain available while additional creates are blocked.

Plan-limit tests cover Starter assignment and legacy-row backfill, menu and dish HTTP write paths, pending invitation capacity, active QR capacity, domain capacity, existing-row preservation after downgrade, retired-plan behavior, and unlimited `null` limits. The migration fixture creates a restaurant before applying the plan migration and verifies backfill and new restaurant defaults.

## Security and operational decisions

- Starter slug and activation state are protected because registration depends on an active `starter` plan. Its capacities and display name remain editable.
- Plan capacity checks use a shared plan read lock and a tenant row lock, so the global plan catalog does not serialize writes across unrelated restaurants.
- TLS preflight sends a random nonce to the registered host and accepts only the matching app-key HMAC response. The cURL request is certificate-validated, pinned to one globally routable IPv4 address, bypasses proxies, does not follow redirects, and accepts at most the 64-byte proof. This proves the checked IPv4 path is reaching this Laravel deployment; it does not provision or monitor certificates.
- Pending, unverified hostname claims expire after 24 hours, cannot be verified after expiry, and are reclaimed during later domain creation. Verified domains remain reserved until an administrator removes them.
- Printable QR exports keep using the platform short-link host. Custom guest URLs are supported, but printed codes remain valid when a restaurant removes or changes its custom domain.

## Remaining staging acceptance

Before calling the product production ready, deploy to the Hostinger account, configure the production MySQL database and scheduled tasks, issue TLS for an actual restaurant hostname, verify domain routing, and scan a printed QR card on a phone. These require the account/domain owner and cannot be verified from the local workspace.
