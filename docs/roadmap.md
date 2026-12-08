# Tableleaf release roadmap

Tableleaf serves a platform administrator, restaurant staff with scoped permissions, and unauthenticated guests scanning a menu QR code. Keep the Laravel monolith, Filament administration, and a shared MySQL database. MySQL 8.4 stays the project default and Hostinger shared hosting provides MySQL. CI runs against MySQL 8.4. Keep printed QR destinations stable across slug changes and deployments.

| Stage | Deliverables | Evidence required before push |
| --- | --- | --- |
| 0. Engineering foundation | Architecture blueprint, release journal, repeatable local setup, MySQL CI, baseline risk review | Clean install and migrations on MySQL, existing flow and tenant tests pass, workflow syntax and repository checks pass |
| 1. Identity and tenancy | Verified restaurant registration and invitations, scoped staff memberships and role capabilities, password reset, platform MFA and lifecycle, audit attribution | Per-role checks at HTTP and Livewire entry points, revocation takes effect in an existing session, cross-restaurant IDs and uploads fail closed, upgrade tests preserve existing owners |
| 2. Menu and pricing | Multiple reusable menus, category/item ordering and archive, variants, taxes or currency display as configured, minor-unit prices and history, transactional bulk updates, time-zone-aware schedule and overrides | Import existing dishes into each restaurant’s default menu, clock-bound tests cover overnight and DST windows, concurrent price changes preserve history and failed batches roll back |
| 3. Public restaurant site | Server-rendered Laravel Blade restaurant homepage and menu, editable about/contact/gallery/hours/offers/legal pages, dietary filters and dish detail, SEO metadata and sitemap, image delivery | Old menu and QR URLs still resolve, HTML is useful with JavaScript disabled, mobile and keyboard flows pass browser tests, metadata and visibility respect each tenant, images have a measured transfer budget |
| 4. Theme studio | Six complete presets, colors, typography, layouts, responsive preview, versioned drafts/publications, rollback and authorized preview | Old configurations render with defaults, drafts stay private, preview and live renderers match, stale concurrent publish is rejected, invalid CSS tokens fail validation |
| 5. QR and analytics | Stable full-menu, table, and category links, destination management, SVG and printable PDF, privacy-minded scan events and tenant reports | Scan a printed code on a phone against staging, old links survive slug changes, invalid targets and rate-limited events behave predictably, retention cleanup and aggregation are tested |
| 6. Plans, domains and support | Editable plan offers and terms, tenant plan-change requests, immediate approved upgrades, downgrades scheduled at expiry, server-enforced limits, platform-managed assignment snapshots, usage visibility, verified custom domains and support tickets | Limits cover write routes and expired terms; assigned snapshots remain unchanged after catalog edits; upgrades require an active term; approved downgrades activate automatically at expiry; stale schedules cancel safely after reassignment; domains and support remain tenant-scoped |
| 7. Production readiness | Hostinger shared-hosting release, tested MySQL support, prebuilt assets, cron and bounded jobs, private storage, secrets, TLS, CI/CD, logs and alerts, backup and restore, rollback, load and accessibility testing | Staging soak and performance targets met, restore rehearsed, rollback exercised, security checklist signed off, production smoke test and incident ownership recorded |

## Order and compatibility

Each stage starts from the last verified main commit. Begin the next stage after the current stage is integrated and pushed. Agents can investigate later stages in parallel if they leave implementation files outside their assignment untouched. Changes that introduce production infrastructure, DNS records, or billing credentials require a real environment before those milestones can be accepted. Local work uses fakes and disposable databases.

- Apply additive schema changes first. Backfill in bounded batches where needed and prove the previous data shape still loads during rollout.
- Resolve restaurant context through a trusted membership or public restaurant identity. Store tenant ownership in database keys wherever records can be associated across tables.
- Preserve opaque QR keys and existing path URLs. Redirects may evolve independently of the physical code.
- Store monetary values as integer minor units with an explicit currency. Define pricing and availability decisions in domain code shared by admin and public entry points.
- Give each feature one accountable engineer and a principal reviewer. Update the architecture blueprint when a boundary, dependency, or operational requirement changes.

## Sprint journal and release gate

Use [the sprint journal](journals/README.md) as the release record. Record implementer, scope, migration behavior, verification, open risks, and commit URL for each stage. Before pushing, review the diff, run the full suite on MySQL, run stage-specific checks, and confirm the working tree excludes credentials and runtime data. Record remote CI separately from local checks. Reopen a stage if its gate fails.

Before declaring production readiness, validate identity and billing against the actual providers, run tenant-isolation and mobile browser checks, and exercise the production backup and rollback procedure. Production operation also requires the deployment target, service credentials, DNS access, and an identified incident owner.

## Hostinger deployment target

Production targets a PHP 8.5 website on Hostinger shared hosting. Render the public restaurant site with Blade and keep the two Filament admin panels separate within the same Laravel application. Customer HTML is rendered by PHP with small browser scripts for progressive enhancement. Use hPanel cron for Laravel scheduling. Verify the MySQL version and SSH/cron capabilities on the actual plan before production acceptance. Use `DB_CONNECTION=mysql` for Hostinger's MySQL service. [PHP configuration](https://www.hostinger.com/support/1575755-how-to-change-the-php-version-of-your-hosting-plan/) · [Hostinger database support](https://www.hostinger.com/support/which-databases-and-data-tools-are-supported-at-hostinger/) · [hPanel cron](https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/)

For the initial release, the user selected plans and limits with payments disabled. The platform administrator assigns plans. The QR sprint may add the PHP FPDF writer dependency for downloadable print cards.
