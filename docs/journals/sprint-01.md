# Sprint 1 · Identity and tenancy

Started 2026-11-30 from `8c81605`.

| Engineer | File ownership and handoff |
| --- | --- |
| Principal | Platform MFA regression, audit persistence, integration and release review |
| Roles | Membership migration, operation-level capability enforcement, workspace forms and role tests |
| Staff | Staff page, invitation acceptance and revocation, role changes and invitation tests |
| Registration | Verified signup, restaurant password reset, signup tests and mail handoff |

The [identity design](identity-design.md) defines the initial role and invitation contract. Membership upgrades grant existing members the owner role, matching the prior all-access behavior. New invitations must use a validated role from a server-defined permission matrix. Management writes resolve current membership on each request.

## Integration checks

- Confirm the app and platform session guards remain separate, including when a single user is entitled to both.
- Verify the platform challenge with correct and incorrect authenticator codes, mandatory enrollment, and removal of a previously loaded administrator’s privileges.
- Verify tenant data isolation and role permissions at write routes, including retries and invalid inputs.
- Confirm signup and invitation token expiry and consumption, email delivery behavior, and audit attribution on MySQL.
- Verify the upgrade from existing membership records and run the whole suite in a separate test database.

## Integrated result

- [Role handoff](identity-roles.md) covers workspace capabilities and legacy roles.
- [Staff handoff](identity-design.md) covers invitation lifecycle, role changes and tenant access revocation.
- [Registration handoff](identity-registration.md) covers signed confirmation, native password recovery and environment setup.
- Platform admin authentication rejects invalid authenticator codes, requires enrollment, consumes recovery codes once and denies actions after privilege removal. Onboarding and staff lifecycle changes carry tenant audit attribution.
- Session payload encryption is now enabled in local and example configurations. Existing unencrypted sessions may require signing in again.

The full suite passed on MySQL 8.4 with 29 tests and 318 assertions. External mail delivery, trusted proxy behavior, concurrent workflows and production log redaction remain staging acceptance checks.

The [hosted MySQL workflow](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/actions/runs/46482375387) passed on the pushed identity commit.
