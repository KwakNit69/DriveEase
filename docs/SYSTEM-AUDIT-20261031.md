# Full system audit — 31 October 2026

## Result

The main rental lifecycle works through the browser as Customer, Staff and Administrator. Every active top-level API was checked for anonymous access, and additional role/ownership boundaries were exercised. Several usability and operational defects were fixed and retested. This is a broad functional audit, not a claim that every possible combination or production failure mode has been certified.

**Production sign-off is blocked by a database infrastructure finding:** `mysqlcheck` reports `mysql.transaction_registry` as corrupt, with unavailable encryption/key and corrupted-index warnings. A subsequent `SHOW CREATE TABLE` returned error 1932 (table does not exist in engine). All **26 DriveEase application tables** passed. Live application health and the application backup restore check passed. No database restart or destructive system-table repair was performed during this audit. See DATABASE-INCIDENT.md.

## Isolation and evidence

- Fresh audit database: `driveease_test_audit_20261031_full`, created from the data-free schema plus role seeds; migrations replayed successfully.

- Browser: temporary loopback PHP server on port 8093; synthetic Customer/Staff/Administrator accounts, clearly marked fake document/photos, private test storage and test session directory.

- Original live business counts remained **3 users, 2 reservations, 1 payment**. Normal workflow mutations were submitted only to the isolated copy. Some synthetic ledger/component fixtures were deliberately seeded for targeted negative tests; these are distinguished below.

- Synthetic CSV export was downloaded and inspected. Header/row values matched the report, including exact displayed refund/net amounts of 100.25/2899.75 in that scenario.

- Screenshots: `audit-customer-completed.png` and `audit-maintenance-available.png` in the visualization output directory. Runtime transcripts are private under `tests/.runtime`.

## Browser walkthrough

The main journey used the normal forms, without directly editing the rental's status or dates in SQL:

1. Registration rejected mismatched passwords; corrected registration and login succeeded.

2. Browsing was denied before ID submission. Profile/contact/license fields were saved.

3. A marked synthetic driver-license image uploaded successfully. Inline preview worked. Optional OCR was unavailable and now shows the manual-review fallback clearly.

4. Staff signed in, reviewed and approved the synthetic document.

5. Customer selected a car, checked dates, reviewed price/deposit/terms, and submitted a Pending booking.

6. Staff approved the booking, recorded simulated physical arrival and a synthetic agreement reference, and entered counter payment. Overpayment was rejected. The receipt opened with the correct reference/customer/car/amount; no physical printing was submitted.

7. Checkout inspection/photo saved. Release before scheduled pickup was rejected. Release succeeded once pickup time, payment and inspection conditions were satisfied.

8. A priced extension was requested and approved in the UI. The return date/total refreshed immediately, and an additional counter payment settled the extension. The new payment appeared in the list immediately after the fix.

9. Daily operations showed the Active rental, release time, scheduled return, Paid status and zero balance.

10. Staff marked physical return. A return odometer below checkout was rejected; the corrected reading/photo saved. Staff proposed a documented synthetic assessment.

11. Administrator could not apply deposit money before assessment approval. After approving the assessment, a 50.00 deposit allocation succeeded; returning the unused 450.00 left the held balance zero. Rental cash payments were not fabricated by this allocation.

12. Completion was blocked until settlement, then succeeded. Customer signed in and saw the rental as **Completed**.

Additional browser checks:

- Administrator opened Vehicles, Customers, Maintenance, Refunds, Accounts, Settings, Activity Log, Notifications and Account Security without application error messages. Sensitive credential changes were exercised by the HTTP tests rather than changing a real user's browser credentials.

- Reports generated and CSV export downloaded. Mark all notifications read updated the list and unread badge.

- A maintenance window for November 10–11 was entered through the UI. Customer availability for November 10–11 was rejected with submission disabled; November 12–13 was quoted successfully with submission enabled.

- Administrator cleared an isolated Unavailable vehicle using its completed repair record, a review note, and an explicit roadworthiness attestation. The form reset correctly afterwards.

- A separately seeded Returned rental/checkout inspection tested the return-inspection-to-assessment handoff: saving the return photo immediately exposed the assessment form, without reopening the rental. This component fixture was not presented as a second naturally completed rental journey.

