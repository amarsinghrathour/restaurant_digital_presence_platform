# Sprint 34: WhatsApp automation product and architecture spike

## Decision requested

Should Tableleaf offer an optional WhatsApp integration for higher-tier restaurants? The spike recommends a constrained, restaurant-owned WhatsApp Business integration, starting with transactional service and a deterministic guest helper. It does not recommend a free-form AI ordering bot as the first release.

## Product finding

WhatsApp can extend Tableleaf's existing table-order workflow: guests place and add to orders in the web experience; the restaurant kitchen prepares and serves portions; the restaurant requests the bill; the guest pays through the existing UPI flow or directly to staff; staff verifies and records payment. WhatsApp should provide timely updates and a convenient path to information or a waiter. Tableleaf remains the system of record.

### Candidate automation portfolio

| Priority | Automation | Product value | Recommendation |
| --- | --- | --- | --- |
| Pilot | Order accepted and selected progress updates | Reduces repeated "where is my order?" questions | Send only a small set of meaningful milestones, configurable by restaurant |
| Pilot | Guest commands for menu, hours, location and current order status | Gives guests quick answers without staff interruption | Deterministic answers from published restaurant data; order lookup through an expiring signed link |
| Pilot | Request a waiter / human handoff | Makes service requests visible and actionable | Create a staff-visible task/alert and show an after-hours or fallback contact |
| Pilot | Bill ready and receipt link | Connects the dine-in service lifecycle | Link to the existing protected bill/receipt experience; never attach payment proof by default |
| Pilot | Payment recorded confirmation | Closes the loop after staff verifies payment | Trigger only from the canonical staff-confirmed payment state |
| Later | FAQ answers for menu and policies | Reduces common staff questions | Ground answers in restaurant-managed content; escalate allergens, uncertainty and complaints to a person |
| Later | Post-visit feedback | Collects service quality signals | Separate customer preference and message purpose; keep frequency capped |
| Later | Repeat-visit offers and win-back campaigns | Potentially improves retention | Separate marketing permission, template approvals, unsubscribe/suppression, budget caps and campaign controls |
| Later | Reservations, waitlist, loyalty and inventory alerts | Broader operational value | Requires product/data models that do not currently exist; validate separately |

## Recommended first release

### Merchant and customer setup

- Each restaurant connects its own WhatsApp Business number and business account. Do not make one shared Tableleaf number speak as every restaurant.
- Keep the existing public restaurant WhatsApp contact field separate from API connection credentials and connection health.
- Gate the integration behind an immutable plan feature, initially `whatsapp_automation`. Keep marketing automations as a separate future entitlement.
- Ask for the guest phone number only when needed. Offer a separate, unchecked opt-in for order/service updates, explain the sender and message types, record its evidence, and provide an easy STOP/withdraw path. Ordering must still work when the guest declines.

### Pilot messages and bot behavior

- Approved utility templates for business-initiated messages where required; candidate events are order accepted, selected preparation/ready milestones, bill ready, and staff-confirmed payment.
- Avoid sending every item transition by default. Let a restaurant choose a small, understandable set of milestones to reduce noise and messaging cost.
- Within a valid customer service window, support bounded commands such as `menu`, `hours`, `status`, and `waiter`. Keep answers deterministic and tenant-scoped.
- Never create, change, cancel, or mark an order paid from a chat reply in the first release. Link to the existing guest portal for order additions, bill viewing, UPI QR, and tracking.
- Show a human escalation path in automation, record handoff failures, and provide a fallback phone/web contact.

## Platform policy and cost constraints

