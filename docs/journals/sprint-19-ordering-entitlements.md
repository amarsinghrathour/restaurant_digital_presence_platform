# Sprint 19 — Premium table-ordering entitlements

## Scope and ownership

- Principal engineer: `/root` — plan design, integration, compatibility, MySQL verification, and stage release.
- Plan entitlement audit: `plan_entitlement_audit` — reviewed snapshot and capacity-comparison integration.
- QR and order entry audit: `qr_order_entry_audit` — reviewed customer/QR requirements and tenant safety.
- Kitchen workflow audit: `kitchen_workflow_audit` — reviewed status and shared-hosting constraints.
- QA: `sprint19_qa` — independently reviewed plan input, feature dependencies, assignment snapshots, scheduled changes, and comparisons.
- Starting commit: `701e8c4`.

## Product decisions

- The platform administrator assigns feature grants to plans. A restaurant setting can later opt in to a granted feature, but cannot enable features absent from its assigned immutable snapshot.
- Initial feature keys: `table_management`, `guest_ordering`, `kitchen_display`, `customer_order_tracking`, `order_receipts`.
- Dependencies: guest ordering requires table management; kitchen display, customer tracking, and receipts each require guest ordering.
- Current plans and old restaurant snapshots default to every new feature disabled. No existing restaurant gains premium access implicitly.
- Feature grants participate in plan upgrade/downgrade comparisons along with capacity.
- First-generation generated documents are order receipts, not statutory GST invoices. No payment processing is in scope.
- User confirmed: build order receipts first, not GST tax invoices.

## Verification and handoff

- `PlatformPlansTest`, `RestaurantPlanLimitsTest`, `RestaurantPlanLifecycleTest`, `RestaurantPlanUpgradeTest`, and `PlanChangeFlowTest`: 30 tests, 195 assertions passed.
- Full suite against a disposable MySQL 8.4 instance: 180 tests, 1,788 assertions passed. This covers the new JSON migration and verifies approved scheduled-downgrade feature snapshots survive plan-catalogue edits.
- `vendor/bin/pint --dirty --format agent`: passed.
- `composer validate --strict --no-check-publish`: passed.
- `git diff --check`: passed.
- Independent QA passed with no remaining blockers. The temporary MySQL test container and volume were removed.

Restaurant opt-in settings are grouped with table management in Sprint 20; later ordering sprints are specified in the [roadmap](../roadmap.md).

## Release

Implementation commit: [`d3f169b`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/d3f169b). The sprint journal index records this stage as pushed.
