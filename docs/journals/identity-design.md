# Stage 1 identity design handoff

This proposal extends the existing Laravel guards, Filament panels and MySQL membership pivot. The platform guard remains independent from tenant authentication. Stage 1 changes require no permissions package.

## Roles and enforcement

Store one role per restaurant and user on `restaurant_user`. Backfill every existing membership to `owner` to preserve current access. Make later membership grants specify a role explicitly. An unknown role denies access. Treat this pivot as the source of authority on every request, including across existing sessions after revocation.

| Permission | Owner | Manager | Menu editor | Pricing manager | Viewer |
| --- | --- | --- | --- | --- | --- |
| View tenant workspace and drafts | Yes | Yes | Yes | Yes | Yes |
| Download QR for published menu | Yes | Yes | Yes | Yes | Yes |
| Create categories and dishes, edit dish content and availability, archive dishes | Yes | Yes | Yes | — | — |
| Change the price of an existing dish | Yes | Yes | — | Yes | — |
| Edit restaurant appearance and publish | Yes | Yes | — | — | — |
| Manage invitations and memberships | All non-owner roles | Menu editor, pricing manager and viewer only | — | — | — |

New dishes require an initial price. Allow menu editors to set it while creating a dish, and reserve later price changes for the pricing capability. Give pricing managers a narrow price-only endpoint and form. The existing dish-edit endpoint must check separately for a submitted price and reject unauthorized changes before any file or row changes. Show capabilities in Blade using the same policy used by the controller.

Resolve the restaurant through the caller’s membership, then authorize operations using a single tenant policy and scoped child record queries. Use 404 for a restaurant outside the caller’s memberships and 403 for an authenticated member without the capability. Use explicit guards and Laravel’s route/Blade authorization features. Keep platform administrators on the platform guard when performing platform actions.

Ownership grants originate in platform onboarding or verified self-service registration. Staff invitations cannot grant owner access. Prevent owner removal and role changes through generic staff endpoints. Handle any future ownership transfer through a dedicated transaction that grants the new owner before removing the old owner. Do not silently promote managers.

## Staff invitation lifecycle

1. An authorized owner or manager submits a normalized email address and target role. Check both the actor’s invite capability and the rank of the requested role. Store the restaurant, recipient, role, creating user, timestamps, a cryptographically random token digest and expiry. Send the raw token only in the invitation URL. The server determines the tenant and role from the persisted invitation.
2. Track pending, accepted, revoked and expired states. Send invitations after commit through Laravel mail. Provide an explicit resend that revokes the prior token and sends a fresh one. Serialize issuance and resend for the same restaurant and email so only one token remains redeemable. Mark invitation pages as sensitive and avoid logging the full URL or exposing it via referrers.
3. A GET presents the invitation. A CSRF-protected, rate-limited POST redeems it. Existing accounts must prove control of the matching account through the current authenticated session or the normal rate-limited web credential check. The latter is necessary for former staff with no current membership because Filament’s restaurant login is membership-gated. An invitee without an existing account creates a password during redemption. Receipt of the invitation verifies only the address stored on that invitation.
4. Recheck expiry, revocation and status under a row lock. Insert the membership, mark the invitation accepted and record the action in one transaction. If the account already has a membership, report the existing role without replacing it. Session changes happen after commit and the session ID is regenerated on sign-in.
5. Revocation detaches the membership and revokes any outstanding invitation for that restaurant and recipient. An existing user session can still access their other restaurants. Concurrent revoke and redemption must serialize on the same invitation or membership data so an invitation cannot quietly recreate access.

## Self-service registration and account recovery

Public restaurant signup collects the applicant’s restaurant and contact details. Use Laravel password hashing, validation and email verification. A verification flow must be reachable before a tenant membership exists. If using Laravel’s verified-user middleware, put the initial web login and verification outside the membership-gated Filament panel. Until verification, signup grants no tenant membership or publication ability.

