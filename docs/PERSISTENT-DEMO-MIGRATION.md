# Persistent demo migration status — 2026-10-31

Frontend remains https://driveease-demo-romeo.vercel.app/ and still uses the existing Render demo backend. The persistent backend has **not** been connected to Vercel yet.

## Installed on x10Hosting

- Address: driveease.x10.mx, free service on X14.
- Private application directory: /home/tmvipbhu/driveease-app.
- Public router: /home/tmvipbhu/domains/driveease.x10.mx/public_html/index.php.
- PHP changed from 8.1 to 8.3 through PHP Selector.
- Database tmvipbhu_driveease_demo imported successfully: 27 tables, synthetic demo records only (10 vehicles, 8 accounts).
- Seven additional vehicle photographs uploaded with attribution metadata.
- Database credentials are in private runtime.php, outside the public document root, permission 600. Never commit or publish this file or the deployment archive.
- Public HTTP health endpoint returned 200 with PHP/database checks true. No credentials were sent over HTTP.

## Current blocker

HTTPS certificate validation fails with a hostname mismatch. DirectAdmin certificate requests using both Let's Encrypt and ZeroSSL report:

> Weekly Rate limit of 200 for 'x10.mx' has been reached

This is a shared-domain hosting limit. Do not bypass certificate validation or configure Vercel to send authentication traffic over HTTP. Ask x10Hosting to resolve the certificate limit/issue the certificate, or wait until the provider permits issuance; the panel did not provide a reset date. The portal service-detail page also returns HTTP 500; direct DirectAdmin access works.

## Remaining cutover work

1. Issue and verify a trusted certificate for driveease.x10.mx.
2. Verify authentication, role permissions, vehicle images, private uploads/previews and booking workflows over HTTPS.
3. Generate frontend with `node deployment/prepare-frontend.mjs https://driveease.x10.mx --persistent-demo` and deploy to the existing Vercel project.
4. Verify the deployed same-origin proxy, sessions and workflows before retiring the old Render backend.
5. Configure and verify lifecycle cron, off-host backups and restore procedure on the new host. Existing local Windows backup tasks do not back up this hosted database.
6. Remove the temporary deployment ZIP from the hosting home once installation is verified.

Free-host account activity/storage conditions still apply. Persistent database storage prevents the Render container reset behavior, but does not guarantee retention after hosting account suspension/deletion.

## Local packaging caution

`deployment/shared-host-dist` currently contains the private runtime configuration and generated demo SQL. Both the packaging script and shared-host router test rebuild that directory. Preserve private configuration securely before running either; do not print secrets. The deployment ZIP also contains credentials and must stay private. `deployment/.htaccess` denies web access locally; shared-host-dist and runtime.php are ignored by Git.
