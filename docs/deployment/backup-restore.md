# Tableleaf backup and restore runbook

This runbook describes a manual backup procedure for the current Laravel application on Hostinger shared hosting. It is not an automated backup service. Confirm hPanel's own database/file backup features, retention, and restore limits for the actual plan; keep an independent encrypted copy outside the Hostinger account.

## What to protect

- The MySQL or MariaDB database, including restaurant records, menus, staff memberships, QR keys, plan assignments, domain verification state, and audit data.
- `storage/app/private`, which contains tenant media served through authorized Laravel routes. Also include `storage/app/public` if it contains deployed data.
- The exact release source/commit and production `.env` values, especially `APP_KEY`, `APP_URL`, `APP_TRUSTED_HOSTS`, and database connection settings. Keep `.env` and the app key in an encrypted secrets manager; do not place them in a web-accessible backup archive.
- Custom-domain DNS records and hPanel domain/TLS configuration notes. These are external to the database backup.

Do not treat `public/storage` as a separate source of truth; it is a link to `storage/app/public` when `storage:link` is configured. Do not include generated cache files or `vendor/` as the only copy of the application. Keep source and dependency lock files in Git.

## Before first launch

1. Verify SSH access, `mysqldump`, `mysql`, `tar`, `gzip`, `sha256sum`, and `realpath` on the actual hosting plan. If SSH or a command is unavailable, use hPanel/phpMyAdmin's database export/import and file manager only after checking its size and timeout limits. Run the shell commands below in one Bash session so `set -euo pipefail` stops the procedure at the first failed command.
2. Create a private backup directory outside the document root, for example `/home/ACCOUNT/private-backups/tableleaf`. Confirm a web request cannot read it. Restrict it to the hosting account (`chmod 700` on Unix-like SSH access).
3. Choose and record a recovery point objective (maximum acceptable data loss), recovery time objective, retention schedule, and an operator who can obtain the decryption key. A reasonable initial policy is daily copies retained 14 days and monthly copies retained 6 months, adjusted for storage and plan limits.
4. Enable Hostinger's available backup feature as a second recovery path, but do not assume it copies data off-account or provides a tested point-in-time restore.
5. Encrypt and authenticate the database and media archives before copying them off-host. Store encryption keys separately from the backups and `.env`; test that the named recovery operator can retrieve them.

## Create a consistent manual backup

The database dump uses InnoDB's transaction snapshot. To keep it consistent with media files, briefly stop all writes while the dump and file archive are created. Schedule this during a quiet window and communicate the maintenance period.

1. Set shell variables to the private project path outside the webroot and database name. Do not put database passwords in a command argument or shell history.

   ```bash
   set -euo pipefail
   APP_ROOT=/home/ACCOUNT/apps/tableleaf/current
   BACKUP_DIR=/home/ACCOUNT/private-backups/tableleaf
   DB_NAME=tableleaf
   DB_HOST=MYSQL_HOST_FROM_HPANEL
   DB_USER=MYSQL_USER_FROM_HPANEL
   RELEASE_ID=REPLACE_WITH_RELEASE_SHA
   BACKUP_ID="${RELEASE_ID}-$(date -u +%Y%m%dT%H%M%SZ)-$$"
   umask 077
   mkdir -p "$BACKUP_DIR"
   ```

2. In hPanel, temporarily disable the scheduled Laravel cron entry. Stop any queue worker process if one is configured. Put Laravel into maintenance mode and wait for active requests to finish.

   ```bash
   cd "$APP_ROOT"
   php artisan down --retry=60
   ```

3. Export the database. The command prompts for the database password. Use the actual Hostinger database host and username. With phpMyAdmin, export the complete database as SQL and preserve the same maintenance window.

   ```bash
   SQL_TEMP="$BACKUP_DIR/tableleaf-$BACKUP_ID.sql.tmp"
   mysqldump --host="$DB_HOST" --user="$DB_USER" --password \
     --single-transaction --no-tablespaces \
     --default-character-set=utf8mb4 "$DB_NAME" \
     > "$SQL_TEMP"
   gzip "$SQL_TEMP"
   gzip -t "$SQL_TEMP.gz"
   mv "$SQL_TEMP.gz" "$BACKUP_DIR/tableleaf-$BACKUP_ID.sql.gz"
   ```

