# Validation report â€” 30â€“31 October 2026

## Passed, actually executed

| Suite | Evidence |

| --- | --- |

| Unit | `php tests/unit.php`: 18 assertions; exact centavos, invalid money/date rejection, 24-hour rounding, terminal states |

| Database integration | `php tests/integration.php`: 43 assertions against isolated `driveease_test_20261030`; sessions, suspension/role/password revocation, eligibility, booking retries/history/notifications, rate snapshot, counter requirements, payment idempotency, physical release/return, safety hold, assessment/settlement gates, identity review, rollback |

| Real HTTP lifecycle | `python tests/http_workflow.py`: 83 request assertions, plus final bill/history/notification checks; registration/duplicates, cookie-based login, document upload/control/review, catalog restriction, quote, CSRF rejection, reservation, approval, check-in, payment/receipt, mandatory images, Active â†’ Returned â†’ Completed, identity invalidation, current-password enforcement, stale review rejection, cross-customer denial, cancellation/rejection/no-show, staff password change, suspension, logout |

| Concurrent booking | `php tests/concurrency.php`: three simultaneous-process cases. Same vehicle/overlapping interval: exactly one accepted. Same customer/two vehicles: exactly one accepted. Different customers/non-overlapping intervals: both accepted |

| Backup restore | `python tests/restore_check.py`: private pre-change backup restored to a different database with 3 accounts, 2 reservations, 1 payment; original database not targeted |

| Local boundary | Apache health 200. Backup SQL, database schema, tests, and legacy controller URLs each returned 403 |

| Migration replay | Second execution of `php backend/cli/migrate.php` made no further changes |

| Syntax/routes | Existing offline audits run during implementation; 172 backend PHP files and 25 frontend JavaScript files checked successfully; no missing API routes or required migrations. No runtime pass is inferred from syntax alone |

The HTTP test uses actual PHP HTTP handling, sessions, multipart uploads, database writes, and authorization. It is **not** a full browser end-to-end test. The isolated fixture clock adjusts scheduled pickup times through a CLI-only test helper to exercise physical release and no-show without waiting hours. Test identity/condition images are synthetic fixtures, not evidence that a real customer identity was verified. No actual rental payments or customer records are created in `driveease_db` by these tests.

One initial integration-test failure was an incorrect expectation of seven history records; the valid six-event sequence is creation, approval, check-in, release, return, completion. That assertion was corrected and the suite rerun successfully. No failing case is being represented as passed.

## Reproduce

Create a fresh isolated database whose name begins `driveease_test_`. Import `database/schema.sql` and `database/roles.sql` into it. Set the process environment in PowerShell:

```powershell







$env:DRIVEEASE_DB_NAME='driveease_test_YOUR_UNIQUE_SUFFIX'







php tests/unit.php







php tests/integration.php







python tests/http_workflow.py







php tests/concurrency.php







Remove-Item Env:DRIVEEASE_DB_NAME







python tests/local_static_audit.py







python tests/combined_static_audit.py







```

Set other database environment variables if needed. `DRIVEEASE_PHP` can override the HTTP harness's PHP executable (default `C:/xampp/php/php.exe`). Tests refuse the normal application database. The integration fixture transaction is rolled back. HTTP/concurrency fixtures intentionally remain in the isolated database for inspection; no database is automatically dropped. HTTP sessions/uploads/logs remain under ignored `tests/.runtime`, denied by Apache. The temporary HTTP process binds only to 127.0.0.1 and is stopped in `finally`.

## Not verified / outstanding

- Full browser interaction for every role and every newly added operational form; automated UI tooling has not been substituted for real HTTP assertions.

- Optional local Tesseract OCR accuracy and process timeouts; OCR is not required for manual verification.

- Exhaustive concurrent replacement, refund/assessment approval, maintenance-edit, and identity-review stress testing. Main booking races are tested; lock contention outside those cases may return a retryable database error.

- Artificial database disconnection mid-commit, disk-full uploads, hostile image decompression workloads, deployment-scale load testing, and long-running session/clock behavior beyond deterministic tests.

- Broad financial-report reconciliation, deposits, extension/late-charge policies, fully configurable grace periods, and new maintenance interval scheduling are not complete.

- Backup encryption, remote disaster recovery, automated retention cleanup, real signed agreement storage/e-signature, or legally compliant tax invoices.

- New hosting environments and the optional virtual-host configuration need staging verification. Existing localhost health and private-directory boundaries were checked.

The basic guarded rental workflow has been demonstrated through HTTP against a real isolated database. This does not establish that all requested phases or production-readiness criteria are complete.

## Browser regression and final infrastructure incident

The isolated staff UI was exercised for login, server-provided status options, the first approval after page load, physical counter check-in, Daily operations, reservation deep links, and receipt modal display. The first approval initially failed because `event.currentTarget` was read after waiting for a security token; capturing the form before the `await` fixed it. Reloading and performing the first approval again succeeded, then check-in moved the synthetic booking to For Release and Daily operations displayed it with its correct unpaid balance. A paid synthetic record opened the receipt modal with the correct unique reference and amount. Printing itself and exhaustive all-role browser flows remain untested.