- No uncaught application console errors were observed in the reviewed customer session. Some browser automation clicks reported a timeout while the application had already completed/rerendered; state was inspected before any retry, avoiding duplicate submissions.

## Automated coverage

| Suite | Verified outcome |

| --- | --- |

| Unit | 18 assertions |

| Database integration | 86 assertions, including safety-clearance permission, active/returned holds, attestation and stale repair evidence |

| Core HTTP workflow | 109 assertions, plus lifecycle/history/billing/notification checks |

| Extended system HTTP audit | 164 assertions |

| Concurrency | 7 actual competing-process scenarios |

| Frontend transport errors | 12 assertions |

| Process/image limits | 8 assertions |

| API exception/fatal boundary | 2 real HTTP failure cases |

| Offline source/route audit | PHP/JavaScript syntax and required routes/migrations passed |

Extended HTTP checks include every active top-level API's anonymous boundary; Customer/Staff/Admin access; five failed login attempts followed by throttling; foreign-origin and invalid-token rejection; settings save/read/validation; account creation/duplicate email/inactivation; vehicle creation/edit/duplicate plate/image upload/rejected invalid image; maintenance ranges/duplicates/start/completion/cancellation; customer edits; replacement rejection, re-offer, stale-price rejection, acceptance and cancellation; refund creation/admin approval/reference/limit/cancellation rules; cash-report consistency; and audit-event filters.

Concurrent cases: same-car overlapping bookings; one customer's competing bookings; disjoint bookings; duplicate maintenance; booking versus maintenance; extension approval versus a conflicting booking; competing deposit refunds.

## Defects fixed during the audit

| Finding | Fix and verification |

| --- | --- |

| Payment saved while list still said no records | Refreshes the visible payment list without clearing the payment feedback. Retested with a second browser payment |

| Extension/deposit changes left rental details stale | Reloads details and the corresponding list after successful actions. Browser date/price/deposit changes verified |

| Return inspection did not activate assessment controls | Refreshes the assessment after inspection save. Separate browser handoff regression passed |

| Details could show one booking while status form selected another | Selecting/deep-linking details now selects the matching status-form reservation. Browser test completed the intended rental |

| Old details could arrive after switching/closing | Request sequencing rejects stale detail responses and hides old action forms while loading |

| Optional OCR used generic save-uncertainty wording | Safe OCR-unavailable code and read-only POST transport handling; browser and transport regressions passed |

| Unavailable cars had no supported repair-clearance path | Administrator-only completed-maintenance evidence, note, attestation and hold checks; transactionally audited; browser/API/integration tests passed |

| Vehicle edits could race lifecycle status changes | Vehicle update now locks the vehicle row and checks its current status in the transaction; stale Available edit during maintenance rejected |

| Fleet form retained an edited record after save | Resets to a genuine New vehicle form after reload |

| Missing management audit entries/filters | Accounts, settings and vehicle-photo writes now append transaction-local audit entries; vehicle/maintenance/account/settings filters tested |

## Infrastructure checks

Live `health.php` returned `ok=true`, and all application tables checked OK. Both installed Windows jobs reported last result 0. The latest application SQL backup was restored and checked in a separate generated database, then only that generated verification database was removed. These checks do not cover the corrupt mysql system table or private uploaded-file disaster recovery.

No MySQL shutdown was performed. The temporary browser server is stopped at audit completion; audit database/test evidence are retained for inspection.

## Remaining limitations and unverified areas

1. **Blocking infrastructure finding:** internal `mysql.transaction_registry` corruption remains unresolved. An information_schema metadata search reported no system-versioned tables, but that does not prove the server is healthy or justify dropping system metadata without a recovery plan. The initiating cause is unknown.

2. OCR recognition accuracy was not tested because Tesseract is not installed/configured; upload/preview/manual review and OCR process limits/fallback were tested.

3. Cancellation/no-show/early-return financial adjustments still require defined owner policy and a formal adjustment workflow. A terminal status alone does not recalculate the original rental charge. Post-completion reversals remain restricted.