The current WhatsApp Business policy requires permission before contacting a person, honoring opt-outs, approved templates to initiate conversations, and template-only messages outside the 24-hour customer-service window. Automation during the window must expose clear, prompt human escalation. Meta policy can change; re-check it and the current rate card when implementation starts. See [WhatsApp Business Policy](https://whatsappbusiness.com/policy/) and [Meta WhatsApp Platform pricing](https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing).

Meta's currently published pricing is per delivered business-to-user message, varying by category and recipient market; user-to-business messages are not charged by Meta. As of October 1, 2026, Meta documents 1,000 free delivered service messages per month for each business phone number, after which service messages are billed; this allowance does not cover all message categories. Eligible India business portfolios must migrate WhatsApp Messaging accounts to INR by December 31, 2026 to avoid delivery disruption starting January 1, 2027. These rules and rates are volatile: do not hard-code rates into plan definitions. Before a pilot, obtain the current India rate card and selected provider's fee/support terms. Make the cost payer explicit: preferred initial model is restaurant-owned account/billing with Tableleaf providing connection and usage visibility. If Tableleaf resells messaging, enforce a monthly tenant cap, warn before exhaustion, and offer a hard stop rather than unbounded spend.

WhatsApp Business policy says restaurants/Tableleaf remain responsible for applicable notices, permissions, privacy policy and local law. Treat phone numbers, consent evidence and message content as personal data. Store purpose, consent wording/version, source and time; minimize content retention; restrict staff access; support withdrawal/deletion; and have counsel validate India DPDP applicability and respective restaurant/Tableleaf roles before public rollout. This spike is product guidance, not a legal determination.

## Architecture fit and operational constraints

The Laravel/MySQL application already has suitable canonical events: guest order placement, per-line progress transitions, bill request and staff payment verification. It also has plan feature snapshots and tenant-scoped settings. The existing restaurant WhatsApp field is only public contact data; there are no provider credentials, consent records, message delivery records, webhooks or bot today.

Recommended implementation boundaries:

1. Add versioned migrations for tenant connection state, encrypted provider credentials/references, consent/suppression history, outbound message outbox, inbound webhook/event dedupe, delivery attempts and provider message IDs. Never log access tokens or retain more raw chat than needed.
2. Emit messages only after the order transaction commits. Use idempotency keys per tenant/event/recipient/template; retry transient errors with bounds and dead-letter visibility. WhatsApp outage/rejection must not block guest ordering or kitchen work.
3. Verify Meta webhook challenge and request signature, bind provider phone-number IDs to exactly one restaurant, rate-limit endpoints, deduplicate replayed events, and enforce tenant isolation. Phone number alone is not authorization to read an order; use a signed, expiring order-scoped link or another verified binding.
4. For a webhook, persist and acknowledge quickly, then handle only bounded deterministic intents. Do not wait for the minute scheduler for interactive guest replies. Test whether synchronous bounded processing fits Hostinger shared-host limits; move processing to a managed worker if latency, traffic or retry behavior requires it.
5. Existing Hostinger deployment uses an externally triggered once-per-minute scheduler and does not run a persistent queue worker. That can support bounded outbox dispatch for non-urgent outbound notifications only if measured delivery latency is acceptable. It is not sufficient for a responsive conversational bot unless the webhook processes replies inline or a separate worker is provided. Keep provider/webhook infrastructure separate from the existing scheduler API-key endpoint.
6. Provide a restaurant-visible connection health, consent, usage/cost, failed-message and handoff view, with a platform-admin support/revocation path.

Meta documents Tech Provider verification, app review/permission access and Embedded Signup for a SaaS platform onboarding other businesses. Meta Cloud API with Embedded Signup is the preferred long-term integration target if Tableleaf is prepared to own that app-review, onboarding and support burden. For an initial pilot, compare a Meta-listed Solution Provider against direct Cloud API using merchant-owned accounts. Select only after confirming Indian onboarding, number migration/coexistence, template management, per-message and platform fees, data processing terms, webhooks, support SLA, and account ownership. Existing Business App number coexistence must be tested with a real merchant number before it is promised. Avoid unofficial WhatsApp Web automation libraries. See [Meta Tech Provider requirements](https://developers.facebook.com/docs/development/release/tech-providers/) and [Cloud API overview](https://developers.facebook.com/documentation/business-messaging/whatsapp/overview/).

## Staged delivery plan

| Stage | Scope | Exit evidence |
| --- | --- | --- |
| Spike (this journal) | Validate user value, policy, repo fit and deployment constraints | Product decision, MVP boundaries, risk list and pilot scorecard recorded |
| 1. Provider and pilot readiness | Select provider/onboarding, secure test number, approved templates, privacy review, restaurant interviews, usage budget | Demo works with provider sandbox/test recipient; operating and cost model documented; counsel/privacy review signed off |
| 2. Transactional foundation | Plan gate, restaurant connection/health, consent and suppression, outbox, signed/idempotent webhooks, status callbacks, scoped links | MySQL tests prove tenant isolation, opt-out, idempotency, retries, disabled-plan behavior and no core-flow coupling; verified manual staff fallback |
| 3. Controlled restaurant pilot | Accepted/progress/bill/payment updates, status/menu/hours/waiter commands, staff handoff | Two or three restaurants complete end-to-end pilot with monitored costs, quality, opt-outs and support coverage |
| 4. Scale or stop decision | Analyze usage, complaints, costs, delivery latency and staff outcomes; add FAQ/feedback only if metrics justify it | Product review authorizes expanded rollout or turns feature off with data-retention and number-disconnect plan |
| 5. Optional engagement automations | Marketing, repeat visits, reservations, loyalty or inventory work as separately scoped products | Separate consent/purpose, budget/capacity and domain model reviews for each automation |

## Acceptance criteria for implementation handoff

- No WhatsApp message is sent without current recipient permission and an enabled, valid tenant integration; STOP/withdrawal suppresses all applicable future sends immediately.
- Utility and marketing purposes are separately configurable and auditable. Business-initiated messages use the correct approved template; free-form replies respect the customer-service window.
- Duplicate, replayed and out-of-order webhooks cannot duplicate messages or regress order/payment state. Signature failure, unknown phone-number ID and cross-tenant lookup fail closed.
- Message payloads are derived from canonical order snapshots/current state, never from untrusted chat claims. A payment is marked paid only by the existing staff verification flow.
- WhatsApp/provider downtime, rate limits or template rejection never block order placement, kitchen transitions, billing or in-person payment. Retries are bounded and failures are visible.
- Signed guest links are unguessable, expire and expose only the intended order data. No chat identifier by itself authorizes order access.
- Plan disable/downgrade, merchant disconnect, number reassignment, credential revocation and tenant deletion stop sends and have documented data cleanup behavior.
- Per-tenant usage caps, warnings and cost reporting are enforced before paid pilot traffic; failed sends and opt-outs have clear operator visibility.
- Unknown intent, allergen questions, complaints, payment disputes and unavailable staff handoff are escalated without invented menu/order facts.

## Pilot scorecard

Measure delivery success and p50/p95 latency, guest opt-in rate, status-link use, waiter handoff completion time, repeat order-status questions, staff workload, bill/receipt link opens, per-order and per-restaurant message cost, template rejection, STOP/block/complaint rates, and guest/staff satisfaction. Pre-agree guardrails and pause criteria with pilot restaurants before enabling sends; do not set arbitrary universal targets before the baseline interviews.

## Roles, review and verification

- Product/principal engineer: spike ownership, recommendation, scope and later integration review.
- Repo-fit engineer: mapped current plan/order/scheduler integration points; no code changes.
- Independent QA/product reviewer: reviewed policy, consent, privacy, payment boundary and failure-mode acceptance gates; no code changes; no blocker to proceeding with the spike recommendation.
- Market research engineer: official platform/provider and India pricing comparison requested; attach final findings before selecting a provider.
- Code/schema changes: none in this spike. Automated tests and browser verification are not applicable; no PHPUnit suite was run.
- Repository status at spike start: clean at `bd58040` on `main`. Commit and remote push are recorded below when the journal is integrated.

## Open risks and follow-up

- Provider selection, merchant number migration/coexistence, account ownership and charges remain undecided pending source-backed comparison and pilot merchant input.
- In particular, confirm India billing localization with the chosen account owner before year end: eligible account portfolios must migrate to INR by December 31, 2026.
- Shared hosting's synchronous webhook limits and external trigger reliability require a deployment spike before implementation acceptance.
- Confirm applicable India privacy requirements, terms, retention schedule and processor/controller responsibilities with counsel.
- Template classification/approval, policy requirements and pricing can change; verify at provider selection and before launch.
- Voice, AI-generated answers, customer order creation from chat, chat-based payment proof, campaigns and automated promotions are explicitly outside the first release.

## Commits

- Spike journal: `c82cd61` (`Document WhatsApp automation product spike`).
- Remote: https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/c82cd61
- Sprint index links to the spike commit.
