# Setup, migration, deployment, and recovery

> **31 October operations update:** maintenance date ranges, extensions, separate deposits, configurable snapshotted rental terms, owner action counts, scheduled reminders and verified local backups are now implemented. See [current operating instructions](OPERATIONS-UPGRADE.md). Earlier descriptions of all-date planned maintenance holds or missing extensions/deposits describe the previous version. Required deposit remains zero by user choice.

## Existing local machine

Keep the project at `C:\xampp\htdocs\DriveEase`. Start Apache and MySQL using XAMPP Control Panel, or run `powershell -ExecutionPolicy Bypass -File .\Start-DriveEase.ps1`. Open http://localhost/DriveEase/.

The current local application database has been backed up and upgraded. A later MariaDB system-engine incident remains under review; see DATABASE-INCIDENT.md before treating local service availability as verified. Its 3 real accounts, 2 reservations, and 1 payment were preserved. Test records live in `driveease_test_20261030`, not the application database. Sign in again after the session-security upgrade: old sessions without authentication metadata are deliberately revoked.

Connection variables: `DRIVEEASE_DB_HOST`, `DRIVEEASE_DB_PORT`, `DRIVEEASE_DB_NAME`, `DRIVEEASE_DB_USER`, `DRIVEEASE_DB_PASSWORD`. Default local database: `driveease_db`; default local XAMPP login: root with empty password. Restart Apache after changing its inherited environment. Use a dedicated restricted database account and a password for hosting.

## Upgrading another existing copy

1. Stop application writes during deployment. Back up SQL **and** private document/inspection files, plus current source.

2. Verify the six earlier feature migrations/tables exist. They are prerequisites. The new migration is additive; it does not delete records or backfill invented history/rates.

3. Install the updated source and run `php backend/cli/migrate.php` from the project root with the intended database environment. Do not point it at an unrelated database.

4. The CLI records per-statement checksums in `schema_migration_steps` and uses a migration lock. MariaDB/MySQL DDL auto-commits. The runner can resume duplicate-column/index steps after an interruption and rejects an edited, already-recorded statement. Review unfamiliar schema differences manually rather than forcing an import.

5. Rerun the CLI to verify it reports only `Migration complete.`. Verify `/DriveEase/backend/api/health.php`, then sign in and follow the workflow documentation.

The migration adds Returned/Rejected/No Show, Retired, historical rate fields, counter/release/return metadata, request-key uniqueness, booking indexes, notification event keys, and login-throttle storage. Its source is `database/migrations/20261030_workflow_foundation.sql`.

## Fresh machine / empty database

1. Use a compatible PHP 8.1+ installation with PDO MySQL, fileinfo, mbstring, and sessions, plus MariaDB 10.4/MySQL-compatible InnoDB. This implementation was actually exercised with local PHP 8.2 and MariaDB 10.4.32; other hosting combinations need staging tests.

2. Create an empty `driveease_db` in phpMyAdmin. Import `database/schema.sql`, then `database/roles.sql`. The schema contains no accounts, passwords, or sample business transactions. Do not import it over an existing business database.

3. Run `php backend/cli/migrate.php` to record the foundation migration steps; the schema export already includes its columns/indexes.

4. Register your own account locally. For the initial administrator only, use phpMyAdmin to assign that specific account the Administrator role: `UPDATE users SET role_id=(SELECT role_id FROM roles WHERE role_name='Administrator') WHERE email='YOUR-REGISTERED-EMAIL';`. Sign out and back in. Do not expose public registration as an administrator-creation mechanism.

5. Add staff, categories/vehicles, and your real operating data through authorized workflows. No synthetic test fixtures belong in this database.

## Private uploads

Default private root: `backend/storage`. It is denied over HTTP by `.htaccess`. `DRIVEEASE_STORAGE_ROOT` may point to a private directory outside the web root; grant only the application service account access. Back it up with the SQL database. Legacy public identity-file locations are no longer searched: migrate any real legacy files into private storage after reconciling their stored paths. Do not copy identity files into a public vehicle-image folder.

The test server uses `tests/.runtime/http-storage` and an explicit router denying private paths; it never writes synthetic identity uploads into the live private directory.

## Hosting

Serve the active `frontend` and API routes. Keep the `/DriveEase` URL prefix or adapt all URL configuration together. The optional `APACHE_VHOST.conf` now preserves these routes and no longer publishes legacy PHP controllers. It has not been installed into the machine's Apache configuration; localhost works without it.

