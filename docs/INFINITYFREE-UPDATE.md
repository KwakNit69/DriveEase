# InfinityFree update — 2026-10-31

Site: https://driveease.free.nf

## Completed

- Exported the existing hosted database privately to `backend/storage/backups/deployment/infinity-before-update.sql` (28,980 bytes).
- Rehearsed all upgrade statements on a disposable local database; preserved 3 users, 2 reservations and 1 payment. Historical extension FK integer types were adapted to the unsigned IDs used by this older hosted schema.
- Imported `infinity-upgrade.sql` through phpMyAdmin: success, 35 queries. phpMyAdmin 4.9 emits parser warnings for decimal defaults, but reports all queries executed successfully.
- Installed current frontend/backend alongside old files under `/htdocs/DriveEase`.
- Updated credentials from the hosting dashboard, saved only in the protected PHP runtime file. The old configuration's password did not match the current hosting password.
- Adapted the generated package to use a private configuration array instead of `putenv`, which InfinityFree disables. Bootstrap loads before cookie/session setup.
- New backend health returned `{"ok":true,"php":true,"database":true}` over HTTPS. Session endpoint returned `{"authenticated":false}` without an error when signed out.
- Copied `/htdocs/uploads/documents` into `/htdocs/DriveEase/backend/storage` and `/htdocs/uploads/vehicles` into `/htdocs/DriveEase/frontend/uploads` using the hosting file manager. Verify actual copied files and authenticated previews before cutover.
- New login page loads: https://driveease.free.nf/DriveEase/frontend/login.html

## Login repair and cutover completed

The file-manager extractor omitted empty directories, including session storage. Created the protected sessions directory and verified PHP writes session files. The package now includes placeholder files and creates the session directory automatically. The user confirmed the administrator dashboard opens; owner authentication was then verified in the browser without reading the password.

Checked owner dashboard, vehicle card and image, reservation list/details, payment totals, refunds, customers, maintenance, accounts/security, notifications, reports, settings, activity and daily operations. An existing document previews successfully through the protected API. These were read-only checks; no business bookings, payments or document decisions were changed. No browser console errors were reported during the module checks.

Root index now redirects to the updated landing page, with direct login links available there. Root .htaccess blocks old diagnostics, SQL dumps and direct legacy document access, and redirects old role/auth routes to the new login. No root .htaccess existed in the original htdocs listing. Original index editor contents were saved privately in `infinity-original-index.txt`.

Verified HTTPS root redirect and healthy API after cutover. Verified 403 for the old SQL dump, old documents directory, check_connection.php, new runtime.php, and private application log. Existing car photographs load from their new copied location. Old source files remain on disk for recovery but old entry points are restricted.

## Remaining hosting limitations and verification

Do not delete legacy files or replace existing business records with the synthetic Render/x10 demo dump. Full customer booking/release/return mutation tests were not performed against this hosted business database. Local functional/concurrency coverage does not prove every free-host feature works.

Verify persistence, safe upload handling, and private directory access restrictions. Server backup tools that need shell execution and scheduled lifecycle cron may not be supported by this host; do not claim these work until tested. Local XAMPP Windows backup tasks do not protect hosted records. Configure a tested off-host backup/restore procedure separately. OCR now runs in the browser as described below.

## Packaging

`python deployment/prepare-infinity.py` generates the package under ignored `deployment/infinity-dist`. It reads the private `infinity-runtime.json` from the backend backup directory. Never publish the ZIP, JSON, runtime.php, database dump, logs or local customer uploads. The ZIP is only for authenticated file-manager extraction into `/htdocs`. Do not leave a downloadable ZIP in the public document root.

Migration rehearsal: `python deployment/prepare-infinity-migration.py`. Requires local MySQL and a private pre-update export. It creates and drops only a unique `driveease_test_infinity_*` database. Do not rerun/import the original generated upgrade against the already-upgraded hosted database.

Current Vercel/Render deployment remains separate and unchanged.

## Vehicle photo views

