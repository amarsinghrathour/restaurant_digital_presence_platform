# Sprint 7 · Hostinger production readiness

Started 2026-12-01 from `192cead` after Sprint 6 and its GitHub Actions run passed.

## Scope and ownership

| Engineer | Assignment |
| --- | --- |
| Hostinger runbook | Shared-host deployment, PHP/CLI requirements, webroot isolation, release and rollback steps |
| Backup runbook | Manual database/media backup, off-host retention, integrity checks and restore rehearsal |
| Principal | CI asset build, MySQL target alignment, integration review and release gate |

## Decisions

- Hostinger's shared web plans provide MySQL. Use `DB_CONNECTION=mysql` for deployment. The MariaDB compatibility runs recorded below are historical only; Sprint 13 removed MariaDB from the supported CI matrix in favor of MySQL 8.4.
- Node is only the Vite build tool. It builds the app's existing static CSS, small browser scripts and font assets into `public/build`. Production runs the Laravel application with PHP and does not run Node or a separate frontend server.
- CI now uses a committed `package-lock.json`, installs with `npm ci`, and runs `npm run build`. The deploy guide requires uploading `public/build` in the release package.
- Keep `.env`, the Laravel source, `vendor/`, `storage/`, and private media outside the public document root. Serve only Laravel's `public/` directory. If the Hostinger plan cannot map the document root safely, confirm and rehearse an alternate layout before launch.
- Backups are manual/operator-managed. The repository does not claim to automate encryption, off-host retention, or restore execution.

## Verification

- `npm ci --ignore-scripts` completed with 97 packages installed and npm reported zero vulnerabilities.
- `npm run build` completed with Vite 8.4.0 and produced the manifest, CSS, browser script, and font assets in `public/build`.
- `composer validate --strict --no-check-publish` passed. `php artisan schedule:list` against disposable MySQL confirmed daily registration/invitation cleanup, minute-level price activation, and hourly QR retention cleanup.
- The PHP, MySQL 8.4 and MariaDB 11.8 feature suites each passed 115 tests and 1,266 assertions immediately before the Sprint 7 workflow/docs changes.
- The MariaDB 11.8 result is historical evidence and does not represent the current supported database target.
- The font plugin reported its optional `fontaine` fallback-metrics enhancement is unavailable; the production Vite build still completed successfully.
- GitHub Actions passed for [commit `58f50d3`](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/commit/58f50d3c6b7418e4826cd364c0212513dfc7a476): PHP 8.5 with MySQL 8.4 and MariaDB 11.8, including locked dependency installation, Node 24 asset builds, Pint, and the Laravel suite ([run 46708508142](https://github.com/amarsinghrathour/restaurant_digital_presence_platform/actions/runs/46708508142)). CI explicitly installs PHP's `curl` extension.

## Handoff documents

- [Hostinger shared-host deployment](../deployment/hostinger-shared.md)
- [Backup and restore](../deployment/backup-restore.md)
- [Release roadmap](../roadmap.md)

## Launch gate still open

Sprint 7's repository and CI work is pushed. Production readiness itself remains pending the live account and staging checks below.

No Hostinger account credentials, actual platform hostname, or restaurant hostname were provided to the workspace. The operator must verify the exact plan supports PHP 8.5 and required extensions, SSH/Composer or an alternate upload flow, a once-per-minute cron, the MySQL connection limits, private writable storage and the public-document-root layout. Live transactional email, custom-domain DNS and TLS, backup encryption/off-host retention, a restore rehearsal, rollback rehearsal, a phone scan of a printed QR, mobile/keyboard accessibility checks, expected-traffic performance and incident ownership also require the staging or production account. Do not describe the service as production-ready until those checks have evidence.
