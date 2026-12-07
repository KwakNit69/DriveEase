# Implemented scope, issue resolutions, and remaining work

> **Full audit:** browser and API workflows were exercised and additional defects fixed. All application tables pass, but MySQL reports unresolved `mysql.transaction_registry` corruption. Production sign-off remains blocked. See the [full audit report](SYSTEM-AUDIT-20261031.md).

> **31 October operations update:** maintenance date ranges, extensions, separate deposits, configurable snapshotted rental terms, owner action counts, scheduled reminders and verified local backups are now implemented. See [current operating instructions](OPERATIONS-UPGRADE.md). Earlier descriptions of all-date planned maintenance holds or missing extensions/deposits describe the previous version. Required deposit remains zero by user choice.

This delivery is a tested workflow foundation, not completion of all eight requested phases. It extends the existing HTML/CSS/JavaScript/PHP/MariaDB application; no framework, paid service, or permanent worker was introduced.

**Database repair update:** the handshake failure was repaired on 31 October after an approved maintenance window. Normal restart, all system/application table checks, and isolated integration/HTTP suites pass. See [DATABASE-INCIDENT.md](DATABASE-INCIDENT.md) for evidence and backups. Long-duration storage reliability remains unverified.

## Requested potential issues, checked against source

| Issue | Finding and resolution |

| --- | --- |

| 1. Missing booking dependency | Confirmed: `admin_has_column` was used without its helper in the submission path. Reservation helpers now load their dependencies themselves. Real HTTP booking succeeds |

| 2. No administrator booking notification | Confirmed. Creation now writes staff/admin and customer notifications in the booking transaction |

| 3. Approval does not notify customer | Confirmed. Central transitions write owner and operations notifications in the same transaction |

| 4. History bypasses | Confirmed in cancellation and automatic pickup sync. Active API cancellation uses the lifecycle service; scheduled reminders no longer mutate physical states. Archived PHP controllers remain denied, not published as a parallel app |

| 5. Verified identity remains editable | Confirmed. Customer profile, admin customer edits, and account-name edits invalidate approval on critical changes. Review fingerprints prevent approving an obsolete profile |

| 6. Suspension bypass | Confirmed. Database account status, role, and password fingerprint are checked on authenticated requests; old/inactive/expired sessions fail |

| 7. Completion before settlement | Confirmed. Completed requires Returned, return inspection/photo, a decided assessment, no balance/credit, and no pending refund |

| 8. No Returned | Confirmed. Migration and central transition service add Returned, Rejected, and No Show. Physical return records timestamp/actor and keeps the car on an inspection/closure hold |

| 9. Availability scheduling | Confirmed as a broader design limitation. Interval overlap checks now use locking reads under vehicle serialization; customer locks prevent same-account concurrent bookings. Rented vehicles may be quoted for future non-conflicting dates. Open-ended maintenance still conservatively blocks all dates; full maintenance interval scheduling remains outstanding |

| 10. Pickup synchronization | Automatic For Release changes incorrectly inferred arrival and omitted history. Replaced with deduplicated reminders; physical check-in explicitly records presence/agreement and follows the central service |

| 11. Assessment enforcement | Confirmed. Return assessments require Returned; completion requires a decision and financial settlement. Damaged return inspections create a safety hold |

| 12. Payment/reservation coupling | Existing active code already avoided activating rentals on payment (`status=status` was a no-op). Removed that unnecessary mutation. Billing payment state is computed independently; release/closure explicitly check the financial ledger |

Additional fixes include session idle/absolute timeouts, strict/HttpOnly/SameSite cookies, current-password confirmation for all roles, login throttling, bounded registration inputs, controlled JSON errors, booking CSRF, booking/payment request-key uniqueness, historical rate snapshots, stale quote rejection, exact centavo arithmetic for booking/billing/payment/refund/assessment paths, receipts, reason-required decisions, maintenance conflict warnings, and daily operations. The first browser status submission had a separate `event.currentTarget`-after-`await` bug; the form is now captured synchronously and first-approval/check-in were retested successfully in the isolated UI.

## Source-to-feature mapping

| Files | Responsibility |

| --- | --- |

| `backend/includes/connection.php`, `backend/config/database.php` | Shared PDO, explicit Manila DB timezone and READ COMMITTED isolation, controlled failures, no connection-time business writes |

| `backend/includes/auth.php`, `backend/api/auth/login.php`, `backend/api/auth/register.php` | Live session authorization, timeout/revocation, throttling, secure registration/login |

| `backend/api/security.php`, `frontend/js/security.js` | All-role current-password-protected changes and session revocation |

