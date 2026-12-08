# Hostinger shared hosting deployment

This runbook describes the production deployment for Tableleaf, a Laravel 13 application tested with PHP 8.5 and MySQL 8.4. It assumes an existing Hostinger shared-hosting account. Confirm the capabilities of that exact plan before scheduling a launch; no account-specific setting or live deployment has been tested yet.

## Confirm the hosting plan first

In hPanel, verify the selected site can use PHP 8.5 and provides every PHP extension required by `composer check-platform-reqs`. The current CI checks PHP 8.5 with `gd`, `intl`, `mbstring`, `pdo_mysql`, and `zip`; domain verification also requires `curl`. Confirm the PHP CLI used by SSH/cron uses the same version and extensions as PHP-FPM. Hostinger provides PHP version and extension information in PHP Configuration and PHP Info. [Change the PHP version](https://www.hostinger.com/support/1575755-how-to-change-the-php-version-of-your-hosting-plan/) · [Check PHP information](https://www.hostinger.com/support/1583467-how-to-check-the-php-information-of-your-website-in-hostinger/)

Also verify all of the following on the purchased plan:

- Whether SSH access and Composer are available. Hostinger documents SSH access separately by hosting plan. [SSH access](https://www.hostinger.com/support/1583645-how-to-enable-ssh-access-in-hostinger/)
- Whether cron jobs can invoke a custom shell command, the permitted frequency, execution timeout, and output retention. Current Laravel schedules require a once-per-minute invocation. Hostinger's cron interface uses UTC; account UI and quotas can change. [Cron job setup](https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/) · [Server capabilities](https://www.hostinger.com/support/which-server-capabilities-are-supported-at-hostinger/)
- The MySQL-compatible server version, host, port, database, user, connection limits, and whether the database is local to the web server. Store credentials only in the hosting environment or a private `.env` file. [Hostinger database support](https://www.hostinger.com/support/which-databases-and-data-tools-are-supported-at-hostinger/)
- Whether hPanel can set the site document root to the Laravel `public/` directory, how addon domains map to that directory, and whether filesystem symlinks are allowed.
- Disk, inode, PHP memory, upload-size, request-time, and database-size limits. Image uploads, image processing, and PDF generation need a staging check under the plan's limits.
- Whether an external transactional mail service can be configured. Registration links, invitations, and password resets must reach users before launch.

Do not launch on a plan that cannot run PHP 8.5 with the required extensions or invoke the Laravel scheduler every minute. Shared hosting does not promise a persistent queue worker; this app's current notifications are synchronous. If queued jobs are added later, add a plan-supported bounded worker or move the queue worker to a managed service before relying on those jobs.

## Build a release

Build on a trusted machine or CI using PHP 8.5 and Node versions compatible with the lockfiles. Do not run a production asset build on the shared host unless its Node version and resources have been verified.

Node is a build-time tool only. Vite compiles the existing Blade app's CSS, small browser scripts, and fonts into static files under `public/build`; the production server runs Laravel on PHP and does not run a Node service.

```sh
composer validate --strict --no-check-publish
composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader
composer check-platform-reqs --no-dev
npm ci
npm run build
```

Upload the release with its `vendor/` directory and generated `public/build/` directory, including `public/build/manifest.json`. Keep the generated Filament assets in `public/css/filament/`, `public/js/filament/`, and `public/fonts/filament/`; Composer's Filament post-autoload hook produces them, and Git intentionally ignores these output folders. Include the application source, migrations, `artisan`, and `public/` entry point. Exclude every `.env*` file, `.git/`, local logs, test databases, `node_modules/`, `public/hot`, `bootstrap/cache/config.php`, development dependencies, and any local user data. Never place `.env`, `vendor/`, `storage/`, or application source under the publicly served document root.

Prefer a release directory outside the webroot and configure the site document root to that release's `public/` directory. Keep `storage/` outside the webroot and persistent across releases. If the plan cannot configure this layout, confirm with Hostinger how to keep the whole project outside `public_html` while exposing only Laravel's `public/` files; update the copied public `index.php` paths to the private application directory and rehearse this arrangement before production. Do not make the project root public or rely on an unverified symlink workaround.

## Configure production settings

Create a private `.env` in the Laravel project root, outside the document root, with restrictive file permissions (for example, owner read/write only when the PHP process uses the same owner). Generate `APP_KEY` once for this environment, save it in the hosting secret store, and keep the same key through future releases and restores. Do not paste secrets into a cron command, ticket, or journal. Never use world-writable `777` permissions.

Set and verify these values with the real domain and database details from hPanel:

```dotenv
APP_NAME=Tableleaf
APP_ENV=production
APP_DEBUG=false
APP_URL=https://menu.example.com
APP_TRUSTED_HOSTS=localhost,127.0.0.1,::1,menu.example.com,www.menu.example.com
PLATFORM_MFA_REQUIRED=true
PLATFORM_PUBLIC_REGISTRATION_ENABLED=false
SCHEDULER_TRIGGER_KEY=<generated-256-bit-secret>

DB_CONNECTION=mysql
DB_HOST=<database-host-from-hPanel>
DB_PORT=3306
DB_DATABASE=<database-name>
DB_USERNAME=<database-user>
DB_PASSWORD=<database-password>

SESSION_DRIVER=file
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
LOG_CHANNEL=daily
LOG_LEVEL=warning
MAIL_MAILER=<configured-transactional-mailer>
```

`APP_TRUSTED_HOSTS` contains only the platform site's own host aliases. Restaurant custom domains are registered and verified in the application and must not be added as platform aliases. Do not trust forwarded host/protocol headers unless the reverse-proxy path is known and configured deliberately. Use `DB_CONNECTION=mysql` for Hostinger's MySQL service. Use the host, port, and version shown by hPanel rather than assuming `127.0.0.1`.

The default filesystem disk is private local storage rooted at `storage/app/private`. Keep this directory outside the document root, persistent across releases, writable by the PHP user, and included in the backup plan. Restaurant images are served through tenant-scoped Laravel routes. Do not run `storage:link` for the private disk.

If the hosting plan does not expose cron, configure the secured external trigger described in the [README](../../README.md#external-scheduler-trigger). Generate the key on a trusted machine, store it in Hostinger's private environment and the trigger service's secret store, and keep the endpoint on HTTPS. Never put the key in a URL or scheduled-task command.

## First deployment

1. Create the production database and user in hPanel. Grant only the database privileges needed by migrations and application writes. Record the displayed database host, port, version, and limits.
2. Install the release outside the webroot, create the private `.env`, set ownership/permissions for `storage/` and `bootstrap/cache/`, and confirm the web and CLI PHP configurations.
3. Point the platform hostname to the release's `public/` directory. Enable HTTPS and verify the certificate before setting `APP_URL` to the HTTPS origin.
4. Generate and securely store one app key if the environment has none. Run these commands from the project directory using the same PHP CLI binary that hPanel cron will use:

   ```sh
   php artisan key:generate --show
   php artisan about
   php artisan migrate:status
   php artisan migrate --force
   php artisan optimize
   php artisan route:list --except-vendor
   ```

   Copy the generated key into the private environment and keep it stable; never run key generation again on an existing environment. The private media disk does not use the public storage symlink. Do not run `migrate:fresh` or `migrate:rollback` on production.

5. Create the first platform administrator with the interactive Artisan command. Run it from an SSH terminal rather than a logged cron command, use a unique password, enroll MFA immediately, and verify platform access.

   ```sh
   php artisan platform:admin
   ```

6. Before public signup opens, configure a real transactional mail transport and deliver registration, invitation, and password-reset messages to controlled test mailboxes. During the email-free client pilot, keep public registration disabled and use platform-assisted onboarding instead.
7. Add the minute-level Laravel scheduler described below. Check the hPanel cron output after the first runs.
8. Run pilot smoke checks: platform login, platform-assisted restaurant onboarding and owner login, tenant role boundaries, menu create/edit, private image upload and delivery, scheduled price activation, QR SVG/PNG/PDF download, QR scan redirect, and error logging. After mail is verified and public registration is enabled, repeat the registration/invitation/password-reset checks. Test a custom domain only after DNS and TLS are configured.

## Controlled client-review pilot

The first Hostinger deployment can be a limited client-review pilot before public signup opens. Keep `PLATFORM_PUBLIC_REGISTRATION_ENABLED=false` so visitors cannot start a registration without working email delivery. Create each pilot workspace through the platform admin, use an owner-only account until staff invitations can be delivered, and share credentials through a secure out-of-band channel. Set `PLATFORM_MFA_REQUIRED=true` and enroll the platform administrator before putting the URL in front of clients. Public restaurant menus remain reachable for QR and guest-flow review; do not use private customer data until the pilot notice, access policy, and retention expectations are approved.

Record each pilot restaurant's reviewer, start/end date, expected feedback, and any sample data used. Monitor support tickets manually because they do not send email notifications. Before enabling public registration, configure and verify transactional mail, publish reviewed Tableleaf privacy and terms pages, define support ownership/response times, and complete the launch gates below. This pilot process does not replace the public-launch review.

## Scheduler and bounded background work

This app schedules expired registration and invitation cleanup daily, scheduled price activation every minute, and QR scan retention cleanup hourly. Add one custom command in hPanel on a once-per-minute cadence. Replace the placeholders with the real private project path and the verified PHP CLI path; retain output while staging so errors are visible.

```sh
cd /home/<account>/tableleaf && /path/to/php artisan schedule:run >> /home/<account>/tableleaf/storage/logs/scheduler.log 2>&1
```

Hostinger's current documentation places cron configuration in the website's Cron Jobs section and says schedules use UTC. Confirm the exact interface and quota for the account, then check output and `storage/logs/laravel.log`. Do not suppress output during staging. [Cron job setup and output](https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/) · [Review cron output](https://www.hostinger.com/support/5647075-how-to-check-the-output-of-a-cron-job-at-hostinger/)

The schedules are bounded commands and use overlap protection where concurrent execution could conflict. If a future feature adds queued jobs, configure a short-lived worker invocation only after confirming cron time limits, for example `php artisan queue:work database --stop-when-empty --max-time=45 --sleep=1 --tries=3`. Confirm the worker fits within the account's task limits; do not keep a daemon alive on shared hosting.

## Routine release and rollback

Use versioned releases outside the webroot when the plan permits them. Keep uploads, `.env`, and Laravel's maintenance file under persistent private storage shared by releases. Before every release, confirm the backup completed and can be read, prepare the new release completely, and test it against a staging copy of the production database and uploads.

1. Upload and verify the release artifact before changing the live document root.
2. Disable the hPanel scheduler and stop any configured queue worker. Wait for an in-flight scheduler/worker invocation to finish, then enable maintenance mode and allow active requests to drain. For an in-place update, keep the site in maintenance for the whole file swap and migration.
3. Run `php artisan migrate --force` once from the release directory. Migrations must be additive and compatible with the previous release until rollback risk expires.
4. Run `php artisan optimize` with the production `.env`, then switch the document root to the new `public/` directory or complete the rehearsed in-place swap. Ensure all releases share the same maintenance file and private upload path.
5. Run `php artisan up`, perform the short production smoke checks immediately over HTTPS, and inspect application logs. Re-enable scheduler/worker only after the release passes. If smoke checks fail, put the site back into maintenance and keep background work stopped while rolling back.
6. If code fails, switch back to the prior release and run `php artisan optimize:clear`, then `php artisan optimize`. Keep the expanded database schema and new columns in place unless a reviewed recovery plan explicitly proves reversal safe. Restore a database backup only when required to recover data and only after confirming the point-in-time and upload consistency.

Do not reuse a database snapshot from one release without restoring the matching private uploads. Do not automatically reverse migrations during a code rollback. Follow [backup and restore](backup-restore.md) for backup scope, retention, integrity checks, and the restore rehearsal.

## Launch gate and post-deploy monitoring

Do not call the app production-ready until the account owner has completed the Hostinger-specific verification below and recorded the evidence in the sprint journal:

- PHP 8.5, extensions, CLI/PHP-FPM parity, webroot isolation, file permissions, memory/upload/time limits, database version and connection details.
- HTTPS for the platform hostname; successful migration on a staging database clone; scheduled task output; transactional mail delivery; backup restore and code rollback rehearsal.
- Custom-domain DNS ownership and TLS preflight on a real hostname; QR scan of a printed card from a phone; browser checks at mobile size and with keyboard navigation.
- Production smoke checks, log review, resource usage and upload behavior under expected traffic, and an identified person responsible for monitoring and incidents.

Check hPanel's resource and cron output views regularly. Alerting must have a human recipient; a local log file alone is not an alert. Never enable `APP_DEBUG` on the public site to diagnose a production failure.
