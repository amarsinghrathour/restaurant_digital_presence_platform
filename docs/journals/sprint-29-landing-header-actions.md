# Sprint 29 — Landing header actions

## Scope and acceptance

Remove duplicate sign-in actions and simplify access links on the SaaS landing page based on browser feedback.

- Keep exactly one Restaurant sign in action in the header and preserve its button styling.
- Keep the Start free registration button when public registration is enabled.
- Remove Platform admin links from the landing header and footer.
- Cover both public registration states with regression checks.

## Owners and decisions

- Principal engineer `/root`: apply user steering, integrate template and regression coverage, run MySQL verification, and release.
- Independent audit `/root/header_cta_audit`: identify the duplicate controls and expected state-specific behavior.
- Independent QA `/root/header_cta_qa`: verify one header action per state and admin link removal.
- The duplicate was caused by a restaurant sign-in text link always being rendered next to a second sign-in button when public registration was closed. Keep the button and remove the redundant text link variant.
- Platform admin access remains available through its direct route; the landing page does not link to it.

## Implementation

- `resources/views/home.blade.php`: render one button-styled Restaurant sign in action; preserve conditional Start free; remove Platform admin from the header and footer.
- `public/css/saas-landing.css`: remove the obsolete mobile-only Platform admin link rule.
- `tests/Feature/ExampleTest.php`: assert the header has one restaurant sign-in label in both registration states and no platform-admin label or URL.

## QA and verification

- Independent QA static review: **pass**. Header has one button-styled restaurant sign-in action, Start free remains in the open state, and Platform admin is absent from header and footer.
- Full MySQL suite: **231 tests / 2,308 assertions passed**.
- `vendor/bin/pint --dirty --format agent`: passed.
- `git diff --check`: passed.

Implementation commit: pending push.
