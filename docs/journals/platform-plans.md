# Sprint 6 handoff · Platform plan administration

The platform Filament panel includes a separate Plans and limits page at `/platform/plans`. It manages the seeded Starter, Growth, and Enterprise records without a payment provider or subscription billing. Every limit is editable. A blank limit is unlimited; finite menus must allow at least the required default menu, and other finite limits may be zero.

Platform administrators can assign an active plan to a restaurant. The assignment locks the restaurant row, records a tenant audit event, and preserves existing restaurant records. Each assignment copies the plan name, description, and limits into an immutable restaurant snapshot. Future catalog edits do not change the assigned plan or enforcement; assigning a plan again explicitly refreshes the snapshot, even when the plan ID is unchanged. The page supports searching restaurants by name or slug and shows current usage against the assigned snapshot for menus, dishes, staff members and pending invitations, active QR codes, and custom domains.

Plan editing and assignment both require the platform guard, platform-admin status, and enrolled MFA. Assigning an inactive plan is rejected. Billing and payment collection remain disabled.

## Verification

The platform-plan feature suite covers platform authorization, plan editing, unlimited caps, restaurant assignment, immutable snapshots, limit enforcement, usage visibility, and rejection of inactive plans. The project uses MySQL 8.4 as its sole database CI target; local feature tests use the in-memory SQLite test connection.
