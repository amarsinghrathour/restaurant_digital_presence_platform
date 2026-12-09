# Sprint 27 — SaaS landing page design alignment

## Scope and acceptance

Bring the Tableleaf product landing page in line with the supplied Stitch desktop and mobile design while keeping the application Laravel and Blade based.

- Use the reference palette, typography, spacing, hero structure, storefront previews, responsive layout, and branded footer.
- Keep all links and registration behavior connected to real named routes.
- When registration is closed, do not assume the local demo restaurant exists.
- When registration is open, submit the chosen slug to the registration flow and prefill it safely.
- Verify the landing and registration changes against MySQL, run independent QA, and record evidence.

## Owners and decisions

- Principal engineer `/root`: integration, production-safe route behavior, MySQL verification, review, and release.
- Landing implementation engineer `/root/landing_impl`: Blade landing markup, isolated stylesheet, local demo imagery, and route-aware claim form.
- Reference audit `/root/landing_reference_audit`: desktop/mobile structure and design contract.
- Independent QA `/root/landing_qa`: static acceptance review and findings.
- The landing page uses locally stored sample food imagery and a dedicated page stylesheet. It does not add a JS frontend or Node runtime requirement.
- New account registration remains controlled by `PLATFORM_PUBLIC_REGISTRATION_ENABLED`. The closed state links to the restaurant sign-in route rather than an environment-specific seeded demo.
- The URL prefix is `tableleaf.co/r/`, matching the platform's `/r/{slug}` public restaurant routes.
- The three-step strip is hidden at the mobile reference breakpoint.

## Implementation

- `resources/views/home.blade.php`: redesigned product hero, brand header, registration-state CTA, locally served storefront preview cards, and brand footer.
- `public/css/saas-landing.css`: responsive landing-only style system, focus states, skip link, reduced-motion support, and small-screen layout.
- `public/css/menu.css`: removed obsolete product landing styles.
- `app/Http/Controllers/RestaurantRegistrationController.php` and `resources/views/registration/create.blade.php`: normalize and prefill a safely bounded slug query value.
- `tests/Feature/ExampleTest.php` and `tests/Feature/RestaurantRegistrationTest.php`: cover closed and open registration states, real route wiring, slug prefill, and overlong-slug handling.

## QA and verification

- Independent static QA confirmed the closed and open registration paths, actual restaurant login/registration routes, `/r/` prefix, mobile strip behavior, and registration state assertions. Final disposition: **pass**.
- Focused MySQL suite: **12 tests / 121 assertions passed**.
- Full MySQL suite: **231 tests / 2,302 assertions passed**.
- `vendor/bin/pint --dirty --format agent`: passed.
- `git diff --check`: passed.
- A localhost browser preview was opened in Codex. Pixel comparison could not be independently captured because the available `wkhtmltoimage` engine does not support the landing stylesheet's modern CSS features and remote-font certificate retrieval failed. The supplied layout was instead checked against the desktop/mobile design contract and CSS breakpoints.

## Remaining risks

- Google Fonts use network loading with system fallbacks; typography may differ when the restaurant visitor has no network access.
- The registration URL prefix currently names `tableleaf.co`; update it if the production host changes before launch.

Implementation commit: [`76bdd82`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/76bdd82), pushed to `main`.