Manual regression steps: sign in to an isolated staff account; reload the workspace; open Reservations; select an eligible Pending fixture; submit the first Confirmed transition (forcing the initial token fetch). Expect success without a FormData error. Enter a synthetic agreement reference, confirm presence, and record check-in. Expect For Release and only its permitted transitions. Open a Completed fixture's paid transaction and expect the receipt modal, never another customer's data.

Later MariaDB system-engine instability prevented completing the final browser capture/service-uptime check. The last test suites remain real historical passes; **current sustained MySQL availability is unresolved**. The user requested keeping MySQL running, so offline recovery was halted. See DATABASE-INCIDENT.md for the evidence, attempted repairs, preserved copies, and outstanding maintenance work. Do not treat the temporary successful health checks as a passed stability test.

## Follow-up: bounded OCR execution — 31 October 2026

- `php tests/process_limits.php`: 8 assertions passed with real subprocesses, including forced timeout and excessive stderr termination.

- `php tests/unit.php`: all 18 existing assertions passed.

- PHP syntax checks passed for `backend/api/documents.php` and `backend/includes/bounded-process.php`.

- Tests do not require or restart MySQL. Actual Tesseract/image recognition and authenticated upload regression remain untested in this follow-up. Previous HTTP/database suite passes are historical results, not reruns for this change.

## Database repair verification — 31 October 2026, approximately 08:34 Manila

After the approved repair and normal-authentication restart, all mysql/system and 24 DriveEase tables report OK. Integration tests passed all 43 assertions and the HTTP workflow passed all 83 assertions. Real application data remained 3 accounts, 2 reservations and 1 payment. Health and mysqladmin ping pass; no business-data reset or persistent recovery mode was used. See DATABASE-INCIDENT.md for exact scope and preserved snapshots.

## Error handling update — 31 October 2026

All frontend JSON requests use the shared http.js transport, with a 20-second deadline including body reads, cancellation, readable connection/invalid-response failures, preserved validation feedback, and sanitized server errors. Failed saves are never retried automatically; uncertain results ask users to check the record first. Workspace session expiry redirects to login with an explanation.

The shared PHP connection bootstrap now installs an API-only uncaught exception/fatal boundary: rollback when possible, discard partial output, safe JSON HTTP 500, and request ID in response/header. Logs record type and source location without request bodies/exception messages. Endpoint validation remains authoritative. Pre-bootstrap failures, process termination, and memory exhaustion can still require the frontend gateway fallback.

Passed: 10 JavaScript transport assertions, 2 real HTTP exception/fatal cases, all 83 isolated HTTP workflow assertions, and PHP/JavaScript syntax/route checks. MySQL was not restarted and live business records/schema were not changed. Full browser regression remains outstanding.

## Maintenance duplicate prevention — 31 October 2026

Maintenance saves now check conflicts under the same vehicle row locks used by bookings. Non-cancelled records cannot duplicate the same car/scheduled day; the current record is excluded during edits. Pending/In Progress records require a date and permit only one open hold per car. A new hold cannot coexist with an unexpired open booking or a physical Active rental. Cancelled records release the slot; historical records are preserved. Concurrent changes to a record's vehicle are rejected rather than saving under an obsolete lock.

The schema still has no planned maintenance end time, so holds remain conservative and block all booking dates until completion/cancellation. This update deliberately prevents conflicts rather than introducing unsupported interval assumptions. Existing duplicates are not deleted, and raw database writes outside the active API are not guarded by these application checks.

Validation: 50 isolated integration assertions, 5 real multi-process concurrency scenarios (including maintenance/maintenance and maintenance/booking races), and 88 HTTP assertions passed. HTTP maintenance tests cover creation, duplicate rejection, editing and cancellation. PHP syntax checks passed. No live business records or schema were changed.

## Recommendations implementation — 31 October 2026

The current implementation supersedes earlier missing-feature descriptions for maintenance ranges, extensions, deposits, policy snapshots and scheduler setup. See OPERATIONS-UPGRADE.md for current behavior and remaining limits.

- Integration: 80 assertions passed, covering maintenance boundaries, agreed deposit/policy snapshots, stale terms, extension price/authorization/conflicts, deposit retry/refund/release/closure rules and administrator-only deductions against approved charges without fabricating cash payments, and license/maintenance reminder deduplication, alongside the original lifecycle.

- Concurrency: seven real process races passed, including extension approval versus a new conflicting booking, and two competing deposit refunds.

- HTTP: 109 assertions passed, including extension quote/request/rejection, duplicate protection, customer/staff authorization, deposit collection retry/refund, owner dashboard access and full lifecycle.

- Process limits: all eight tests passed after adding file-backed process input for isolated backup restoration.

- Static PHP/JavaScript and route checks passed; final counts appear in command output.