| `backend/includes/verification.php`, `backend/api/profile.php`, `backend/api/accounts.php`, `backend/api/customer-management.php` | Identity-change review invalidation and profile/password safeguards |

| `backend/includes/reservation-functions.php`, `backend/includes/reservation-save.php`, `backend/api/reservations.php`, `backend/api/booking-quote.php`, `backend/api/session.php` | Deterministic dates, required helper loading, locked eligibility/availability, CSRF, request keys, agreed rate and quote checks |

| `backend/includes/lifecycle-service.php`, `backend/includes/rental-lifecycle.php`, `backend/api/reservation-status.php`, `backend/api/reservation-details.php` | Central transitions, counter check-in, physical release/return, settlement gates, history/audit/notifications, customer cancellation and replacement repricing safeguards |

| `backend/includes/money.php`, `backend/includes/billing-functions.php`, `backend/includes/payment-functions.php`, `backend/api/payment-manage.php`, `backend/api/refunds.php`, `backend/api/return-assessment.php` | Integer-centavo ledger arithmetic, duplicate-payment protection, independent payment state, approved adjustments and refund restrictions |

| `backend/api/receipt.php`, `frontend/js/receipts.js` | Owner/staff-scoped counter receipts and printable in-page view |

| `backend/includes/storage.php`, `backend/api/documents.php`, `frontend/js/documents.js` | Private storage, controlled previews, reviewed identity fingerprints, rejection reasons, transactional review/upload events |

| `backend/api/rental-inspections.php`, `frontend/js/rental-inspections.js`, `frontend/js/return-assessment.js` | Required condition photos, Returned-stage inspection/assessment, safety holds and UI rules |

| `backend/api/maintenance.php`, `backend/includes/driveease-enhancements.php`, `backend/cron/rental-lifecycle.php`, `backend/api/notifications.php`, `frontend/js/notifications-reports.js` | Locked maintenance changes/conflict events, reliable transaction-local notifications, deduplicated scheduled reminders and record links |

| `backend/api/workspace.php`, `backend/api/vehicles.php`, `backend/api/dashboard-analytics.php` | Daily operations, future-date catalog support, new lifecycle status totals |

| `frontend/workspace.html`, `frontend/js/workspace.js`, `frontend/js/rental-workflow.js`, `frontend/js/booking-experience.js`, `frontend/js/payments.js`, `frontend/js/accounts-profile.js`, `frontend/js/reservation-details.js` | Connected workflow controls, server-provided transitions, async form fix, request tokens/keys, password controls, inspection/receipt access |

| `frontend/js/design-system.js`, `frontend/js/vehicle-catalog.js`, `frontend/css/design-system.css` | Consistent SVG icons for new modules, required-state labels, catalog rental details, check-in and receipt styling |

| `database/schema.sql`, `database/roles.sql`, `database/migrations/20261030_workflow_foundation.sql`, `backend/cli/migrate.php` | Data-free fresh setup and versioned/resumable existing-data migration |

| `APACHE_VHOST.conf`, `.gitignore`, `tests/.htaccess` | Active route compatibility, archive isolation, private artifacts excluded from Git/public access |

| `tests/unit.php`, `tests/integration.php`, `tests/http_workflow.py`, `tests/http_fixture.php`, `tests/router.php`, `tests/concurrency.php`, `tests/booking_worker.php`, `tests/restore_check.py` | Reproducible unit, real database/HTTP, simultaneous request, and backup recovery checks |

## Security review

Prepared statements remain the query boundary; session role/status validation is now server-backed. Ownership checks were exercised for documents, billing, receipts, reservation details, inspections, and assessments. Authenticated mutations retain module CSRF tokens and same-origin checks; booking now has both. Financial records are appended, not deleted or rewritten as fake successes. Core notification failures participate in booking/state/payment/review transactions. Images use MIME validation, controlled private paths, and owner/staff previews. Sensitive directories returned 403 over the actual local Apache installation.

Remaining security/operational work includes a reviewed document retention/deletion policy, broader OCR accuracy and deployment resource testing, stronger global/distributed abuse protection, generic idempotency for all mutating endpoints, deployment penetration/load testing, explicit retry handling for every lock-conflict case, stronger deployment-specific private-file permissions and encryption, and broader fault-injection tests. Application-side permission checks do not replace database/hosting access controls. The local root/blank-password default is for XAMPP, not a hosted configuration.

## Remaining phases and recommended next work

1. **Financial operations:** separate refundable security-deposit ledger; configured discounts/fees; extension and late-return calculations; formal reversals/adjustments after completion; versioned billing items and comprehensive reconciliation. Current payments cover rental/approved manual return charges; full rental payment is required for release. Refunds for Completed rentals are blocked until a safe formal adjustment workflow exists.