Added front, side and interior slots to vehicle creation/editing and existing-car photo management. Each optional view accepts JPG/PNG/WEBP up to 2 MB. New vehicles and their photos commit together; invalid batches save neither. Front images become the cover, side/interior replacements preserve it, and previous uploads remain in history. Catalogs expose the latest photo for each view with accessible view buttons.

Applied the additive `20261031zzzz_vehicle_photo_views.sql` migration locally and through hosted phpMyAdmin (1 successful query); existing images are classified Other. Deployed the targeted feature package without credentials, existing uploads or business records. Verified live forms, existing photos and absence of browser console errors.

`python tests/vehicle_photo_views.py` passed in an isolated database: three-view multipart creation, front cover, gallery data, invalid batch rollback, CSRF rejection, side replacement/history and legacy JSON compatibility. No hosted business vehicles or photos were modified during verification.

## Additional live sample records

At the owner's request, added 10 sample vehicles (SAMPLE-101 through SAMPLE-110), 5 customer accounts (sample.customer1–5@driveease.example) and 2 staff accounts (sample.staff1–2@driveease.example). Staff access was explicitly confirmed before importing the accounts. Existing records were preserved; live fleet now has 11 cars. Each new car has one illustrative cover photograph with attribution/license/source in Rental details; no extra angles were fabricated.

Verified all 11 catalog photos load. Verified all seven new accounts are Active and have their intended roles in the administrator Accounts module. Unique random passwords are stored only in the private local `backend/storage/backups/deployment/sample-account-logins.txt` file; no plaintext credentials were uploaded. Password hashes were validated in the isolated rehearsal. Live role switching was not tested to avoid replacing the owner's active browser session.

`python tests/live_samples_seed.py` passed: two imports retain exactly 10 sample cars/photos, 5 customer profiles and 2 staff profiles without duplicating or changing existing fixtures. Customer profiles/driver-license verification were not bypassed. Seed artifacts and account JSON/SQL stay under protected backend storage. `deployment/prepare-live-samples.py` preserves generated passwords on rerun and creates only additive imports.

## OCR repaired and verified live

The former OCR action required an installed server Tesseract executable and PHP process execution. The workspace now uses self-hosted Tesseract.js/core 7.0.0 and the pinned English model to read text in a browser worker. No external OCR service receives document images or text. Native server OCR remains available to older/local API clients where configured.

The browser first requests an authorized OCR preflight with the existing CSRF token. The backend checks ownership/staff permissions, file MIME, 5 MB size and image dimensions before providing the normal protected document endpoint. The browser retrieves that image with same-origin credentials and no caching. It processes the image in a worker, provides progress/cancellation, bounds processing time, and terminates the worker afterward. Suggestions remain unverified and explicit profile confirmation is still required; OCR never approves a document.

Verification:

- Real browser recognition of the generated sample ID: 88% reported OCR confidence; correct first/last name, birth date, license number and expiry.
- Cancellation verified in the browser.
- `python tests/ocr_access.py`: customer ownership, cross-customer denial, administrator access, CSRF, private URL response and unchanged profiles/approval status passed using an isolated database.
- `node tests/ocr_fields.cjs`: actual recognized sample text parses the expected identity fields.
- Live Documents workflow successfully read the user's uploaded sample document #3 with the correct identity values and no record updates.

Assets and their licenses/hashes are in `frontend/vendor/tesseract`. Official self-hosting reference: https://github.com/naptha/tesseract.js/blob/master/docs/local-installation.md. Package everything with `prepare-infinity.py`; the complete ZIP is now larger than the free-host per-file limit, so use `python deployment/package-browser-ocr.py` to produce bounded asset bundles. Extract the asset archives before the feature archive. Do not upload the complete ZIP as a public file.

## Public identity update

Created and deployed the original SVG logo/favicon, branded landing/login/registration pages and workspace/catalog logo. Live root opens the landing page. See BRAND-AND-PUBLIC-PAGES.md for assets, design notes and verification.
