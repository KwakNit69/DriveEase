# MariaDB incident and service limitation — 31 October 2026

## Current audit warning — 31 October 2026

The subsequent full audit found another unresolved system-table problem. `mysqlcheck --check --databases mysql driveease_db` reported `mysql.transaction_registry` corrupt, including unavailable encryption/key and corrupt B-tree/index warnings. `SHOW CREATE TABLE mysql.transaction_registry` then returned error 1932 (does not exist in engine). All 26 DriveEase application tables reported OK; application health and an isolated restore of the latest application backup passed. Live business counts remained 3 users, 2 reservations and 1 payment.

An information_schema search for system-versioned tables returned no rows. This observation does not certify database health or authorize dropping metadata. MariaDB documents the registry's role in [transaction-precise system-version history](https://mariadb.com/docs/server/reference/sql-structure/temporal-tables/system-versioned-tables). The exact cause and timing of this corruption are unknown; do not claim the application caused it or that earlier successful table checks guarantee stability.

No server shutdown, physical metadata move, offline utility or system-table rebuild was performed during this audit. The user requires MySQL running. A reviewed recovery plan and current backup are required before changing system metadata; an offline step requires an agreed maintenance window. Application SQL backup verification does not repair or back up this corrupt system table. See SYSTEM-AUDIT-20261031.md for the broader results.

## Earlier disposition (superseded by follow-up below)

The user needs MySQL running and did not make an offline maintenance window available. Offline recovery work has stopped. Do not stop MySQL, move recovery metadata, or run `aria_chk` against a live server. The application upgrade is retained, but sustained local database availability is **not certified**. A successful health response during recovery is not proof the system-engine issue is resolved.

## Observed evidence

- The full application/unit/HTTP/concurrent suites passed against the isolated test database before the incident. After an initial recovery, the 43 database integration assertions and 83 HTTP assertions passed again.

- During final review the local MariaDB service repeatedly stopped or failed its connection handshake. The application correctly returned a controlled 503 database/authorization-unavailable response rather than a fake success; some later health requests timed out while the server was unresponsive.

- MariaDB/Windows logs reported Aria checkpoint failure, a missing checkpoint record, an invalid recovery-log file descriptor, and system-table index/recovery-metadata errors. The exact initiating cause was not established. Do not attribute it to application business records or assume it is resolved.

- `mysqlcheck --check driveease_db` reported all 24 current application tables OK. At healthy checkpoints the existing 3 accounts, 2 reservations, and 1 payment were preserved. Application tables use InnoDB.

- A system-table check also reported `mysql.gtid_slave_pos` missing from its storage engine. This replication-metadata issue was not repaired by deleting/recreating tables. Aria checks intermittently showed moved-table metadata errors, and an online repair reported a bad recovery-log descriptor despite subsequent table checks saying OK.

## Preserved recovery material

All are private under `backend/storage/backups`, denied over HTTP and excluded from Git:

1. `before-workflow-20261030.sql`: full original application SQL backup, verified by restoration into another database.

2. `after-workflow-20261031.sql`: upgraded application SQL backup taken while connectivity was available.

3. `mysql-data-before-aria-recovery-20261031/`: complete stopped-server data-directory copy from before repair attempts, including original system/application/test databases and InnoDB files.

4. The snapshot's `quarantined-aria-logs/` contains preserved original Aria log files. The control file was not reset; an attempted subsequent offline metadata reset cancelled because MariaDB was running.

Keep these copies private. No application database was replaced with an empty database. The temporary browser-test PHP process was stopped; test databases remain for inspection.

## Repair attempts and limitations

The initial offline sort repair stopped because the tool's effective sort buffer was too small. A documented safe-recovery attempt processed the Aria tables, but subsequent server accesses still reported recovery-metadata errors. Online extended repair returned OK for most tables but reported a recovery-log file-descriptor failure for one. An orderly restart attempt did not establish stable availability. These are **partial attempts**, not a successful completed repair.

The next recovery step requires exclusive control of the stopped server, a validated current backup, and a MariaDB administrator's review of the control/log metadata, table UUID/LSN state, system-table indexes, and missing replication metadata. Startup must be checked over time, followed by system/application table checks, repeated health/authorization requests, and a clean restart test. Do not repeatedly remove logs while a server may be running, and do not drop the business database to make startup succeed.