2. **Vehicle operations:** transactional extensions with future reservation and maintenance conflict checks; scheduled maintenance start/end intervals; broader replacement/breakdown workflows for Confirmed/Active rentals; richer operational filtering and pagination. Current Pending/In Progress maintenance is a conservative all-date block. A Returned car stays held until closure; this is safe but can reduce utilization when settlement is delayed.

3. **Agreements and business policy:** agreement document/version storage and acknowledgment history beyond the current staff-recorded signed-paper reference; configurable pickup grace period, rental age rules, cancellation/no-show/early-return policies, retention terms, and policy-specific disclosures. Do not invent terms or legally compliant tax artifacts.

4. **Verification/notifications:** OCR accuracy and deployment resource checks; robust same-stage decision idempotency; global throttling; optional properly configured email/SMS; notification pagination/retention. In-app reminders require cron/Task Scheduler; no external messages were sent.

5. **Analytics/reporting:** all eight requested analytics with five-year filters, actual-rental versus reservation distinctions, deposits excluded from rental revenue, maintenance expense recognition, utilization clipping to reporting intervals, and report-to-ledger reconciliation tests. Existing cash-flow reports are retained; adding new status totals does not establish that every existing analytic definition is correct. In particular, the older popular-vehicle/reservation-value definitions need a dedicated reporting phase.

6. **UI/quality/deployment:** all-role browser regression coverage, accessible document/receipt dialog focus behavior, server pagination/sorting/filtering at scale, deployment staging tests, concurrent refund/assessment/maintenance/replacement tests, failure injection, and encrypted/off-machine backup drills. The new staff approval/check-in controls were browser-tested with synthetic data; that is not exhaustive UI certification.

Historical rate/timestamp gaps are intentionally visible rather than fabricated. Keep legacy archives inaccessible. The guarded basic lifecycle is working in the isolated HTTP demonstration; DriveEase is **not yet certified production-ready or complete against the entire supplied specification**.

## Continued hardening — 31 October 2026

Document OCR now runs through `backend/includes/bounded-process.php` with a 15-second deadline and 64 KiB per-stream output threshold. Output uses temporary files to avoid Windows pipe deadlocks; the process is terminated on timeout/excess output and temporary files are removed. Polling occurs every 20 ms, so this is an application guard, not a hard operating-system CPU/memory/disk quota. Process arguments bypass the shell. OCR failure logs omit recognized text and raw diagnostic content to avoid leaking identity details.

Image document uploads and existing OCR inputs must have valid dimensions, at most 20 megapixels and 10,000 pixels per side, in addition to the existing MIME/5 MB checks. PDF uploads retain manual review. OCR remains optional and never grants verification or changes identity information.

`php tests/process_limits.php` passes eight assertions using real child PHP processes (normal output, failure exit, stalled process, excessive stderr, and image boundaries); existing 18 unit assertions and changed PHP syntax checks pass. Actual Tesseract recognition, authenticated HTTP upload regression, and operating-system resource exhaustion are not certified by these tests. No database migration, service stop, or live business record mutation was performed in this continuation. Database stability and the remaining financial/vehicle workflows are still outstanding.

## Error handling update — 31 October 2026

All frontend JSON requests use the shared http.js transport, with a 20-second deadline including body reads, cancellation, readable connection/invalid-response failures, preserved validation feedback, and sanitized server errors. Failed saves are never retried automatically; uncertain results ask users to check the record first. Workspace session expiry redirects to login with an explanation.

The shared PHP connection bootstrap now installs an API-only uncaught exception/fatal boundary: rollback when possible, discard partial output, safe JSON HTTP 500, and request ID in response/header. Logs record type and source location without request bodies/exception messages. Endpoint validation remains authoritative. Pre-bootstrap failures, process termination, and memory exhaustion can still require the frontend gateway fallback.

Passed: 10 JavaScript transport assertions, 2 real HTTP exception/fatal cases, all 83 isolated HTTP workflow assertions, and PHP/JavaScript syntax/route checks. MySQL was not restarted and live business records/schema were not changed. Full browser regression remains outstanding.

## Maintenance duplicate prevention — 31 October 2026

Maintenance saves now check conflicts under the same vehicle row locks used by bookings. Non-cancelled records cannot duplicate the same car/scheduled day; the current record is excluded during edits. Pending/In Progress records require a date and permit only one open hold per car. A new hold cannot coexist with an unexpired open booking or a physical Active rental. Cancelled records release the slot; historical records are preserved. Concurrent changes to a record's vehicle are rejected rather than saving under an obsolete lock.

