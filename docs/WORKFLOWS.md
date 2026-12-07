# DriveEase operating workflow

> **31 October operations update:** maintenance date ranges, extensions, separate deposits, configurable snapshotted rental terms, owner action counts, scheduled reminders and verified local backups are now implemented. See [current operating instructions](OPERATIONS-UPGRADE.md). Earlier descriptions of all-date planned maintenance holds or missing extensions/deposits describe the previous version. Required deposit remains zero by user choice.

## Customer

1. Register, sign in, and complete My Profile. Identity details include birth date, address, license number/expiry, and emergency contact.

2. Upload a Driver License or Valid ID in Documents. An accepted pending upload unlocks browsing; this does **not** authorize rental.

3. Staff reviews the actual document against the current identity information. A valid approved Driver License is mandatory for booking and release. OCR is optional assistance only; it never approves identity. Profile edits to name, birth date, license number, or expiry invalidate existing approvals.

4. In Vehicles, select a car and future pickup/return times. Check availability and the estimate, then submit. Charges use started 24-hour periods. One open reservation per customer is currently the business policy, including an unsettled Returned rental.

5. Follow notifications and Reservations. Pending/Confirmed bookings may be cancelled with a reason. Review replacement offers before accepting the current price.

6. At the counter, sign the rental agreement, pay, and receive the inspected vehicle from staff.

7. On return, wait for the return inspection, assessment decision, and final settlement. Open payment receipts from reservation details. Account Security changes the password and revokes other sessions.

## Staff

1. Review Documents. Use Preview to enlarge identification in the page. Compare the profile with the original; a changed identity fingerprint prevents approving an obsolete review. Reject with a reason. A Driver License approval requires license number, birth date, and unexpired license data.

2. Approve or reject Pending reservations through Reservations. Review dates, identity, and operational vehicle condition. Replacement offers currently require Administrator and a Pending booking.

3. When the customer physically arrives, use **Counter check-in** for a Confirmed reservation. Confirm presence and record the accepted/signed paper agreement reference. This moves the booking to For Release.

4. Record counter payment in Payments. Partial recorded payments are supported; this implementation requires the entire rental bill to be paid before release. Payment status never advances reservation status.

5. Save a Checkout inspection with mileage, fuel, condition, and a mandatory condition image. Choose Active only when physically handing over the car. Eligibility, payment, maintenance, and availability are rechecked. Release time and actor are recorded.

6. Daily operations lists rentals awaiting release, Active rentals, and Returned rentals, including plate/customer, actual release, expected return, payment state, balance, and overdue indicator. Return to Reservations to make lifecycle changes.

7. Mark an Active rental Returned only when receiving the car. This records actual return and actor, and holds the car out of the catalog pending inspection/closure.

8. Save the Return inspection and photo. Mileage cannot decrease. Damage creates an Unavailable safety hold that closure does not clear. Propose documented manual mileage/fuel/damage charges, including a zero-charge assessment when appropriate.

9. Obtain the administrator's assessment decision; collect any balance or resolve refundable credit/pending refunds. Only then choose Completed. Inspection, assessment, and settlement are enforced on the server.

## Administrator

Perform staff operations; manage accounts, settings, pricing, maintenance, reports, and audit. Decide return assessments and verify actual external refunds before marking them completed. A receipt is a counter-payment acknowledgment, not a tax invoice. Post-completion financial adjustments are deliberately blocked until a formal reversal/adjustment workflow is implemented.

Maintenance remains conservative: all Pending/In Progress maintenance blocks bookings, because the current schema has no planned end time. Starting work is blocked while the vehicle is physically Active. New open maintenance is rejected while any unexpired open booking or physical Active rental exists. Resolve or reassign bookings first. One open maintenance hold per car is allowed; non-cancelled records cannot share the same car/scheduled day, including completed history. Editing the same record is permitted and cancelled records free the slot. Existing historical conflicts are not automatically removed. Review safety holds manually; do not mark damaged cars Available merely to unblock a booking.

## Central status reference

| Current state | Permitted next state | Conditions |

| --- | --- | --- |

| New | Pending | Valid approved license/profile; future dates; locked availability/customer check; agreed rate snapshot |

| Pending | Confirmed | Staff/admin; eligibility and maintenance/overlap check |

| Pending | Rejected | Staff/admin; reason of at least five characters |

| Pending | Cancelled | Owner or staff/admin; reason required |

| Confirmed | For Release | Counter check-in records physical presence and accepted/signed agreement reference |

| Confirmed | Cancelled | Owner or staff/admin; reason required |

| Confirmed | No Show | Staff/admin; one-hour grace period elapsed; reason required |

| For Release | Active | Staff/admin; within scheduled period; current eligibility; full rental payment; Checkout inspection/photo; no operational or physical conflict |

| For Release | Cancelled | Staff/admin; reason required |

| Active | Returned | Staff/admin attests physical receipt; actual return time/actor recorded |

| Returned | Completed | Return inspection/photo; assessment Approved/Rejected; zero balance/credit; no pending refunds |

| Completed, Cancelled, Rejected, No Show | None | Terminal; no silent reopening |

No Show is unavailable after counter check-in, since physical presence has already been recorded. The one-hour grace period is fixed in this release; configurable policy is outstanding.

Creation, transitions, payment events, inspection records, verification changes, and maintenance updates write metadata-only audit/history as appropriate. Transactional notification writes roll back with core booking, lifecycle, payment, and review operations. Event keys suppress duplicate lifecycle/reminder notifications.

## Scheduled reminders

Run `php backend/cron/rental-lifecycle.php` from Windows Task Scheduler or hosting cron. It creates upcoming pickup/return and overdue reminders without changing physical rental states. Repeated runs do not duplicate the same reminder. Scheduling is optional infrastructure: Daily operations computes overdue flags without a permanently running worker.

## Historical data

Existing records are preserved. Older bookings may have no daily-rate snapshot, release/check-in timestamps, or status history. Unknown historical facts are not invented. Their original total remains authoritative. Historical Pending edits without a known agreed rate are blocked for manual review; existing historical records are not silently repriced.
