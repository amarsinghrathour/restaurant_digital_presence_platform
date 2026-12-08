# Sprint 17 — External scheduler trigger and mail setup

## Scope and ownership

- Principal engineer: `/root` — API-key trigger design, integration, documentation, verification, and release.
- Implementation review: `scheduler_security_review` — read-only security review.
- Mail configuration review: `mail_docs_review` — read-only review against the installed Laravel mail configuration.
- QA: `scheduler_mail_qa` — independent read-only review of endpoint, tests, and documentation.
- File ownership: principal engineer owns all implementation, README, deployment, and journal files; reviewers are read-only.

## Decisions

- Provide an API endpoint for the user's deployed external trigger service. The service sends one HTTPS `POST` each minute with an `Authorization: Bearer` key.
- Store the 256-bit key in Hostinger's private environment and the trigger service's secret store. Compare keys with `hash_equals`; do not put secrets in URLs or logs.
- Fail closed with `503` if the key is missing/short, reject non-HTTPS or invalid credentials, and rate-limit to two requests per minute. Keep the route stateless and POST-only.
- The endpoint invokes Laravel `schedule:run`; Laravel decides which scheduled commands are due.
- Document mail transport values in the README. Provider-specific SMTP host, port, scheme, credentials, and verified sender must come from the chosen email provider. Keep `MAIL_MAILER=log` for local-only use and public signup disabled until real delivery is verified.

## Changes

- Registered the Laravel API route `POST /api/operations/scheduler/run`.
- Added bearer-key authentication middleware, HTTPS enforcement, throttling, and a controller that invokes only `schedule:run` and returns a minimal JSON result.
- Added `SCHEDULER_TRIGGER_KEY` to `.env.example` and documented generation, secret placement, config caching, endpoint headers, and trigger cadence in the README and Hostinger runbook.
- Added copyable SMTP settings and production mail validation instructions to the README.
- Added feature coverage for missing and invalid keys, HTTP rejection, successful dispatch, command failure, GET rejection, and rate limiting.

## Verification

- Focused `SchedulerTriggerTest`: 7 tests, 14 assertions passed.
- Full suite on the configured MySQL connection: 176 tests, 1,770 assertions passed.
- `vendor/bin/pint --dirty --format agent`: passed.
- `composer validate --strict --no-check-publish`: passed.
- `git diff --check`: passed.
- `php artisan route:list --path=api/operations/scheduler --except-vendor`: confirmed the POST route is registered at `/api/operations/scheduler/run`.
- Independent security and QA reviewers approved the implementation. QA identified Hostinger HTTPS termination/proxy recognition as a staging verification item; no Hostinger request has been run yet.

## Handoff and limits

- The external service must use HTTPS and store the bearer key as a secret. Alert on non-2xx responses and ensure its timeout can accommodate the scheduler request.
- The user has not provided the actual trigger vendor or mail provider. The documented SMTP values are a template, not live credentials or delivery evidence.
- Hostinger proxy/HTTPS behavior and trigger-service connectivity must be checked at staging before treating the scheduler as operational.
- Public registration must remain disabled until production mail delivery is verified to a controlled mailbox.

## Release

Implementation commit: [`85f20b8`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/85f20b8). The sprint journal index records this stage as pushed.
