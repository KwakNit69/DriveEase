# DriveEase Database Setup

For a fresh local installation, create `driveease_db`, import `schema.sql`, then import `roles.sql`. Do not import the empty schema over an existing business database.

For existing installations, use `backend/cli/migrate.php` to apply the ordered migrations. See [setup and recovery](../docs/SETUP-AND-RECOVERY.md), [operations upgrade](../docs/OPERATIONS-UPGRADE.md), and [test report](../docs/TEST-REPORT.md).

Private customer files, encryption keys, backup configuration, and generated backups live under `backend/storage`; keep them out of public packages and source control. The backup CLI creates its backup directory when it runs.