4. Archive media while requests and jobs remain stopped.

   ```bash
   MEDIA_TEMP="$BACKUP_DIR/tableleaf-media-$BACKUP_ID.tar.gz.tmp"
   if [[ -L "$APP_ROOT/storage/app/private" ]]; then
     echo 'The private media root is a symlink; resolve it and use a reviewed matching restore procedure.' >&2
     exit 1
   fi
   MEDIA_PATHS=(storage/app/private)
   if [[ -L "$APP_ROOT/storage/app/public" ]]; then
     echo 'The public media root is a symlink; resolve it and use a reviewed matching restore procedure.' >&2
     exit 1
   fi
   if [[ -d "$APP_ROOT/storage/app/public" ]]; then
     MEDIA_PATHS+=(storage/app/public)
   fi
   tar -C "$APP_ROOT" -czf "$MEDIA_TEMP" "${MEDIA_PATHS[@]}"
   tar -tzf "$MEDIA_TEMP" >/dev/null
   mv "$MEDIA_TEMP" "$BACKUP_DIR/tableleaf-media-$BACKUP_ID.tar.gz"
   ```

   Keep `storage/app/private` in every backup because current restaurant images use this private disk. The optional public disk is included only when it exists.

5. Check archive structure and checksums, then copy the files to encrypted off-host storage. Do not keep the only backup under `public_html` or on the same hosting account.

   ```bash
   cd "$BACKUP_DIR"
   sha256sum "tableleaf-$BACKUP_ID.sql.gz" "tableleaf-media-$BACKUP_ID.tar.gz" \
     > "tableleaf-$BACKUP_ID.sha256.tmp"
   mv "tableleaf-$BACKUP_ID.sha256.tmp" "tableleaf-$BACKUP_ID.sha256"
   ```

   Each backup ID includes a UTC timestamp so repeated backups of one release do not overwrite a previous recovery point. Temporary files are never valid backups; only final names published after successful export, archive checks, and checksum generation are eligible for retention. The manifest lists relative filenames. Encrypt the archives and manifest using the approved encryption tool before off-host transfer, then record a separate checksum for each encrypted file. Keep the plaintext manifest protected with the plaintext archives.

6. Record the release ID, unique backup ID, database engine/version, backup time, plaintext and encrypted archive hashes, and encrypted off-host location in the operations log. Restore service and re-enable cron only after the backup files have been verified.

## Restore rehearsal

Restore to a separate staging site and an empty staging database first. Never import over production as a rehearsal. Before loading production data, restrict staging access with an account-level IP restriction or equivalent authentication, keep it off public DNS, set `APP_URL` and `APP_TRUSTED_HOSTS` to staging only, use `MAIL_MAILER=log`, and disable cron and queue workers. Keep staging protected during and after the rehearsal because it contains copied customer data. Use the same application release and `APP_KEY` as the backup.

1. Retrieve the archives and encryption key through their approved channels. Authenticate/decrypt the files first, then set the production and staging paths separately, plus `BACKUP_DIR` and the recorded `BACKUP_ID`. Resolve both private-media paths and stop unless staging resolves outside production before extracting anything.

   ```bash
   set -euo pipefail
   APP_ROOT=/home/ACCOUNT/apps/tableleaf/current
   STAGING_APP_ROOT=/home/ACCOUNT/apps/tableleaf-staging/current
   BACKUP_DIR=/home/ACCOUNT/private-backups/tableleaf
   BACKUP_ID=REPLACE_WITH_RECORDED_BACKUP_ID
   PRODUCTION_DB_HOST=MYSQL_HOST_FROM_HPANEL
   PRODUCTION_DB_NAME=PRODUCTION_DATABASE
   STAGING_DB_HOST=STAGING_MYSQL_HOST
   STAGING_DB_NAME=STAGING_DATABASE
   if [[ "$STAGING_DB_HOST" == "$PRODUCTION_DB_HOST" && "$STAGING_DB_NAME" == "$PRODUCTION_DB_NAME" ]]; then
     echo 'Refusing to restore into the production database.' >&2
     exit 1
   fi
   PRODUCTION_PRIVATE_REAL="$(realpath -m "$APP_ROOT/storage/app/private")"
   STAGING_PRIVATE_REAL="$(realpath -m "$STAGING_APP_ROOT/storage/app/private")"
   PRODUCTION_PUBLIC_REAL="$(realpath -m "$APP_ROOT/storage/app/public")"
   STAGING_PUBLIC_REAL="$(realpath -m "$STAGING_APP_ROOT/storage/app/public")"
   case "$STAGING_PRIVATE_REAL" in
     "$PRODUCTION_PRIVATE_REAL"|"$PRODUCTION_PRIVATE_REAL"/*) echo 'Staging media resolves inside production.' >&2; exit 1 ;;
   esac
   case "$PRODUCTION_PRIVATE_REAL" in
     "$STAGING_PRIVATE_REAL"|"$STAGING_PRIVATE_REAL"/*) echo 'Production media resolves inside staging.' >&2; exit 1 ;;
   esac
   case "$STAGING_PUBLIC_REAL" in
     "$PRODUCTION_PUBLIC_REAL"|"$PRODUCTION_PUBLIC_REAL"/*) echo 'Staging public media resolves inside production.' >&2; exit 1 ;;
   esac
   case "$PRODUCTION_PUBLIC_REAL" in
     "$STAGING_PUBLIC_REAL"|"$STAGING_PUBLIC_REAL"/*) echo 'Production public media resolves inside staging.' >&2; exit 1 ;;
   esac
   ```
