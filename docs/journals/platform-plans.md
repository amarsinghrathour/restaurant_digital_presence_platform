# Sprint 6 handoff · Platform plan administration

The platform Filament panel includes a separate Plans and limits page at `/platform/plans`. It manages the seeded Starter, Growth, and Enterprise records without a payment provider or subscription billing. Every limit is editable. A blank limit is unlimited; finite menus must allow at least the required default menu, and other finite limits may be zero.

Platform administrators can assign an active plan to a restaurant. Each assignment starts a term using the plan's configured duration and copies the plan name, description, duration, and limits into an immutable restaurant snapshot. Future catalog edits do not change the active assignment; assigning the plan again explicitly refreshes its snapshot and expiry. The page supports searching restaurants by name or slug and shows current usage against the assigned snapshot for menus, dishes, staff members and pending invitations, active QR codes, and custom domains.

Restaurant owners and managers can request a higher-capacity upgrade or a lower-capacity downgrade. A superadmin reviews each request. Approval activates an upgrade immediately and starts its configured term. Approval of a downgrade freezes the selected plan snapshot and schedules it for the current term's expiry. The minute-level Laravel scheduler applies due downgrades only if the restaurant still has the same source assignment and expiry; a direct reassignment cancels stale requests. Rejection requires a reason visible to the restaurant. Expired terms block creation of plan-limited resources until the plan is renewed or reassigned. Legacy assignments with no known externally managed expiry remain active until a superadmin reassigns/renews them.

Plan editing and assignment both require the platform guard, platform-admin status, and enrolled MFA. Assigning an inactive plan is rejected. Billing and payment collection remain disabled.

## Verification

The plan feature suite covers platform authorization, plan editing, unlimited caps, assignment expiry, immutable snapshots, request/approval/rejection, tenant authorization, scheduler idempotency, expired-plan limits, usage visibility, and rejection of inactive plans. The project uses MySQL 8.4 as its sole database CI target; local feature tests use the in-memory SQLite test connection.
