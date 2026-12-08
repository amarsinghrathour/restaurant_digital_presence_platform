# Sprint 16 — Controlled pilot hardening and launch assessment

## Outcome

**Code stage:** implementation complete, pending final QA and push.

**Release decision:** not ready for public launch. A controlled Hostinger client-review pilot is a viable next milestone after account-specific staging checks. The owner has selected India and Tableleaf as the operating name, and confirmed that transactional email is not yet available. Keep public registration disabled until mail delivery and public-facing policies have been reviewed.

## Scope and ownership

- Principal engineer: `/root` — release assessment, integration, security-header implementation, registration feature gate, CI dependency-audit step, final push.
- Product, security and operations reviewers: `launch_product_audit`, `launch_security_audit`, `launch_ops_audit` — independent launch-gap assessment; reports recorded in this handoff.
- QA: `sprint16_qa` — independent final review of routes, headers, pilot flow, and runbook consistency.
- File ownership: principal engineer owns all sprint 16 implementation and journal files. QA is read-only.

## Decisions

- Use an email-free, admin-provisioned client pilot before public signup. Keep `PLATFORM_PUBLIC_REGISTRATION_ENABLED=false` by default and gate all public registration endpoints, including signed-link display and confirmation.
- Keep local MFA optional per owner preference. The Hostinger production runbook requires MFA for platform administrators.
- Add baseline browser security headers globally. Preserve a route's stricter existing `Referrer-Policy`, and emit HSTS only for HTTPS requests.
- Add `composer audit --locked --no-interaction` to CI. The local advisory lookup could not reach Packagist because DNS resolution failed; no local advisory result is claimed.
- Do not draft final privacy or terms content without Tableleaf contact details, data-retention/hosting decisions, and legal review.

## Changes

- Added global `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, and `Permissions-Policy` headers, plus HTTPS-only HSTS.
- Added the public registration feature flag and closed create, submit, signed-link display, and confirmation routes by default.
- Added launch-readiness tests for disabled registration and baseline/HTTPS headers.
- Added locked Composer advisory checks to GitHub Actions.
- Corrected deployment and historical sprint documentation about MySQL support, MFA, and synchronous notifications; updated the Hostinger runbook for an email-free client pilot.

## Verification evidence

- PHP syntax check: passed for the registration controller.
- Full Laravel suite on the configured MySQL connection: 169 tests, 1,756 assertions passed after final QA coverage.
- `database.default`: `mysql`.
- `composer validate --strict --no-check-publish`: passed.
- `vendor/bin/pint --dirty --format agent`: passed.
- `git diff --check`: passed.
- `composer audit --locked --no-interaction`: unable to complete locally because `repo.packagist.org` did not resolve. CI is configured to perform the advisory check.
- GitHub Actions lookup: rate-limited (HTTP 403); remote CI status is unknown, not reported as green.
- Hostinger, DNS, mail, backup restore, rollback, and real-device QR checks have not been performed because no account-specific hostname/access or email transport is available in this workspace.

## Remaining release gates

### Before a client pilot

- Verify the actual Hostinger plan supports PHP 8.5, required extensions, MySQL, cron, private storage, and the intended webroot layout.
- Deploy to the owner's staging hostname, run migrations and smoke checks, enforce MFA for platform administrators, and record the account-specific evidence.
- Agree on a pilot privacy notice, access controls, sample-data policy, retention expectations, and manual support owner before using real customer data.
- Exercise private image uploads, the scheduler, QR downloads and scans, and at least one restaurant's complete mobile flow.

### Before public launch

- Configure and test transactional mail for registration, invitations, and password resets; define support ticket notification/response ownership.
- Obtain India-specific legal review and publish accurate Tableleaf privacy and terms pages. Verify the commencement status of applicable law at release time.
- Rehearse encrypted off-host database and upload backup restoration, plus code rollback against staging.
- Complete mobile, keyboard/accessibility, load/resource-limit, custom-domain/TLS, and monitoring/incident-owner checks.
- Confirm the CI run including Composer advisory audit is green and record its run URL.

## Handoff

The release runbook is [Hostinger shared hosting](../deployment/hostinger-shared.md); the overall gates are in the [release roadmap](../roadmap.md). Implementation commit: [`ef1732f`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/ef1732f).