After verified signup, create the restaurant and owner membership together. Reserve the slug through the existing unique index, convert concurrent conflicts into a validation error and ensure repeated verification does not create duplicate restaurants. Preserve current platform-assisted onboarding for existing owners and establish a separate plan to replace administrator-selected passwords with owner-controlled activation links. Signup and invite acceptance must not elevate an existing account solely because someone entered its email.

Use the Laravel password broker for account recovery with generic responses, throttling, expiring one-use tokens and session invalidation. Provide a restaurant reset path that never grants a platform session. Keep Filament platform MFA requirements on platform sign-in. Reuse the underlying user identity where applicable and document which account settings are shared across guards.

Record successful signup, invitation issuance/resend/acceptance/revocation, and role changes with restaurant ID, actor when authenticated, subject and timestamp. Store selected non-secret state changes only. Audit records and security events must exclude passwords, raw tokens, MFA secrets and recovery codes.

## Parallel ownership

| Workstream | Owned files and responsibilities | Interface |
| --- | --- | --- |
| Membership and authorization | Role enum, tenant policy, pivot migration and model relation updates, workspace controller/Blade integration, permission tests | Publish the role cases and policy capabilities first. Use the conventional `App\Policies\RestaurantPolicy` discovery path. |
| Invitations and staff administration | Invitation migration/model, domain lifecycle, staff forms and invitation acceptance controller/views, notification and concurrency tests | Consume the published role policy. Own privileged invitation and membership mutations. Add routes in a dedicated identity route file to avoid concurrent edits to workspace routes. |
| Signup and account recovery | Signup/verification and password reset domain/HTTP flows, notifications/views and tests | Consume the role enum and shared owner provisioning seam. Coordinate identity lookup and credential handling with invitation work. |
| Principal integration | Shared route registration, provisioning API, audit schema and contracts, final upgrade and security review, architecture/journal updates, commit and push | Freeze these interfaces before dependent code lands. Review changes to the existing guard configuration and run the integrated MySQL suite. |

## Release checks

- Upgrade a database with an existing owner and verify both panels continue their expected sign-in flows and that existing QR destinations resolve.
- Exercise each role at every affected write endpoint, including requests with mixed content and price fields. Run tenant access and revocation assertions against existing sessions, including a platform-only session.
- Verify invitation redemption for new accounts, existing members of other restaurants, and former staff with no current membership. Reject wrong email, expired, revoked and replayed tokens. Verify concurrency cannot duplicate memberships, elevate an existing membership or restore revoked access.
- Verify signup before and after email confirmation, existing-account email collisions, duplicate slugs, idempotent confirmation, password reset expiry and one-use behavior, and platform MFA after account recovery.
- Confirm audit attribution and secret redaction. Smoke test actual email delivery on staging before external release.

## Staff implementation handoff

- Entry points are registered by `routes/identity.php`. Owners and managers use `staff.index` with the restaurant slug. Invitation recipients enter through `staff.invitation.show` and redeem through `staff.invitation.accept` on the web guard.
- `ManageRestaurantStaff` serializes issuance, resends, revocation, role changes and redemption by locking the restaurant before membership writes. The `restaurant_invitations` table stores a unique SHA-256 token digest, the invitee email, the role and lifecycle timestamps. The 48-hour token is sent by the configured mailer after the database transaction. Delivery failures keep the invitation in the staff list for an explicit resend.
- Existing invitees prove control through their current web session or their password. Former staff can use this acceptance path without signing into the membership-gated Filament panel. Pending invitations are superseded on resend and preserved briefly for terminal status reporting. Existing memberships retain their current role if already present when the invitation is redeemed.
- Laravel stores the previous URL in its session for form validation redirects. Keep session encryption enabled in production and redact `/staff-invitations/{token}` paths in ingress, error reporting and application access logs. Successful invitation views send no-store and no-referrer headers. Use a configured SMTP-compatible mail transport in staging rather than the local log mailer.
- Run `php artisan test --compact tests/Feature/RestaurantStaffTest.php` for role ranks, tenant scoping, owner preservation, acceptance, authentication, expiry, resend and replay regressions. Run the same suite on the isolated MySQL release database to verify compatibility with the application engine. Staging email and an overlapping-request test remain release checks.
