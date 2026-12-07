# Rental workload improvements — 31 October 2026

The seven recommended improvements now have working local implementations. These additions preserve existing rentals and do not certify every production scenario.

| Improvement                           | Where to use it                                                                                                                                                                                                                   |
| ------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Maintenance ranges                    | Maintenance: scheduled start and planned end, inclusive whole days. Multiple non-overlapping ranges are permitted. Booking quotes, submission, approval, release, replacement acceptance and extension approval check conflicts.  |
| Extensions                            | Reservations → Details → Extensions and security deposit. Customer or staff calculates the new total at the original agreed rate and requests a later return. Staff approves or rejects; approval rechecks conflicts under locks. |
| Separate deposits                     | The same Details panel shows held balance and append-only received/refunded entries. Authorized counter staff records actual money movements with references. Deposits never count as rental payments or revenue.                 |
| Reminders                             | Windows task `DriveEase reminders`, every 15 minutes: upcoming pickup/return, overdue rental, license expiring within 30 days/expired, and maintenance due by tomorrow. Repeated runs deduplicate notifications.                  |
| Owner action dashboard                | Overview: today's pickups/returns, overdue rentals, unpaid rentals, booking/document/extension/assessment decisions, maintenance due, and latest backup/check status. Cards open the relevant module.                             |
| Clear pricing and terms               | Settings: required deposit, mileage, fuel and cancellation wording. Customer quote displays these before submission; the booking stores its agreed policy and deposit. Changed quote terms require review again.                  |
| Automatic backups and recovery checks | Windows task `DriveEase daily backup`, 18:00 Asia/Manila: private consistent SQL dump, SHA-256 manifest, restore into a uniquely named temporary database, table checks, then removal of only that generated database.            |

## Rules and limits

- The user selected a **₱0 required deposit** for now. Change Settings to require a deposit on new bookings. Historical bookings retain their prior required amount (zero if unknown). Release checks the agreed deposit; completion requires the deposit fully settled through refunds and approved deductions. Actual receipt/refund remains a staff action, not a bank transfer.
- Administrators may apply a documented deposit deduction to an approved return assessment after physical return. The amount cannot exceed held funds, unapplied approved charges, or the outstanding bill. The ledger reduces held funds and settles that bill amount without creating a new cash payment. Staff can return the unused remainder. Automatic penalties, arbitrary forfeiture, and reversible/post-completion adjustments remain future work. Cash-payment reports exclude these noncash allocations; the billing summary shows deposit_applied separately.
- Extensions use started 24-hour periods and the booking's historical rate. Approval changes scheduled return and total rental amount, never records a payment. Collect the additional balance separately. Pending requests do not reserve extra dates; approval may fail if another booking wins that period. Legacy bookings with an unknown historical rate need manual review.
- Planned maintenance has an inclusive start/end day. In-progress work or an overdue uncompleted maintenance record remains a safety hold until staff completes/cancels it. Historical open maintenance without an end remains open-ended until reviewed. Physical Returned/safety holds remain enforced. Existing historical duplicates are preserved.
- Licence reminders do not approve documents or edit customer identity. Physical arrival, vehicle handover/return, inspections, damage decisions and refunds remain human-confirmed.
- Terms default to asking the counter where no owner policy exists. The owner should enter real mileage/fuel/cancellation terms in Settings. No automatic late fee or cancellation penalty was invented.
- Reminders are in-app only. No email/SMS service was connected and no external messages were sent.
- Scheduled jobs run while the installing Windows user is signed in, with XAMPP MySQL available. Missed daily backups catch up when available. Neither task starts/stops MySQL. Reinstall tasks after moving the project or changing its PHP path. No permanent PHP worker is needed.
- Backups are private **local database backups**, not encrypted/off-machine backups or a backup of private uploaded documents/photos. Protect/copy private files and database backups to separate storage for disaster recovery. No automatic deletion/retention policy was imposed. Failed job results appear in Task Scheduler; Overview flags a recorded recent failure. A successful local restore drill does not certify disaster recovery on different hardware.

## Setup and commands

On this machine, migrations were applied after a backup; both scheduled tasks were installed and manually executed successfully with result 0. MySQL remained running during this upgrade.

For another local installation:

```powershell
php backend/cli/migrate.php
./Install-DriveEaseTasks.ps1
php backend/cron/rental-lifecycle.php
php backend/cli/backup.php --verify
```

Fresh databases can import `database/schema.sql` and `database/roles.sql`. The migrator applies the workflow foundation and later migrations in filename order, with per-statement checksums. Back up before applying DDL.

Backup files and manifests are under `backend/storage/backups/automated` (or the configured storage root). To verify the latest checksum/restore again, run `php backend/cli/verify-backup.php`. It restores into `driveease_restorecheck_<timestamp>_<random>` and never imports over the live database.

Scheduled tasks use default XAMPP database settings unless the Windows job environment supplies `DRIVEEASE_DB_*`. For restricted hosting, use a dedicated backup account with only necessary privileges; the local restore drill also needs permission to create/drop its isolated verification database.

## Verification

See TEST-REPORT.md for final automated counts. Coverage includes date boundaries, rate/policy snapshots, extension decision authorization and conflict rechecks, idempotent deposit entries, refund limits, release/closure gates, and actual competing processes for extension-versus-booking and double refunds. HTTP checks cover owner-only APIs and the full original rental lifecycle. Live business record counts remain 3 users, 2 reservations and 1 payment; no synthetic business transactions were inserted into the live database.