The recovery methods and offline-only constraint were checked against [MariaDB's Aria FAQ](https://mariadb.com/docs/server/server-usage/storage-engines/aria/aria-faq) and [aria_chk documentation](https://mariadb.com/docs/server/clients-and-utilities/aria-clients-and-utilities/aria_chk). Those sources describe recovery and moved-table metadata handling; they do not establish that this machine has been repaired.

## Successful connection repair — 31 October 2026, approximately 08:34 Manila

The user explicitly approved a brief repair window. The stalled process was stopped and a fresh full data-directory snapshot saved as `backend/storage/backups/mysql-before-repair-20261031-0835/`. Offline inspection found that `mysql.db` had a corrupt index definition; a temporary loopback-only recovery instance on port 3307 rebuilt it with `REPAIR TABLE mysql.db USE_FRM`. The roles_mapping index was repaired as well. Application records remained 3 users, 2 reservations and 1 payment. An additional logical backup was saved as `after-handshake-repair-20261031.sql`.

Direct normal-startup console diagnostics identified a corrupt page in `mysql.gtid_slave_pos`. No replica configuration was present (`SHOW SLAVE STATUS` empty) and the GTID position was empty. Only this damaged replication-metadata table was rebuilt using the schema supplied in XAMPP's `mysql_system_tables.sql`; business tables were not recreated. Recovery mode was shut down and the server restarted with normal configuration and authentication on port 3306. No skip-grant-tables option was persisted.

Verified after the normal restart: mysqladmin ping succeeds, DriveEase health returns `{ "ok": true, "php": true, "database": true }`, every mysql/system and all 24 application tables report OK, 43 isolated database integration assertions pass, and 83 isolated HTTP workflow assertions pass. This restores the observed connection failure; it is not a long-duration hardware/storage stability certification. Preserve snapshots and investigate storage/OS issues if corruption recurs. The initiating cause remains unknown.

## Fix verification — 31 October 2026

The unused `mysql.transaction_registry` was rebuilt from the installed MariaDB system schema after confirming no system-versioned tables, replication, or binary logging. Its original files were preserved privately. The `mysql.db` grant index was rebuilt with USE_FRM after a logical grant backup. MySQL remained running. A subsequent full mysqlcheck reports all application and system tables OK; health returns ok/database true. The underlying cause of the earlier corruption is still unknown; this check does not establish long-term disk stability.

Cancelled, rejected, and no-show bookings now require an explicit administrator financial decision. The final rental charge may be zero up to the agreed original amount, requires a reason, is audited, and cannot be silently edited. The original quote remains recorded; billing shows Settlement Review until decided. Paid credit and deposits remain separate; external refunds still require the existing recorded refund workflow. No cancellation penalty is invented automatically.

Reports now calculate summaries across the entire filter, paginate rows, and export all matching rows up to an explicit 10,000-row limit. Fleet days use recorded physical release/return times clipped to the interval, with missing legacy history identified separately. Completed maintenance costs are separated from quoted costs. Booking values are not earned revenue and deposits remain separate from rental cash reports. Exports should be generated during a quiet period because pages do not represent a database snapshot under concurrent writes.

Verification: 110 integration assertions; 169 extended HTTP assertions including all six reports, full-filter totals across pagination and invalid limits; seven simultaneous-process conflict scenarios; seven encryption/tamper assertions; syntax/route audit of 186 PHP and 28 JavaScript files. Encrypted bundle recovery staged and verified database SQL plus 13 uploaded files without overwriting live data.

The daily 18:00 Windows task now runs `backup.php --verify --bundle` while this user is signed in. It verifies SQL restoration, creates an authenticated encrypted bundle containing SQL, identity documents, inspection photos and vehicle images, and verifies the copied archive. Destination selected by the user: `C:/Users/User/Pictures/DriveEase Backups`. This remains on the same computer and does not protect against loss of this computer.

Recovery key: private `backend/storage/keys/backup.key`. Keep a separate protected copy of this key; without it the encrypted bundle cannot be restored. Do not publish or store the key beside the encrypted archive. Recovery command: `php backend/cli/restore-bundle.php "PATH/FILE.debackup" "PATH/backup.key"`. This verifies/decrypts into private `backend/storage/restores`, without changing the live database. Import staged database.sql into a fresh database and restore document/photo files to the corresponding private directories and vehicle images to frontend/uploads/vehicles. Preserve relative names, deploy matching application code, configure the new database, validate in staging, and reconcile any transactions after the backup before switching traffic.

These changes resolve the observed local defects. Public production deployment still requires HTTPS, deployment access controls, a genuinely separate backup destination and recovery key custody, and operational monitoring. Post-completion accounting reversals, policy-specific automation and breakdown replacement workflows remain outside this implementation.