The schema still has no planned maintenance end time, so holds remain conservative and block all booking dates until completion/cancellation. This update deliberately prevents conflicts rather than introducing unsupported interval assumptions. Existing duplicates are not deleted, and raw database writes outside the active API are not guarded by these application checks.

Validation: 50 isolated integration assertions, 5 real multi-process concurrency scenarios (including maintenance/maintenance and maintenance/booking races), and 88 HTTP assertions passed. HTTP maintenance tests cover creation, duplicate rejection, editing and cancellation. PHP syntax checks passed. No live business records or schema were changed.

## Current recommendation delivery — 31 October 2026

Implemented maintenance ranges across availability/save/approval/release/replacement/extension checks; customer/staff extension requests with historical-rate quote and locked staff decisions; independent deposit collection/refund/administrator-approved application to approved return charges; snapshotted deposit and mileage/fuel/cancellation terms; owner action dashboard and backup status; license/maintenance reminders; installed Windows reminder/verified-backup tasks. See OPERATIONS-UPGRADE.md for instructions and precise limits.

Final verification: 80 integration assertions, 109 HTTP assertions, seven simultaneous-process scenarios, eight process-limit tests, and PHP/JavaScript syntax/routes passed. Actual scheduled jobs both returned result 0. Backup restoration/table checks passed in an isolated generated database. Existing live business counts remained 3 users, 2 reservations, 1 payment. User chose zero required deposit; changes to policies apply to new bookings.

Remaining work includes formal post-completion reversal of deposit allocations, automatic policy-specific penalties, breakdown replacements, comprehensive earned-revenue/deposit reconciliation reports, broader customer browser/load/failure testing, off-machine encrypted database and uploaded-file backups, and deployment hardening. Current reports represent rental-payment cash flows and exclude deposits/noncash allocations. This delivery does not certify all production scenarios.

## Fix verification — 31 October 2026

The unused `mysql.transaction_registry` was rebuilt from the installed MariaDB system schema after confirming no system-versioned tables, replication, or binary logging. Its original files were preserved privately. The `mysql.db` grant index was rebuilt with USE_FRM after a logical grant backup. MySQL remained running. A subsequent full mysqlcheck reports all application and system tables OK; health returns ok/database true. The underlying cause of the earlier corruption is still unknown; this check does not establish long-term disk stability.

Cancelled, rejected, and no-show bookings now require an explicit administrator financial decision. The final rental charge may be zero up to the agreed original amount, requires a reason, is audited, and cannot be silently edited. The original quote remains recorded; billing shows Settlement Review until decided. Paid credit and deposits remain separate; external refunds still require the existing recorded refund workflow. No cancellation penalty is invented automatically.

Reports now calculate summaries across the entire filter, paginate rows, and export all matching rows up to an explicit 10,000-row limit. Fleet days use recorded physical release/return times clipped to the interval, with missing legacy history identified separately. Completed maintenance costs are separated from quoted costs. Booking values are not earned revenue and deposits remain separate from rental cash reports. Exports should be generated during a quiet period because pages do not represent a database snapshot under concurrent writes.

Verification: 110 integration assertions; 169 extended HTTP assertions including all six reports, full-filter totals across pagination and invalid limits; seven simultaneous-process conflict scenarios; seven encryption/tamper assertions; syntax/route audit of 186 PHP and 28 JavaScript files. Encrypted bundle recovery staged and verified database SQL plus 13 uploaded files without overwriting live data.

The daily 18:00 Windows task now runs `backup.php --verify --bundle` while this user is signed in. It verifies SQL restoration, creates an authenticated encrypted bundle containing SQL, identity documents, inspection photos and vehicle images, and verifies the copied archive. Destination selected by the user: `C:/Users/User/Pictures/DriveEase Backups`. This remains on the same computer and does not protect against loss of this computer.

Recovery key: private `backend/storage/keys/backup.key`. Keep a separate protected copy of this key; without it the encrypted bundle cannot be restored. Do not publish or store the key beside the encrypted archive. Recovery command: `php backend/cli/restore-bundle.php "PATH/FILE.debackup" "PATH/backup.key"`. This verifies/decrypts into private `backend/storage/restores`, without changing the live database. Import staged database.sql into a fresh database and restore document/photo files to the corresponding private directories and vehicle images to frontend/uploads/vehicles. Preserve relative names, deploy matching application code, configure the new database, validate in staging, and reconcile any transactions after the backup before switching traffic.

These changes resolve the observed local defects. Public production deployment still requires HTTPS, deployment access controls, a genuinely separate backup destination and recovery key custody, and operational monitoring. Post-completion accounting reversals, policy-specific automation and breakdown replacement workflows remain outside this implementation.
