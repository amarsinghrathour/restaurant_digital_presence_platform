# Sprint 36: WhatsApp transactional automation

## Scope and owners

- Principal engineer: Meta Embedded Signup integration, tenant/plan/security review, integration and release notes.
- Restaurant UI implementation: Blade connection settings screen.
- Messaging implementation: guest consent capture, after-commit order outbox and bounded Cloud API dispatcher.
- Webhook implementation: challenge verification, HMAC validation, idempotency, STOP suppression and status updates.
- Independent QA: order/payment regression suites on MySQL and code review.

## Implemented

- Added `whatsapp_automation` to immutable plan feature snapshots and restaurant opt-in settings. It defaults off.
- Added restaurant connection, consent audit and outbound message tables. Restaurant access tokens use Laravel encrypted casts.
- Added owner/manager WhatsApp settings, Meta Embedded Signup JS launch, session-bound one-use state, server-side authorization-code exchange, Graph asset verification, WABA webhook subscription and disconnect.
- Added optional E.164 guest phone and unchecked order-update consent at checkout. Consent is recorded transactionally with order creation.
- Added after-commit outbox records for order accepted, item ready, bill ready and staff-confirmed payment. Dispatcher checks the current plan, connection and latest consent before every send.
- Added bounded `whatsapp:dispatch-outbox` with retries and stale processing-row recovery; scheduled it once per minute.
- Added Meta webhook challenge validation, 1 MB payload cap, HMAC signature validation, tenant mapping, inbound message dedupe, STOP suppression and outbound status progression.
- Added deterministic 24-hour-window replies for `MENU`/`HELP`, `HOURS`, `STATUS <order number>` and `WAITER <order number>`. Order lookup requires the exact sender phone and restaurant order number; replies expose only portion progress.
- Added a tenant-scoped waiter handoff inbox for owners, managers and waiters, with request resolution from the restaurant workspace.
- Documented Meta app approval, Embedded Signup, webhook URL, approved templates and `.env` values in the README and `.env.example`.

## QA and verification

- `vendor/bin/pint --dirty --format agent`: passed.
- `git diff --check`: passed.
- `php artisan whatsapp:dispatch-outbox --help`: command discovered.
- `php artisan route:list --path=whatsapp`: eight settings, webhook and handoff routes registered.
- `php artisan view:cache`: passed.
- Isolated MySQL service verified as MySQL `8.4.11`, schema `tableleaf_test`.
- Focused regression suite on MySQL: `php artisan test --compact tests/Feature/RestaurantUpiCheckoutTest.php tests/Feature/RestaurantOrderWorkflowTest.php tests/Feature/RestaurantOrderReceiptTest.php` — **33 passed, 520 assertions**.
- Full MySQL suite: `php artisan test --compact` — **254 passed, 2,665 assertions** after updating legacy plan snapshot expectations for the new false-by-default feature.
- QA initially found an observer type error that caused guest order failures. Observer was guarded by model type; the focused suite passed on rerun.
- Added `RestaurantWhatsAppBotTest` for deterministic menu/human fallback, published hours, and the 24-hour reply window: **3 passed** on MySQL. OAuth callback, webhook HMAC/STOP and live Graph API delivery still require Meta-backed staging tests.
- Final full MySQL suite after bot tests: `php artisan test --compact` — **257 passed, 2,668 assertions**.
- Meta OAuth, WABA enrollment, real webhook delivery and template approval require the user's Meta app credentials/test business and remain staging acceptance checks.

## Remaining gaps and risks

- Inbound automation is intentionally deterministic. It does not use an LLM or handle arbitrary restaurant-specific questions; unknown messages return a fixed command menu.
- Message delivery needs Meta-approved templates with names, locale and positional parameters matching the configured payloads.
- Meta App Review/Tech Provider approval and public HTTPS callback must be completed before external restaurants can onboard. The README documents the required settings.
- Confirm the approved template body variables and locale match the configured payloads before live delivery.
- Recheck current Meta API version and Embedded Signup review requirements before staging because Meta can change them.
- Guest phone ownership is not independently verified; the feature relies on the guest entering a number and checking the explicit opt-in box. Add phone verification before high-volume or marketing use.

## Commit

- Implementation: `16c8970` (`Implement WhatsApp restaurant bot automation`).
- Remote: https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/16c8970
- Journal index follow-up: committed separately after this entry.
