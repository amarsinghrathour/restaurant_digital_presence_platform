# Sprint 35: Current feature inventory

## Scope

Create a maintainable, source-backed overview of the features currently present in Tableleaf so product, engineering, support and restaurant stakeholders can quickly understand system capability and boundaries.

## Owners and handoffs

- Principal engineer: consolidated the feature scope, documented implementation status/limits and reviewed route/plan behavior.
- Platform audit engineer: verified platform admin routes, plan assignment and support-ticket functionality.
- Restaurant workspace audit engineer: verified restaurant settings, catalog, staff, plan, support, ordering and receipt features.
- Independent guest/public QA reviewer: audited guest menu, QR, ordering, payment, tracking and receipt surfaces; called out non-implemented customer flows.

All audit agents were read-only. No source code or data changed.

## Deliverable

- [Current feature inventory](../features/current-feature-inventory.md)
- Covers platform administrator, restaurant users, guests, menus, website/theme, QR, plans/limits, support, premium table ordering, kitchen/payment/receipt flows, operations, explicit exclusions and source code map.

## Decisions

- Mark a capability implemented only when confirmed in current routes/models/controllers/views/plan definitions or a corresponding audited workflow.
- Mark plan-gated functionality separately from universally available guest browsing.
- Keep a distinct “not implemented” section to avoid implying WhatsApp, gateway payment verification, statutory GST certification, reservations, delivery, loyalty or inventory support.
- State verification scope plainly: route/code audit, not browser walkthrough or production smoke test.

## Verification

- `php artisan route:list --except-vendor`: succeeded; 141 registered application routes inspected.
- Audited plan feature definition and dependencies in `app/Domain/Plans/RestaurantPlanFeatures.php`.
- Audited role capability definitions in `app/Domain/Restaurants/RestaurantRole.php`.
- Independent platform, restaurant-workspace and guest/public reviewers returned no inventory-blocking gap.
- `git diff --check`: passed.
- PHPUnit: not run; this documentation-only change does not alter behavior.
- Browser/production verification: not run; explicitly out of scope for a current-feature inventory.

## Remaining risks

- Feature availability for an individual tenant depends on immutable plan assignment snapshot, restaurant preference, plan expiry and staff role; the inventory calls this out but cannot state each tenant's active configuration.
- The route-backed audit does not prove the configured production environment has credentials, DNS, email delivery or external services ready.
- Product status can change; update this inventory whenever a user-facing feature is released or retired.

## Commit

- Feature inventory: `a73506f` (`Document current Tableleaf feature inventory`).
- Remote: https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/a73506f
- Journal index update: committed in the follow-up record.
