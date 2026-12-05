# Controlled Linux deployment

These are templates, not installed services. Existing /cdata/outraqhq is not a release root and must not be overwritten. Inventory the current Nginx virtual host, PHP-FPM version/socket, database driver/schema/migration history, workers, cron, filesystem permissions and persistent files first. Do not print .env or APP_KEY. Confirm available disk and RAM. Use PHP 8.4.1+ compatible with the locked packages (verify via Composer); PHP CLI and FPM must match supported versions. Composer install uses the lock, never update on deploy. The portal assets are checked in under public/css and public/js; the current portal/landing do not require a Vite build. Review this for future assets.

## Stage first

Use a separate hostname, database, service account, storage and release root (example /srv/fluxveritas). Do not share the live database or live cache/session namespace. Restore an approved protected backup if needed; keep outbound integrations, mail delivery to real users, queue workers and scheduler disabled until reviewed. Use the existing APP_KEY only if restoring encrypted data, via a secure secrets channel; never regenerate it for an existing database. Set HTTPS canonical APP_URL, APP_ENV=production, APP_DEBUG=false, SESSION_DRIVER=database, SESSION_ENCRYPT=true, SESSION_SECURE_COOKIE=true, SESSION_HTTP_ONLY=true, SESSION_SAME_SITE=lax, QUEUE_CONNECTION=database, DB_QUEUE_RETRY_AFTER=90 (greater than 45-second worker timeout), CACHE_STORE=database, PORTAL_REQUIRE_VERIFIED_EMAIL=true and a reviewed real mail transport. Keep REST/MCP allowlists empty and MCP execution disabled. Use a controlled mail sandbox for staging. Production preflight is necessary but not sufficient.

Create an operator-approved release root with releases/, shared/.env (0600 or 0640), shared/storage/app and shared/storage/logs, owned by the dedicated application account. Ensure the Nginx account can traverse the release root and read public assets without reading .env or private files. Framework caches are release-local. Run preparation as the unprivileged application/deployment user; use a separate read-only Git checkout and full reviewed main SHA:

    bash deploy/linux/prepare-release.sh SOURCE_REPOSITORY RELEASE_ROOT FULL_COMMIT_SHA

The script only prepares a new directory; no migrations or traffic switch. It refuses overlapping source/release trees and the existing production root. A failed preparation is not marked ready. Remove incomplete releases only after inspecting them and verifying paths. Do not deploy a release lacking .release-ready.

## Cutover checklist (manual and operator-approved)

1. Verify an encrypted, off-host backup and tested restore. Inventory schema and migration history; the original migration is not safe for rollback and populated legacy users may require explicit backfill. Never migrate:fresh, seed or blindly migrate production. Review migration SQL against a staging copy and confirm migration compatibility with both releases.
2. Pause old scheduled tasks and workers gracefully, stop incoming writes (including webhooks) at the proxy, confirm no in-flight writes and take a fresh backup. Ensure only one scheduler is enabled. Do not assume a release-local Laravel maintenance flag blocks an old release.
3. Run php artisan migrate:status and reviewed php artisan migrate --force in the prepared release only after explicit approval. Record old/new release and backup IDs. Never invoke composer setup or key:generate on existing data.
4. Under the release root create a temporary symlink to the prepared release and atomically rename it to current (Linux mv -T). If converting an existing non-symlink installation, do not replace that directory. Have an administrator adapt the Nginx/PHP-FPM templates to the actual host, validate nginx -t and the matching php-fpm -t before applying, reload safely. Confirm correct HTTPS host and /up, login, email verification, organization isolation, assets and database connectivity. HSTS requires valid HTTPS; do not add includeSubDomains blindly. Configure HTTP redirect and default-host rejection separately for the actual server.
5. Start one dedicated queue service and scheduler timer only after validating their paths and account. Confirm systemd status, scheduler ticks, queue processing, and error logs. Worker settings are conservative starting values, not capacity sizing. Review log rotation and service alerts. Resume traffic gradually.

## Rollback

Stop workers and scheduler, block writes, and assess schema compatibility. If the previous code is compatible with the current schema, atomically point current back to the previous release and restart services after validation. If schema/data is incompatible, restore a verified backup into a NEW database and follow the controlled recovery procedure; this may lose post-backup writes, so reconcile them explicitly. Do not automatically reverse migrations. Never overwrite the existing live database. See docs/backup-recovery.md.

## Remaining validation

Actual production host, database, FPM/Nginx config, systemd behavior, mail, DNS/TLS, staging browser checks, secret management, full recovery and capacity testing must be verified separately. No services are installed or restarted by this PR.
