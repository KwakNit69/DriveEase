# DriveEase

DriveEase is a PHP and MySQL car rental management application designed to run locally with XAMPP.

## Start locally

1. Start Apache and MySQL in XAMPP.
2. Create the `driveease_db` database and import `database/schema.sql` and `database/roles.sql` for a fresh installation.
3. Create an administrator with `backend/cli/create-local-admin.php` (see [local setup](LOCALHOST-SETUP.md)).
4. Open `http://localhost/DriveEase/`.

For an existing installation, preserve the database and private uploaded files. Use the migration CLI for schema upgrades; do not import the empty schema over live data.

## Project layout

- `backend/api/` — authenticated JSON endpoints
- `backend/cli/` — local administration, migrations, and backup/restore commands
- `backend/config/` and `backend/includes/` — application configuration and shared services
- `backend/views/` and `backend/legacy-ui/` — server-rendered compatibility pages and shared layout fragments
- `backend/storage/` — private runtime files such as customer documents, inspection photos, encryption keys, and backup configuration
- `database/` — clean-install schema and ordered migrations
- `docs/` — workflow, setup, operations, deployment, audit, and recovery guidance
- `frontend/` — public pages, workspace, styles, scripts, and static assets
- `tests/` — offline static checks and workflow test utilities

Private runtime data is excluded from source control. Keep real customer files, keys, database exports, and generated backups out of public or shared packages.

## Code style

Source formatting follows `.editorconfig` and `.prettierrc.json`; VS Code wraps lines at 100 columns to avoid horizontal scrolling. Third-party libraries and runtime data are excluded from formatting.