- Live deployment: pre-upgrade backup taken, operations/policy migrations applied, fresh private backup generated and restored successfully into an isolated temporary database with table checks. Temporary verification database was removed; live business records were not imported over.

- Windows tasks installed and executed: DriveEase reminders and DriveEase daily backup both returned LastTaskResult 0. Schedule is every 15 minutes and daily 18:00 local time respectively, interactive user session only.

- Browser read-only review: administrator owner action dashboard/backup status, maintenance start/end controls, configurable zero-deposit/rental terms, and historical reservation deposit history observed. No live financial or rental changes were submitted. Full customer browser submission regression remains unverified beyond the HTTP tests.

Deposit deductions require an administrator, a documented reason and approved return charges; they are recorded as separate noncash allocations. No automatic penalties, late fees, off-machine encrypted backup, or external email/SMS was introduced. No MySQL restart was needed for this deployment. The user explicitly selected a zero required deposit.

Final static audit: 181 PHP and 28 frontend JavaScript files checked, zero syntax failures or missing routes/migrations. Final screenshot: driveease-owner-dashboard.png in the visualization output directory.

## Full system audit — 31 October 2026

See SYSTEM-AUDIT-20261031.md for the role-by-role browser journey, coverage matrix, fixes and remaining failures. Current verified counts: 86 database integration assertions, 109 core HTTP assertions, 164 extended system HTTP assertions, seven process races, 18 unit assertions, 12 transport checks, eight process/image checks and two real API error-boundary cases. Anonymous access was checked across every top-level active API. The customer/staff/admin browser journey reached Completed with inspection, extension, receipt and deposit settlement; reports/CSV, module navigation, maintenance-date availability and repaired-vehicle clearance were also exercised. Source syntax/required routes passed.

The application backup restored in isolation and Windows job results were zero. **The live mysql system-table check did not fully pass:** transaction_registry corruption remains unresolved despite all 26 application tables reporting OK. Do not report this audit as clean production certification. No MySQL restart or real business-record mutation was performed by the audit.

Final audit cleanup: isolated PHP/browser closed, MySQL kept running. Six actual Apache private/internal-path requests returned 403; live health remained OK. Static audit checked 182 PHP and 28 JavaScript files successfully.

## Fix verification — 31 October 2026

The unused `mysql.transaction_registry` was rebuilt from the installed MariaDB system schema after confirming no system-versioned tables, replication, or binary logging. Its original files were preserved privately. The `mysql.db` grant index was rebuilt with USE_FRM after a logical grant backup. MySQL remained running. A subsequent full mysqlcheck reports all application and system tables OK; health returns ok/database true. The underlying cause of the earlier corruption is still unknown; this check does not establish long-term disk stability.

Cancelled, rejected, and no-show bookings now require an explicit administrator financial decision. The final rental charge may be zero up to the agreed original amount, requires a reason, is audited, and cannot be silently edited. The original quote remains recorded; billing shows Settlement Review until decided. Paid credit and deposits remain separate; external refunds still require the existing recorded refund workflow. No cancellation penalty is invented automatically.

Reports now calculate summaries across the entire filter, paginate rows, and export all matching rows up to an explicit 10,000-row limit. Fleet days use recorded physical release/return times clipped to the interval, with missing legacy history identified separately. Completed maintenance costs are separated from quoted costs. Booking values are not earned revenue and deposits remain separate from rental cash reports. Exports should be generated during a quiet period because pages do not represent a database snapshot under concurrent writes.

Verification: 110 integration assertions; 169 extended HTTP assertions including all six reports, full-filter totals across pagination and invalid limits; seven simultaneous-process conflict scenarios; seven encryption/tamper assertions; syntax/route audit of 186 PHP and 28 JavaScript files. Encrypted bundle recovery staged and verified database SQL plus 13 uploaded files without overwriting live data.

The daily 18:00 Windows task now runs `backup.php --verify --bundle` while this user is signed in. It verifies SQL restoration, creates an authenticated encrypted bundle containing SQL, identity documents, inspection photos and vehicle images, and verifies the copied archive. Destination selected by the user: `C:/Users/User/Pictures/DriveEase Backups`. This remains on the same computer and does not protect against loss of this computer.

Recovery key: private `backend/storage/keys/backup.key`. Keep a separate protected copy of this key; without it the encrypted bundle cannot be restored. Do not publish or store the key beside the encrypted archive. Recovery command: `php backend/cli/restore-bundle.php "PATH/FILE.debackup" "PATH/backup.key"`. This verifies/decrypts into private `backend/storage/restores`, without changing the live database. Import staged database.sql into a fresh database and restore document/photo files to the corresponding private directories and vehicle images to frontend/uploads/vehicles. Preserve relative names, deploy matching application code, configure the new database, validate in staging, and reconcile any transactions after the backup before switching traffic.

These changes resolve the observed local defects. Public production deployment still requires HTTPS, deployment access controls, a genuinely separate backup destination and recovery key custody, and operational monitoring. Post-completion accounting reversals, policy-specific automation and breakdown replacement workflows remain outside this implementation.
