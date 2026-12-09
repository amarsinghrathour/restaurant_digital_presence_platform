# Sprint 29 — Landing header actions

## Scope and acceptance

Remove duplicate sign-in actions and simplify access links on the SaaS landing page based on browser feedback.

- Keep exactly one Restaurant sign in action in the header and preserve its button styling.
- Keep the Start free registration button when public registration is enabled.
- Remove Platform admin links from the landing header and footer.
- Give authenticated restaurant members a clear direct path to their workspace.
- Keep public registration controls available only to guests.
- Cover guest, signed-in restaurant, and platform-only session states with regression checks.

## Owners and decisions

- Principal engineer `/root`: apply user steering, integrate template and regression coverage, run MySQL verification, and release.
- Independent audit `/root/header_cta_audit`: identify duplicate controls, confirm web-guard workspace route, and advise consistent authenticated destinations.
- Independent QA `/root/header_cta_qa`: verify state-specific header, hero, and footer links, registration visibility, and platform-guard separation.
- The duplicate was caused by a restaurant sign-in text link always being rendered next to a second sign-in button when public registration was closed. Keep the button and remove the redundant text link variant.
- Platform admin access remains available through its direct route; the landing page does not link to it.
- The web guard distinguishes restaurant sessions from platform sessions. A signed-in web user only receives workspace links if they have a restaurant membership; the named `/app` workspace route is protected by `auth:web` and opens the first restaurant membership by default.
- Signed-in restaurant members see “Open workspace” in the header, hero, and footer. Their landing page does not show the guest registration form, Start free button, or sign-in links.
- Platform-only sessions remain in the guest presentation state because they do not satisfy the restaurant `web` guard.

## Implementation

- `resources/views/home.blade.php`: render one button-styled Restaurant sign-in action for guests; switch authenticated restaurant members to “Open workspace”; remove Platform admin from the header and footer.
- `public/css/saas-landing.css`: remove the obsolete mobile-only Platform admin link rule.
- `tests/Feature/ExampleTest.php`: assert the header has one sign-in action for guests, the guest registration action remains when enabled, the signed-in restaurant owner receives three workspace links and no guest CTAs, and platform-only sessions remain separate.

## QA and verification

- Independent QA static review: **pass**. It confirmed the web guard/workspace route pairing, state consistency across header/hero/footer, guest-only registration, and separation from platform guard sessions.
- Focused MySQL auth and landing suite: **10 tests / 60 assertions passed**.
- Full MySQL suite: **233 tests / 2,322 assertions passed**.
- `vendor/bin/pint --dirty --format agent`: passed.
- `git diff --check`: passed.

Implementation commits: [`53c3506`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/53c3506) and [`dd742fd`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/dd742fd), pushed to `main`.