Require HTTPS. The session cookie is HttpOnly, SameSite=Lax, and Secure when HTTPS is detected. Configure TLS termination correctly on reverse-proxy hosting. Disable public error display. Keep SQL, tests, private storage, config, includes, archived controllers, and backups inaccessible; verify this again if Apache overrides are disabled or on a different web server. Remove test tooling from a public deployment or maintain an explicit deny policy. Scheduled reminders use ordinary cron/Task Scheduler, not a permanent worker. Optional OCR needs local Tesseract; normal upload/manual review do not.

No Git checkout/remote was present during inspection; no GitHub publication occurred. Initialize version control only with the supplied private-data exclusions in place.

## Recovery

Private pre-change backup: `backend/storage/backups/before-workflow-20261030.sql`. Never commit or publish it. Source rollback alone is unsafe after new lifecycle states/financial operations have been used. Stop writes, take a second current backup, restore the matching old database and private files to a staging copy, reconcile transactions since the backup, and deploy the matching application version together. Do not drop new columns or convert Returned records to Completed to make a rollback fit.

`python tests/restore_check.py` verified this backup by rewriting only its explicit database directives to the new `driveease_test_restore_20261030` database, restoring there, and checking the original 3/2/1 record counts. The application database was not targeted. The script refuses to overwrite an existing restore-test database; inspect the retained restored copy or choose a new reviewed test target for another run. Retain it privately or remove it manually when no longer needed.

Recovery verification does not constitute encrypted/off-machine disaster recovery, a retention policy, or a restore under concurrent production load. Those remain deployment responsibilities.

## Fix verification — 31 October 2026

The unused `mysql.transaction_registry` was rebuilt from the installed MariaDB system schema after confirming no system-versioned tables, replication, or binary logging. Its original files were preserved privately. The `mysql.db` grant index was rebuilt with USE_FRM after a logical grant backup. MySQL remained running. A subsequent full mysqlcheck reports all application and system tables OK; health returns ok/database true. The underlying cause of the earlier corruption is still unknown; this check does not establish long-term disk stability.

Cancelled, rejected, and no-show bookings now require an explicit administrator financial decision. The final rental charge may be zero up to the agreed original amount, requires a reason, is audited, and cannot be silently edited. The original quote remains recorded; billing shows Settlement Review until decided. Paid credit and deposits remain separate; external refunds still require the existing recorded refund workflow. No cancellation penalty is invented automatically.

Reports now calculate summaries across the entire filter, paginate rows, and export all matching rows up to an explicit 10,000-row limit. Fleet days use recorded physical release/return times clipped to the interval, with missing legacy history identified separately. Completed maintenance costs are separated from quoted costs. Booking values are not earned revenue and deposits remain separate from rental cash reports. Exports should be generated during a quiet period because pages do not represent a database snapshot under concurrent writes.

Verification: 110 integration assertions; 169 extended HTTP assertions including all six reports, full-filter totals across pagination and invalid limits; seven simultaneous-process conflict scenarios; seven encryption/tamper assertions; syntax/route audit of 186 PHP and 28 JavaScript files. Encrypted bundle recovery staged and verified database SQL plus 13 uploaded files without overwriting live data.

The daily 18:00 Windows task now runs `backup.php --verify --bundle` while this user is signed in. It verifies SQL restoration, creates an authenticated encrypted bundle containing SQL, identity documents, inspection photos and vehicle images, and verifies the copied archive. Destination selected by the user: `C:/Users/User/Pictures/DriveEase Backups`. This remains on the same computer and does not protect against loss of this computer.

Recovery key: private `backend/storage/keys/backup.key`. Keep a separate protected copy of this key; without it the encrypted bundle cannot be restored. Do not publish or store the key beside the encrypted archive. Recovery command: `php backend/cli/restore-bundle.php "PATH/FILE.debackup" "PATH/backup.key"`. This verifies/decrypts into private `backend/storage/restores`, without changing the live database. Import staged database.sql into a fresh database and restore document/photo files to the corresponding private directories and vehicle images to frontend/uploads/vehicles. Preserve relative names, deploy matching application code, configure the new database, validate in staging, and reconcile any transactions after the backup before switching traffic.

These changes resolve the observed local defects. Public production deployment still requires HTTPS, deployment access controls, a genuinely separate backup destination and recovery key custody, and operational monitoring. Post-completion accounting reversals, policy-specific automation and breakdown replacement workflows remain outside this implementation.