2. Create an empty database and restricted database user in hPanel. Import the SQL dump. The `mysql` command prompts for its password. Keep `pipefail` enabled so a failed decompression cannot be mistaken for a successful import.

   ```bash
   set -euo pipefail
   cd "$BACKUP_DIR"
   STAGING_DB_USER=STAGING_MYSQL_USER
   sha256sum -c "tableleaf-$BACKUP_ID.sha256"
   gunzip -c "tableleaf-$BACKUP_ID.sql.gz" | mysql \
     --host="$STAGING_DB_HOST" --user="$STAGING_DB_USER" --password "$STAGING_DB_NAME"
   ```

3. Extract media into the matching staging release root. Check ownership and permissions so PHP can read and write required storage paths, without making private uploads web-readable.

   ```bash
   STAGING_PRIVATE_REAL="$(realpath -m "$STAGING_APP_ROOT/storage/app/private")"
   [[ "$STAGING_PRIVATE_REAL" != "$PRODUCTION_PRIVATE_REAL" ]]
   if [[ -L "$STAGING_APP_ROOT/storage/app/private" || -L "$STAGING_APP_ROOT/storage/app/public" ]]; then
     echo 'Staging media roots must be real directories, not symlinks.' >&2
     exit 1
   fi
   mkdir -p "$STAGING_APP_ROOT/storage/app/private"
   tar -C "$STAGING_APP_ROOT" -xzf "$BACKUP_DIR/tableleaf-media-$BACKUP_ID.tar.gz"
   ```

4. Set staging `.env` to the restricted staging URL and database, `APP_DEBUG=false`, and `MAIL_MAILER=log` while preserving the backed-up `APP_KEY`. Set `APP_TRUSTED_HOSTS` to only the staging site's platform aliases; do not add copied restaurant domains as platform aliases. Clear compiled configuration and verify migration status. The private media disk does not need a public storage link.

   ```bash
   cd "$STAGING_APP_ROOT"
   php artisan optimize:clear
   php artisan migrate:status
   ```

   Do not run `migrate` during recovery unless the release procedure explicitly requires a newer schema and the backup has first been copied and verified.

5. Run the application smoke checks: platform and restaurant sign-in, an existing restaurant home/menu, one existing QR redirect, and representative dish/site images. Confirm a private media URL is still authorized and a missing or cross-tenant media key does not expose a file. Inspect Laravel and hosting error logs.
6. Record elapsed restore time, any manual actions, and the achieved recovery point. Fix the runbook before declaring the rehearsal passed.

## Production recovery

Use the latest verified off-host backup whose database and media archives share the same recorded recovery point. Put the site in maintenance mode, stop cron and queue workers, preserve the current failed state for diagnosis, restore into a fresh database/media location when possible, and switch the site's configuration only after checks pass. Preserve the exact `APP_KEY`; replacing it invalidates encrypted cookies and sessions. Restore the original `APP_TRUSTED_HOSTS`, `APP_URL`, and database values from the secret store, then clear cached configuration and bring the site up.

If a release migration changed the schema, follow that release's rollback/recovery notes. Do not run `migrate:rollback` blindly against production data. A database snapshot from before a migration may require the matching application release. Keep the old release and database untouched until the restored site passes smoke checks.

After recovery, re-enable hPanel cron and queue workers, verify scheduled jobs with `php artisan schedule:list` and the next cron execution, check logs and disk/database capacity, and notify the incident owner. Record the incident, actual recovery time, and data-loss window.

## Limits and assumptions to confirm

- Hostinger plan features, available database tools, SSH access, disk limits, and hPanel restore size limits differ. Confirm them on the account before relying on these commands.
- The repository does not currently implement automated off-host backups, encrypted archives, backup retention, or restore orchestration. Configure and monitor those outside the application.
- `APP_KEY` and `.env` are not part of the SQL or media archives. Their encrypted secret-store copy is a separate recovery dependency.
- A live restore rehearsal, actual retention compliance, and Hostinger recovery-time measurement remain staging/operations acceptance work.
