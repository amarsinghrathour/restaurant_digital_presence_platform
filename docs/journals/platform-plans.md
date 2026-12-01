# Sprint 6 handoff · Platform plan administration

The platform Filament panel includes a separate Plans and limits page at `/platform/plans`. It manages the seeded Starter, Growth, and Enterprise records without a payment provider or subscription billing. Every limit is editable. A blank limit is unlimited; finite menus must allow at least the required default menu, and other finite limits may be zero.

Platform administrators can assign an active plan to a restaurant. The assignment locks the restaurant row, records a tenant audit event, and preserves existing restaurant records. The page supports searching restaurants by name or slug and shows current usage against the selected plan for menus, dishes, staff members and pending invitations, active QR codes, and custom domains.

Plan editing and assignment both require the platform guard, platform-admin status, and enrolled MFA. Assigning an inactive plan is rejected. Billing and payment collection remain disabled.

## Verification

The platform-plan feature suite covers platform authorization, plan editing, unlimited caps, restaurant assignment, usage visibility, and rejection of inactive plans. Full MySQL and MariaDB sprint verification is recorded in the stage journal after integration.
