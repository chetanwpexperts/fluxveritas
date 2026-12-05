# Backup and disaster recovery

The Linux backup script creates a private, checksummed native logical database backup. It supports MySQL (transactional InnoDB tables; no concurrent DDL) and PostgreSQL, not MariaDB or SQLite. Use matching native client versions. Run only with an operator-approved backup account, never a credential embedded in source code or passed as a CLI password. For remote connections configure verified TLS in native client settings. The script does not read or change the application's .env, run migrations, or restore anything.

Create a mode-700 backup directory outside the application tree, and a mode-600 MySQL client option file (MYSQL_BACKUP_CNF) or PostgreSQL password file (PGPASSFILE and PGUSER). Use an absolute private path. Invoke:

    bash scripts/backup/database.sh mysql 127.0.0.1 3306 YOUR_DATABASE YOUR_PRIVATE_BACKUP_DIRECTORY

or substitute pgsql and port 5432. Example placeholders only. Do not run against production until inventory and access are verified. A failed backup is not published; a completed directory contains an engine-native archive, manifest and SHA256SUMS. Checksums detect corruption, not malicious tampering. Archives are NOT encrypted by this script; encrypt at rest and in transit, store off-host under restricted access, and independently protect the encryption keys.

## Full recovery scope

Back up the exact release SHA, composer.lock, protected .env and original APP_KEY separately in an encrypted secrets store, plus persistent application files and infrastructure configuration. Never put APP_KEY or credentials into Git, CI logs, or public artifacts. Database-only backups cannot recover encrypted integration credentials without the original APP_KEY. Record backup time, engine version, schema and operator. Pause deployments and schema changes during the dump; coordinate a maintenance window and pause writers if filesystem/database point-in-time consistency is necessary. Establish an explicit RPO/RTO and retention policy; no automated deletion or schedule is installed.

## Restore drill

Verify checksums, provision a NEW empty isolated database and matching runtime, block external network actions and disable scheduler, queue workers, email and outgoing integrations before restoring. Use the matching native mysql client with gzip decompression or pg_restore --exit-on-error --no-owner --no-acl. Never restore over the live database or run migrate:fresh/rollback there. Recover the original APP_KEY via secure channels, validate counts and tenant relationships, password hashes and encrypted fields, check migrations and health, then rehearse a controlled cutover with a rollback plan. Review pending jobs, sessions, tokens and integration secrets before enabling any workers. Restrict access to the restored environment. This is a database restore drill, not a full infrastructure or point-in-time recovery guarantee.

CI uses synthetic data and disposable MySQL/PostgreSQL databases only. It checks archive integrity and restores into a separate database, then verifies relationships, credentials and migration history through the application. No production files are backed up and no real secrets are used or uploaded. Actual production backup encryption, off-site storage, recovery time measurement, scheduler and full deployment recovery remain operator tasks.
