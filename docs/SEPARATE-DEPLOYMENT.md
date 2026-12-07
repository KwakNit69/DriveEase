# Separate frontend and backend deployment

The frontend can be hosted on Vercel and the PHP API on a separate Docker/PHP host. The browser uses one public origin: Vercel proxies only API requests and public vehicle uploads to the backend. Session cookies remain HttpOnly/SameSite=Lax, with Secure enabled by the configured HTTPS public origin. Existing CSRF tokens and explicit origin validation remain required. No wildcard CORS or third-party cookies are introduced. Do not trust arbitrary forwarded-host headers.

## Frontend artifact

After you have an actual HTTPS backend hostname, run from the project root:

    node deployment/prepare-frontend.mjs https://YOUR-BACKEND-HOST
    node tests/deployment-package.mjs

Deploy only `deployment/frontend-dist` to Vercel as a static project (Other, no build command, output directory `.`). Its generated `vercel.json` contains the external proxy rewrites. The checked sample artifact currently targets api.example.com for verification only: regenerate it with your actual backend before deployment. This folder is ignored by Git; generate it before a CLI/manual deployment or in your CI packaging step. Do not deploy the repository root as static files.

Only frontend assets/pages are copied. Runtime uploads are served by the backend; private documents, database scripts, PHP, backups, tests and keys are excluded. Existing public vehicle images in assets/uploads/vehicles are retained for compatibility; other nested upload directories are excluded. Existing /DriveEase/frontend URLs remain the public URL contract, so local XAMPP links and API-provided redirect/download URLs still work.

Vercel supports external-origin rewrites: https://vercel.com/docs/routing/rewrites . Verify proxy upload limits against your selected plan before launch; current application uploads can be up to 10 MB. If the platform limit is lower, choose a same-origin proxy that supports this limit or implement signed direct uploads with authenticated finalization before launch.

## Backend container

From the project root:

    docker build -f deployment/Dockerfile.backend -t driveease-api .
    docker run --env-file deployment/backend.env -p 8080:80 -v driveease-data:/data driveease-api

Copy backend.env.example to an untracked private backend.env and set real values. Never commit credentials. Set DRIVEEASE_PUBLIC_ORIGIN to the exact Vercel/custom frontend origin, without a path. Use a fixed production domain; previews must use their own isolated backend/database and exact origin. No wildcard preview origins are allowed.

The image includes PHP/Apache, required PDO MySQL/mbstring extensions and database clients. It publishes only /DriveEase/backend/api and public vehicle images. Private storage, CLI, database, legacy screens and views are not public. Attach persistent storage at /data and run only one instance with this filesystem/session configuration. On Render use Dockerfile path deployment/Dockerfile.backend, repository root build context, container port 80, health path /DriveEase/backend/api/health.php, and a persistent disk mounted at /data. Confirm the mounted disk is writable. Do not use ephemeral storage for business files or database data.

Database variables: DRIVEEASE_DB_HOST, DRIVEEASE_DB_PORT, DRIVEEASE_DB_NAME, DRIVEEASE_DB_USER, DRIVEEASE_DB_PASSWORD. Use a restricted application account, not root, and a private encrypted network appropriate for the selected database host. Public database connections requiring a provider-specific TLS/CA configuration must be implemented and verified before use; the current DSN does not configure a custom CA. Test the chosen MySQL/MariaDB version in staging. Prefer a private colocated database network for this setup.

The container does not create/import a live database automatically. Restore a verified current backup into a new database, preserve real data, then run `php backend/cli/migrate.php` with the deployment environment. Empty installs may import database/schema.sql and database/roles.sql followed by migration. Preserve backups and validate on staging before switching traffic.

## Uploaded files and sessions

Copy existing backend/storage/documents and inspection-photos into /data/private/documents and /data/private/inspection-photos. Copy frontend/uploads/vehicles into /data/vehicles, preserving names. Database image paths remain uploads/vehicles/...; the frontend proxy serves the corresponding backend image directory. Keep legacy public assets/uploads/vehicles images with the frontend artifact. Private files stay behind authorized API download endpoints. Sessions persist in /data/sessions and are never publicly aliased. Deploying new frontend files no longer replaces runtime car uploads.

The application default paths are unchanged when environment variables are absent, preserving local XAMPP use. DRIVEEASE_VEHICLE_STORAGE_ROOT selects the separate image directory; encrypted bundles use this same directory.

## Scheduled work and backups

Windows Task Scheduler only handles the local installation. Configure server-side reminders every 15 minutes (`php backend/cron/rental-lifecycle.php`) and daily `php backend/cli/backup.php --verify --bundle` with the same environment and persistent filesystem. A VPS can invoke these through docker exec. A separate Render cron service cannot mount the web service disk, so do not schedule file backups there without redesigning shared storage; arrange execution within the service's storage context or choose a host that provides scheduled container exec.

Backup verification creates and drops an isolated restore database, so use a protected backup execution account with those permissions rather than granting global CREATE/DROP to the web account. Store encrypted copies and recovery keys separately outside the deployment host. The local Pictures destination is not a cloud destination; configure DRIVEEASE_BACKUP_DESTINATION only to an actually mounted/accessible backup destination or implement a remote copy integration.

## Verification and limits

Tested locally: 169 HTTP assertions with an explicit frontend origin different from the backend host and a separate vehicle upload directory; untrusted-origin rejection retained. Seven origin/cookie/storage configuration assertions, frontend artifact privacy/asset checks and shared transport checks passed. These tests simulate proxy routing assumptions; they are not a Vercel or Docker deployment test. Docker is unavailable on this machine, so the image has not been built/run here. Run the container and complete hosted browser acceptance tests before launch.

Hosted acceptance: sign in/out, role access, full rental lifecycle, CSRF rejection, private document preview/download, inspection and vehicle uploads, receipts, report CSV, reminders, persistence across restart/redeploy, and off-host backup recovery. Verify Vercel forwards cookies and preserves query strings/multipart bodies and that no authenticated response is cached. Confirm backend direct URLs reject untrusted browser origins. Actual cloud deployment requires hosting accounts/domains and remains a separate step.