4. Reporting still distinguishes imperfectly between reserved days, actual vehicle usage and earned revenue. Fleet/popularity/customer booking-value metrics are not a certified utilization/accounting model. Large-result limits and complete multi-year reconciliation/pagination remain to be tested/improved.

5. Notification/document/list limits have no complete server pagination workflow; bulk/high-volume operation has not been certified.

6. Backups are local database backups. Encrypted off-machine backups, uploaded-document/photo backup recovery, retention and restore on different hardware remain outstanding. Scheduled jobs depend on a signed-in Windows session and available MySQL.

7. No external bank/card transfer, tax invoice, actual printer output, email/SMS delivery, production TLS/proxy deployment, penetration test, sustained load test, crash/power-loss drill or exhaustive accessibility/mobile-browser matrix was claimed.

The appropriate conclusion is **core workflows function and the audited regressions pass, with a remaining database infrastructure blocker and documented production gaps**.

## Final cleanup and public access verification

The temporary audit PHP server (verified process command for port 8093) and its browser tab were closed. The real Apache/MySQL services remained running. Actual Apache requests returned 403 for automated backup metadata, test seed credentials, the internal clearance helper, the backup CLI script, the database schema and the archived admin controller. Live health still returned ok=true after cleanup. Final static check covered 182 PHP and 28 frontend JavaScript files with no syntax or required-route failures.

## Fix verification — 31 October 2026

The unused `mysql.transaction_registry` was rebuilt from the installed MariaDB system schema after confirming no system-versioned tables, replication, or binary logging. Its original files were preserved privately. The `mysql.db` grant index was rebuilt with USE_FRM after a logical grant backup. MySQL remained running. A subsequent full mysqlcheck reports all application and system tables OK; health returns ok/database true. The underlying cause of the earlier corruption is still unknown; this check does not establish long-term disk stability.

Cancelled, rejected, and no-show bookings now require an explicit administrator financial decision. The final rental charge may be zero up to the agreed original amount, requires a reason, is audited, and cannot be silently edited. The original quote remains recorded; billing shows Settlement Review until decided. Paid credit and deposits remain separate; external refunds still require the existing recorded refund workflow. No cancellation penalty is invented automatically.

Reports now calculate summaries across the entire filter, paginate rows, and export all matching rows up to an explicit 10,000-row limit. Fleet days use recorded physical release/return times clipped to the interval, with missing legacy history identified separately. Completed maintenance costs are separated from quoted costs. Booking values are not earned revenue and deposits remain separate from rental cash reports. Exports should be generated during a quiet period because pages do not represent a database snapshot under concurrent writes.

Verification: 110 integration assertions; 169 extended HTTP assertions including all six reports, full-filter totals across pagination and invalid limits; seven simultaneous-process conflict scenarios; seven encryption/tamper assertions; syntax/route audit of 186 PHP and 28 JavaScript files. Encrypted bundle recovery staged and verified database SQL plus 13 uploaded files without overwriting live data.

The daily 18:00 Windows task now runs `backup.php --verify --bundle` while this user is signed in. It verifies SQL restoration, creates an authenticated encrypted bundle containing SQL, identity documents, inspection photos and vehicle images, and verifies the copied archive. Destination selected by the user: `C:/Users/User/Pictures/DriveEase Backups`. This remains on the same computer and does not protect against loss of this computer.

Recovery key: private `backend/storage/keys/backup.key`. Keep a separate protected copy of this key; without it the encrypted bundle cannot be restored. Do not publish or store the key beside the encrypted archive. Recovery command: `php backend/cli/restore-bundle.php "PATH/FILE.debackup" "PATH/backup.key"`. This verifies/decrypts into private `backend/storage/restores`, without changing the live database. Import staged database.sql into a fresh database and restore document/photo files to the corresponding private directories and vehicle images to frontend/uploads/vehicles. Preserve relative names, deploy matching application code, configure the new database, validate in staging, and reconcile any transactions after the backup before switching traffic.

These changes resolve the observed local defects. Public production deployment still requires HTTPS, deployment access controls, a genuinely separate backup destination and recovery key custody, and operational monitoring. Post-completion accounting reversals, policy-specific automation and breakdown replacement workflows remain outside this implementation.
