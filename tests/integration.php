<?php
/** Requires a disposable migrated database. Never runs against driveease_db. */
if (
  PHP_SAPI !== "cli" ||
  !preg_match('/^driveease_test_[a-zA-Z0-9_]+$/', (string) getenv("DRIVEEASE_DB_NAME"))
) {
  exit("Set DRIVEEASE_DB_NAME to an isolated driveease_test_* database.\n");
}
require_once __DIR__ . "/../backend/includes/connection.php";
require_once __DIR__ . "/../backend/includes/auth.php";
require_once __DIR__ . "/../backend/includes/reservation-functions.php";
require_once __DIR__ . "/../backend/includes/payment-functions.php";
require_once __DIR__ . "/../backend/includes/verification.php";
require_once __DIR__ . "/../backend/includes/maintenance-conflicts.php";
require_once __DIR__ . "/../backend/includes/rental-tools.php";
require_once __DIR__ . "/../backend/includes/vehicle-clearance.php";
$pdo = de_db();
$count = 0;
function ok(bool $value, string $label): void
{
  global $count;
  if (!$value) {
    throw new RuntimeException("FAIL: " . $label);
  }
  $count++;
  echo "PASS: " . $label . PHP_EOL;
}
function denied(callable $call, string $label): void
{
  global $pdo;
  $pdo->exec("SAVEPOINT negative_case");
  try {
    $call();
  } catch (DomainException | InvalidArgumentException $e) {
    $pdo->exec("ROLLBACK TO SAVEPOINT negative_case");
    ok(true, $label);
    return;
  }
  $pdo->exec("ROLLBACK TO SAVEPOINT negative_case");
  throw new RuntimeException("FAIL: accepted " . $label);
}
function value(string $sql, array $args = []): mixed
{
  global $pdo;
  $q = $pdo->prepare($sql);
  $q->execute($args);
  return $q->fetchColumn();
}
$pdo->beginTransaction();
try {
  foreach (["Administrator", "Staff", "Customer"] as $role) {
    $pdo
      ->prepare(
        "INSERT INTO roles(role_name) VALUES(?) ON DUPLICATE KEY UPDATE role_name=VALUES(role_name)",
      )
      ->execute([$role]);
  }
  $users = [];
  $password = password_hash("Isolated-test-password-987!", PASSWORD_DEFAULT);
  foreach (["Administrator", "Staff", "Customer"] as $role) {
    $pdo
      ->prepare(
        "INSERT INTO users(role_id,first_name,last_name,email,password,status) VALUES(?,'Test','Fixture',?,?,'Active')",
      )
      ->execute([
        value("SELECT role_id FROM roles WHERE role_name=?", [$role]),
        strtolower($role) . "-" . bin2hex(random_bytes(5)) . "@example.invalid",
        $password,
      ]);
    $users[$role] = (int) $pdo->lastInsertId();
  }
  $admin = $users["Administrator"];
  $staff = $users["Staff"];
  $customer = $users["Customer"];
  $pdo
    ->prepare(
      "INSERT INTO customers(user_id,address,date_of_birth,driver_license_no,license_expiry,emergency_contact,status) VALUES(?,'Test address','1990-01-01','TEST-LICENSE','2099-12-31','Test contact','Active')",
    )
    ->execute([$customer]);
  $cid = (int) $pdo->lastInsertId();
  $pdo
    ->prepare(
      "INSERT INTO documents(customer_id,document_type,document_name,file_path,status,uploaded_by) VALUES(?,'Driver License','Test-only identity fixture','uploads/documents/test.png','Approved',?)",
    )
    ->execute([$cid, $customer]);
  $pdo->exec(
    "INSERT INTO vehicle_categories(category_name) VALUES('Test category') ON DUPLICATE KEY UPDATE category_name=VALUES(category_name)",
  );
  $category = (int) value(
    "SELECT category_id FROM vehicle_categories WHERE category_name='Test category'",
  );
  $pdo
    ->prepare(
      "INSERT INTO vehicles(category_id,plate_number,vehicle_name,transmission,fuel_type,daily_rate,status) VALUES(?,?,'Test vehicle','Automatic','Gasoline','1000.10','Available')",
    )
    ->execute([$category, "TEST-" . bin2hex(random_bytes(4))]);
  $vid = (int) $pdo->lastInsertId();
  $rangeStart = date("Y-m-d", time() + 86400 * 20);
  $rangeEnd = date("Y-m-d", time() + 86400 * 22);
  $pdo
    ->prepare(
      "INSERT INTO maintenance(vehicle_id,service_type,schedule_date,planned_end_date,status) VALUES(?,'Date range test',?,?,'Pending')",
    )
    ->execute([$vid, $rangeStart, $rangeEnd]);
  $rangeId = (int) $pdo->lastInsertId();
  ok(
    de_vehicle_maintenance_overlap($pdo, $vid, $rangeStart . " 12:00:00", $rangeEnd . " 12:00:00"),
    "Rental overlapping maintenance range blocked",
  );
  ok(
    !de_vehicle_maintenance_overlap(
      $pdo,
      $vid,
      date("Y-m-d H:i:s", time() + 86400 * 18),
      $rangeStart . " 00:00:00",
    ),
    "Rental ending at maintenance start is permitted",
  );
  ok(
    !de_vehicle_maintenance_overlap(
      $pdo,
      $vid,
      date("Y-m-d 00:00:00", time() + 86400 * 23),
      date("Y-m-d 00:00:00", time() + 86400 * 24),
    ),
    "Rental after maintenance end is permitted",
  );
  $pdo
    ->prepare("UPDATE maintenance SET status='Cancelled' WHERE maintenance_id=?")
    ->execute([$rangeId]);
  $maintenanceDate = date("Y-m-d", time() + 86400 * 10);
  denied(
    fn() => de_assert_maintenance_slot($pdo, $vid, 0, "", "Pending"),
    "Maintenance requires a scheduled date",
  );
  $pdo
    ->prepare(
      "INSERT INTO maintenance(vehicle_id,service_type,schedule_date,status) VALUES(?,'Test service',?,'Pending')",
    )
    ->execute([$vid, $maintenanceDate]);
  $mid = (int) $pdo->lastInsertId();
  denied(
    fn() => de_assert_maintenance_slot($pdo, $vid, 0, $maintenanceDate, "Pending"),
    "Duplicate same-car same-date maintenance blocked",
  );
  denied(
    fn() => de_assert_maintenance_slot(
      $pdo,
      $vid,
      0,
      date("Y-m-d", time() + 86400 * 11),
      "Pending",
    ),
    "Second open maintenance hold blocked",
  );
  de_assert_maintenance_slot($pdo, $vid, $mid, $maintenanceDate, "Pending");
  ok(true, "Editing own maintenance excludes current record");
  $pdo
    ->prepare("UPDATE maintenance SET status='Cancelled' WHERE maintenance_id=?")
    ->execute([$mid]);
  de_assert_maintenance_slot($pdo, $vid, 0, $maintenanceDate, "Pending");
  ok(true, "Cancelled maintenance frees slot");
  $pdo
    ->prepare("UPDATE maintenance SET status='Completed' WHERE maintenance_id=?")
    ->execute([$mid]);
  denied(
    fn() => de_assert_maintenance_slot($pdo, $vid, 0, $maintenanceDate, "Completed"),
    "Completed maintenance cannot be duplicated",
  );
  $session = [
    "user_id" => $customer,
    "role_name" => "Customer",
    "auth_hash" => hash("sha256", $password),
    "authenticated_at" => time(),
    "last_activity" => time(),
  ];
  ok(de_validate_session($pdo, $session), "Active database-backed session");
  $expired = $session;
  $expired["last_activity"] = time() - 1801;
  ok(!de_validate_session($pdo, $expired), "Idle session expires");
  $pdo->prepare("UPDATE users SET status='Suspended' WHERE user_id=?")->execute([$customer]);
  ok(!de_validate_session($pdo, $session), "Suspension revokes existing authorization");
  $pdo->prepare("UPDATE users SET status='Active' WHERE user_id=?")->execute([$customer]);
  $changed = $session;
  $changed["role_name"] = "Staff";
  ok(!de_validate_session($pdo, $changed), "Stale or forged role rejected");
  $changed = $session;
  $changed["auth_hash"] = "old";
  ok(!de_validate_session($pdo, $changed), "Password reset revokes other sessions");
  [$allowed] = de_eligibility($pdo, $cid);
  ok($allowed, "Approved unexpired license permits renting");
  $booking = [
    "customer_id" => $cid,
    "vehicle_id" => $vid,
    "pickup" => new DateTimeImmutable("+2 hours"),
    "dropoff" => new DateTimeImmutable("+26 hours"),
    "actor_id" => $customer,
    "status" => "Pending",
    "request_key" => "test-booking-" . bin2hex(random_bytes(12)),
  ];
  $pdo->exec("SAVEPOINT policy_case");
  $pdo->exec(
    "INSERT INTO system_settings(setting_key,setting_value) VALUES('security_deposit','123.45') ON DUPLICATE KEY UPDATE setting_value='123.45'",
  );
  $policyRid = driveease_save_reservation($pdo, $booking);
  ok(
    value("SELECT required_deposit FROM reservations WHERE reservation_id=?", [$policyRid]) ===
      "123.45",
    "Configured deposit is snapshotted on new booking",
  );
  $pdo->exec(
    "UPDATE system_settings SET setting_value='999.00' WHERE setting_key='security_deposit'",
  );
  ok(
    value("SELECT required_deposit FROM reservations WHERE reservation_id=?", [$policyRid]) ===
      "123.45",
    "Later policy changes do not reprice existing deposit",
  );
  $pdo->exec("ROLLBACK TO SAVEPOINT policy_case");
  denied(
    fn() => driveease_save_reservation($pdo, $booking + ["expected_policy" => str_repeat("0", 64)]),
    "Changed rental terms require a new quote",
  );
  denied(
    fn() => driveease_save_reservation($pdo, $booking + ["expected_rate" => "999.99"]),
    "Stale quote cannot silently change the agreed booking price",
  );
  $rid = driveease_save_reservation($pdo, $booking);
  ok($rid > 0, "Booking helper path executes");
  ok(driveease_save_reservation($pdo, $booking) === $rid, "Booking retry returns same record");
  de_assert_maintenance_slot(
    $pdo,
    $vid,
    0,
    date("Y-m-d", time() + 86400 * 12),
    "Pending",
    date("Y-m-d", time() + 86400 * 12),
  );
  ok(true, "Maintenance outside booking dates is permitted");
  denied(
    fn() => de_assert_maintenance_slot(
      $pdo,
      $vid,
      0,
      date("Y-m-d"),
      "Pending",
      date("Y-m-d", time() + 86400),
    ),
    "Maintenance overlapping a booking is blocked",
  );
  ok(
    value("SELECT policy_snapshot FROM reservations WHERE reservation_id=?", [$rid]) !== null,
    "Booking stores agreed rental terms snapshot",
  );
  ok(
    (int) value("SELECT COUNT(*) FROM reservation_status_history WHERE reservation_id=?", [
      $rid,
    ]) === 1,
    "Submission has status history",
  );
  ok(
    (int) value("SELECT COUNT(*) FROM notifications WHERE reference_id=? AND user_id=?", [
      $rid,
      $admin,
    ]) === 1,
    "Booking administrator notification",
  );
  ok(
    (int) value("SELECT COUNT(*) FROM notifications WHERE reference_id=? AND user_id=?", [
      $rid,
      $staff,
    ]) === 1,
    "Booking staff notification",
  );
  $duplicate = $booking;
  $duplicate["request_key"] = "other-" . bin2hex(random_bytes(12));
  denied(
    fn() => driveease_save_reservation($pdo, $duplicate),
    "One open reservation per customer under lock",
  );
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Completed", $staff),
    "Pending cannot complete",
  );
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Confirmed", $customer),
    "Customer cannot approve own reservation",
  );
  de_change_reservation_status($pdo, $rid, "Confirmed", $staff);
  $pdo->exec("SAVEPOINT rental_tools_case");
  $r = de_lock_rental($pdo, $rid, $customer);
  $extensionEnd = (new DateTimeImmutable($r["dropoff_date"]))
    ->modify("+2 days")
    ->format("Y-m-d H:i:s");
  $quoted = de_extension_price($r, $extensionEnd);
  de_rental_tool_action($pdo, $rid, $customer, [
    "action" => "extension_request",
    "requested_dropoff" => $extensionEnd,
    "expected_total" => $quoted,
  ]);
  $eid = (int) value("SELECT extension_id FROM rental_extensions WHERE reservation_id=?", [$rid]);
  ok($eid > 0, "Customer requests priced extension");
  denied(
    fn() => de_rental_tool_action($pdo, $rid, $customer, [
      "action" => "extension_request",
      "requested_dropoff" => $extensionEnd,
      "expected_total" => $quoted,
    ]),
    "Duplicate pending extension blocked",
  );
  denied(
    fn() => de_rental_tool_action($pdo, $rid, $customer, [
      "action" => "extension_approve",
      "extension_id" => $eid,
    ]),
    "Customer cannot approve own extension",
  );
  $conflictDay = (new DateTimeImmutable($extensionEnd))->format("Y-m-d");
  $pdo
    ->prepare(
      "INSERT INTO maintenance(vehicle_id,service_type,schedule_date,planned_end_date,status) VALUES(?,'Extension conflict',?,?,'Pending')",
    )
    ->execute([$vid, $conflictDay, $conflictDay]);
  $conflictId = (int) $pdo->lastInsertId();
  denied(
    fn() => de_rental_tool_action($pdo, $rid, $staff, [
      "action" => "extension_approve",
      "extension_id" => $eid,
    ]),
    "Extension approval rechecks maintenance conflicts",
  );
  $pdo
    ->prepare("UPDATE maintenance SET status='Cancelled' WHERE maintenance_id=?")
    ->execute([$conflictId]);
  de_rental_tool_action($pdo, $rid, $staff, [
    "action" => "extension_approve",
    "extension_id" => $eid,
  ]);
  ok(
    value("SELECT dropoff_date FROM reservations WHERE reservation_id=?", [$rid]) === $extensionEnd,
    "Staff approval updates rental return",
  );
  ok(
    value("SELECT total_amount FROM reservations WHERE reservation_id=?", [$rid]) === $quoted,
    "Extension retains agreed historical daily rate",
  );
  $deposit = [
    "action" => "deposit_collect",
    "amount" => "500.25",
    "reference" => "TEST-COUNTER-RECEIPT",
    "request_key" => "deposit-test-" . bin2hex(random_bytes(8)),
  ];
  de_rental_tool_action($pdo, $rid, $staff, $deposit);
  de_rental_tool_action($pdo, $rid, $staff, $deposit);
  ok(
    de_deposit_summary($pdo, $rid)["held"] === "500.25",
    "Deposit retry records one separate balance",
  );
  denied(
    fn() => de_rental_tool_action($pdo, $rid, $customer, $deposit),
    "Customer cannot record received deposit",
  );
  denied(
    fn() => de_rental_tool_action($pdo, $rid, $staff, [
      "action" => "deposit_refund",
      "amount" => "500.25",
      "reference" => "TEST",
      "request_key" => "refund-test-" . bin2hex(random_bytes(8)),
    ]),
    "Deposit refund waits for return or cancellation",
  );
  $pdo->exec("ROLLBACK TO SAVEPOINT rental_tools_case");
  de_sync_due_pickups($pdo);
  de_sync_due_pickups($pdo);
  ok(
    value("SELECT status FROM reservations WHERE reservation_id=?", [$rid]) === "Confirmed",
    "Reminder processing does not imply physical check-in",
  );
  ok(
    (int) value(
      "SELECT COUNT(*) FROM notifications WHERE reference_id=? AND user_id=? AND title='Upcoming pickup'",
      [$rid, $customer],
    ) === 1,
    "Scheduled reminders do not duplicate",
  );
  ok(
    (int) value(
      "SELECT COUNT(*) FROM notifications WHERE reference_id=? AND user_id=? AND title='Reservation Confirmed'",
      [$rid, $customer],
    ) === 1,
    "Approval customer notification",
  );
  $pdo->exec("SAVEPOINT reminder_case");
  $expiry = date("Y-m-d", time() + 86400 * 10);
  $pdo
    ->prepare("UPDATE customers SET license_expiry=? WHERE customer_id=?")
    ->execute([$expiry, $cid]);
  $pdo
    ->prepare(
      "INSERT INTO maintenance(vehicle_id,service_type,schedule_date,planned_end_date,status) VALUES(?,'Reminder fixture',CURDATE(),CURDATE(),'Pending')",
    )
    ->execute([$vid]);
  $reminderMid = (int) $pdo->lastInsertId();
  de_sync_due_pickups($pdo);
  de_sync_due_pickups($pdo);
  ok(
    (int) value("SELECT COUNT(*) FROM notifications WHERE user_id=? AND event_key=?", [
      $customer,
      "license:" . $cid . ":" . $expiry . ":soon",
    ]) === 1,
    "License expiry reminder deduplicates across runs",
  );
  ok(
    (int) value("SELECT COUNT(*) FROM notifications WHERE user_id=? AND event_key=?", [
      $staff,
      "maintenance-due:" . $reminderMid . ":" . date("Y-m-d"),
    ]) === 1,
    "Maintenance reminder reaches staff once",
  );
  $pdo->exec("ROLLBACK TO SAVEPOINT reminder_case");
  $pdo->prepare("UPDATE vehicles SET daily_rate='9000.00' WHERE vehicle_id=?")->execute([$vid]);
  ok(
    value("SELECT daily_rate_snapshot FROM reservations WHERE reservation_id=?", [$rid]) ===
      "1000.10",
    "Agreed rate snapshot survives fleet repricing",
  );
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Active", $staff),
    "Confirmed cannot bypass check-in",
  );
  denied(
    fn() => de_record_checkin($pdo, $rid, $staff, "TEST-AGREEMENT", false),
    "Counter check-in requires physical presence",
  );
  de_record_checkin($pdo, $rid, $staff, "TEST-AGREEMENT-001", true);
  ok(
    value("SELECT status FROM reservations WHERE reservation_id=?", [$rid]) === "For Release",
    "Physical check-in enters For Release",
  );
  $pdo
    ->prepare(
      "UPDATE reservations SET pickup_date=DATE_SUB(NOW(),INTERVAL 10 MINUTE),dropoff_date=DATE_ADD(NOW(),INTERVAL 23 HOUR) WHERE reservation_id=?",
    )
    ->execute([$rid]);
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Active", $staff),
    "Release requires counter payment",
  );
  $payment = [
    "reservation_id" => $rid,
    "payment_method" => "Cash",
    "amount" => "1000.10",
    "status" => "Paid",
    "request_key" => "test-payment-" . bin2hex(random_bytes(12)),
  ];
  $pid = driveease_save_payment($pdo, $payment, $staff);
  ok(driveease_save_payment($pdo, $payment, $staff) === $pid, "Payment retry is idempotent");
  denied(
    fn() => driveease_save_payment($pdo, $payment + ["amount" => "1000.11"], $customer),
    "Customers cannot record payments",
  );
  $p2 = $payment;
  $p2["request_key"] = "overpay-" . bin2hex(random_bytes(12));
  denied(fn() => driveease_save_payment($pdo, $p2, $staff), "Overpayment rejected");
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Active", $staff),
    "Release requires checkout condition photo",
  );
  $pdo
    ->prepare(
      "INSERT INTO rental_inspections(reservation_id,vehicle_id,inspection_type,mileage_km,fuel_level,condition_rating,photo_file,photo_mime,inspected_by) VALUES(?,?,'Checkout',100,'Full','Good','test-fixture.png','image/png',?)",
    )
    ->execute([$rid, $vid, $staff]);
  $pdo->exec("SAVEPOINT deposit_release");
  $pdo
    ->prepare("UPDATE reservations SET required_deposit='100.00' WHERE reservation_id=?")
    ->execute([$rid]);
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Active", $staff),
    "Release requires the agreed security deposit",
  );
  de_rental_tool_action($pdo, $rid, $staff, [
    "action" => "deposit_collect",
    "amount" => "100.00",
    "reference" => "RELEASE-TEST",
    "request_key" => "release-deposit-" . bin2hex(random_bytes(6)),
  ]);
  de_change_reservation_status($pdo, $rid, "Active", $staff);
  ok(
    value("SELECT status FROM reservations WHERE reservation_id=?", [$rid]) === "Active",
    "Recorded deposit permits otherwise valid release",
  );
  $pdo->exec("ROLLBACK TO SAVEPOINT deposit_release");
  de_change_reservation_status($pdo, $rid, "Active", $staff);
  ok(
    value("SELECT status FROM vehicles WHERE vehicle_id=?", [$vid]) === "Rented",
    "Physical release marks vehicle Rented",
  );
  ok(
    value("SELECT released_at FROM reservations WHERE reservation_id=?", [$rid]) !== null,
    "Actual release timestamp recorded",
  );
  $pdo
    ->prepare(
      "INSERT INTO maintenance(vehicle_id,service_type,schedule_date,planned_end_date,completed_date,status) VALUES(?,'Clearance fixture',CURDATE(),CURDATE(),CURDATE(),'Completed')",
    )
    ->execute([$vid]);
  $clearanceMid = (int) $pdo->lastInsertId();
  denied(
    fn() => de_assert_vehicle_clearance(
      $pdo,
      $vid,
      $admin,
      $clearanceMid,
      "Administrator repair review",
      true,
    ),
    "Safety clearance cannot bypass an active rental",
  );
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Completed", $staff),
    "Active cannot skip physical return",
  );
  de_change_reservation_status($pdo, $rid, "Returned", $staff);
  ok(
    value("SELECT status FROM reservations WHERE reservation_id=?", [$rid]) === "Returned",
    "Physical return does not imply completion",
  );
  ok(
    value("SELECT status FROM vehicles WHERE vehicle_id=?", [$vid]) === "Maintenance",
    "Returned vehicle held until inspection and closure",
  );
  denied(
    fn() => de_assert_vehicle_clearance(
      $pdo,
      $vid,
      $admin,
      $clearanceMid,
      "Administrator repair review",
      true,
    ),
    "Safety clearance cannot bypass return settlement",
  );
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Completed", $staff),
    "Completion requires return inspection",
  );
  $pdo
    ->prepare(
      "INSERT INTO rental_inspections(reservation_id,vehicle_id,inspection_type,mileage_km,fuel_level,condition_rating,photo_file,photo_mime,inspected_by) VALUES(?,?,'Return',150,'Full','Good','test-fixture.png','image/png',?)",
    )
    ->execute([$rid, $vid, $staff]);
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Completed", $staff),
    "Completion requires decided return assessment",
  );
  $pdo
    ->prepare(
      "INSERT INTO rental_return_assessments(reservation_id,checkout_mileage_km,return_mileage_km,distance_km,checkout_fuel,return_fuel,total_charge,status,proposed_by,decided_by) VALUES(?,100,150,50,'Full','Full','50.25','Approved',?,?)",
    )
    ->execute([$rid, $staff, $admin]);
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Completed", $staff),
    "Outstanding approved charge prevents completion",
  );
  $pdo->exec("SAVEPOINT deduction_case");
  $pdo
    ->prepare(
      "INSERT INTO security_deposit_entries(reservation_id,entry_type,amount,reference,request_key,recorded_by) VALUES(?,'Collected','100.00','DEDUCTION-TEST',?,?)",
    )
    ->execute([$rid, "deduction-held-" . bin2hex(random_bytes(8)), $staff]);
  $deduction = [
    "action" => "deposit_apply",
    "amount" => "50.25",
    "reference" => "ADMIN-ASSESSMENT-REFERENCE",
    "reason" => "Approved return assessment charges",
    "request_key" => "deduction-test-" . bin2hex(random_bytes(8)),
  ];
  denied(
    fn() => de_rental_tool_action($pdo, $rid, $staff, $deduction),
    "Staff cannot approve deposit deductions",
  );
  $excess = $deduction;
  $excess["amount"] = "50.26";
  denied(
    fn() => de_rental_tool_action($pdo, $rid, $admin, $excess),
    "Deposit deductions cannot exceed approved return charges",
  );
  $cashBefore = driveease_billing_summary($pdo, $rid)["gross_paid"];
  de_rental_tool_action($pdo, $rid, $admin, $deduction);
  de_rental_tool_action($pdo, $rid, $admin, $deduction);
  $deducted = driveease_billing_summary($pdo, $rid);
  ok(
    $deducted["balance"] === "0.00" && $deducted["deposit_applied"] === "50.25",
    "Approved deposit deduction settles charges exactly once",
  );
  ok(
    $deducted["gross_paid"] === $cashBefore,
    "Deposit deduction does not fabricate a new cash payment",
  );
  ok(
    de_deposit_summary($pdo, $rid)["held"] === "49.75",
    "Deduction reduces held deposit separately",
  );
  de_rental_tool_action($pdo, $rid, $staff, [
    "action" => "deposit_refund",
    "amount" => "49.75",
    "reference" => "RETURN-DEPOSIT-REMAINDER",
    "request_key" => "remainder-test-" . bin2hex(random_bytes(8)),
  ]);
  ok(de_deposit_summary($pdo, $rid)["held"] === "0.00", "Unused deposit remainder can be returned");
  $pdo->exec("ROLLBACK TO SAVEPOINT deduction_case");
  $p2 = $payment;
  $p2["amount"] = "50.25";
  $p2["request_key"] = "settlement-" . bin2hex(random_bytes(12));
  driveease_save_payment($pdo, $p2, $staff);
  ok(driveease_billing_summary($pdo, $rid)["balance"] === "0.00", "Exact final settlement");
  $pdo
    ->prepare(
      "INSERT INTO security_deposit_entries(reservation_id,entry_type,amount,reference,request_key,recorded_by) VALUES(?,'Collected','500.25','TEST',?,?)",
    )
    ->execute([$rid, "test-held-" . bin2hex(random_bytes(8)), $staff]);
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Completed", $staff),
    "Completion requires deposit settlement",
  );
  denied(
    fn() => de_rental_tool_action($pdo, $rid, $staff, [
      "action" => "deposit_refund",
      "amount" => "501",
      "reference" => "TEST",
      "request_key" => "refund-over-" . bin2hex(random_bytes(8)),
    ]),
    "Deposit refund cannot exceed held amount",
  );
  de_rental_tool_action($pdo, $rid, $staff, [
    "action" => "deposit_refund",
    "amount" => "500.25",
    "reference" => "TEST-EXTERNAL-RETURN",
    "request_key" => "refund-test-" . bin2hex(random_bytes(8)),
  ]);
  ok(de_deposit_summary($pdo, $rid)["held"] === "0.00", "Returned deposit settles separate ledger");
  de_change_reservation_status($pdo, $rid, "Completed", $staff);
  ok(
    value("SELECT status FROM reservations WHERE reservation_id=?", [$rid]) === "Completed",
    "Settled inspected rental completes",
  );
  ok(
    value("SELECT status FROM vehicles WHERE vehicle_id=?", [$vid]) === "Available",
    "Safe closed rental returns vehicle to service",
  );
  denied(
    fn() => de_assert_vehicle_clearance(
      $pdo,
      $vid,
      $staff,
      $clearanceMid,
      "Administrator repair review",
      true,
    ),
    "Staff cannot clear safety hold",
  );
  denied(
    fn() => de_assert_vehicle_clearance(
      $pdo,
      $vid,
      $admin,
      $clearanceMid,
      "Administrator repair review",
      false,
    ),
    "Roadworthiness attestation required",
  );
  de_assert_vehicle_clearance(
    $pdo,
    $vid,
    $admin,
    $clearanceMid,
    "Administrator reviewed completed repair",
    true,
  );
  ok(true, "Administrator may clear a repaired closed rental hold");
  $pdo->exec("SAVEPOINT stale_repair_case");
  $pdo
    ->prepare(
      "UPDATE rental_inspections SET has_damage=1,created_at=DATE_ADD(NOW(),INTERVAL 1 MINUTE) WHERE reservation_id=? AND inspection_type='Return'",
    )
    ->execute([$rid]);
  denied(
    fn() => de_assert_vehicle_clearance(
      $pdo,
      $vid,
      $admin,
      $clearanceMid,
      "Administrator repair review",
      true,
    ),
    "Old repair cannot clear newer damage",
  );
  $pdo->exec("ROLLBACK TO SAVEPOINT stale_repair_case");
  denied(
    fn() => de_change_reservation_status($pdo, $rid, "Active", $staff),
    "Completed rental cannot reactivate",
  );
  $q = $pdo->prepare(
    "SELECT c.*,u.first_name,u.last_name FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.customer_id=?",
  );
  $q->execute([$cid]);
  $before = $q->fetch();
  $after = $before;
  $after["driver_license_no"] = "CHANGED";
  ok(
    de_invalidate_identity($pdo, $before, $after, $cid, $customer),
    "Identity-critical edit invalidates approval",
  );
  [$allowed] = de_eligibility($pdo, $cid);
  ok(!$allowed, "Identity review blocks new rentals");
  ok(
    (int) value("SELECT COUNT(*) FROM reservation_status_history WHERE reservation_id=?", [
      $rid,
    ]) === 6,
    "Complete lifecycle history retained",
  );
  $pdo->exec("SAVEPOINT terminal_review_case");
  foreach (["Cancelled", "Rejected", "No Show"] as $terminalStatus) {
    $pdo
      ->prepare("UPDATE reservations SET status=? WHERE reservation_id=?")
      ->execute([$terminalStatus, $rid]);
    ok(
      driveease_billing_summary($pdo, $rid)["settlement_review_required"],
      "Terminal booking requires an explicit financial decision: " . $terminalStatus,
    );
    $decision = [
      "action" => "terminal_settlement",
      "rental_charge" => "0.00",
      "reason" => "Owner waived the rental under the agreed cancellation terms",
    ];
    denied(
      fn() => de_rental_tool_action($pdo, $rid, $staff, $decision),
      "Staff cannot decide terminal rental charges",
    );
    denied(
      fn() => de_rental_tool_action($pdo, $rid, $customer, $decision),
      "Customer cannot decide terminal rental charges",
    );
    denied(
      fn() => de_rental_tool_action(
        $pdo,
        $rid,
        $admin,
        array_replace($decision, ["rental_charge" => "999999.99"]),
      ),
      "Terminal charge cannot exceed agreed rental",
    );
    denied(
      fn() => de_rental_tool_action(
        $pdo,
        $rid,
        $admin,
        array_replace($decision, ["reason" => "short"]),
      ),
      "Terminal decision requires a meaningful reason",
    );
    de_rental_tool_action($pdo, $rid, $admin, $decision);
    $terminalBill = driveease_billing_summary($pdo, $rid);
    ok(
      !$terminalBill["settlement_review_required"] &&
        $terminalBill["base_amount"] === "0.00" &&
        $terminalBill["balance"] === "0.00",
      "Reviewed waiver removes original rental debt",
    );
    ok(
      de_cents($terminalBill["credit"]) > 0,
      "Waiver exposes paid rental credit for refund review",
    );
    denied(
      fn() => de_rental_tool_action($pdo, $rid, $admin, $decision),
      "Recorded financial decision cannot silently change",
    );
    $pdo->exec("ROLLBACK TO SAVEPOINT terminal_review_case");
  }
  $pdo->rollBack();
  ok(
    (int) value("SELECT COUNT(*) FROM users WHERE user_id=?", [$customer]) === 0,
    "Rollback leaves no test customer records",
  );
  echo "PASS: $count database integration assertions\n";
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  fwrite(STDERR, $e->getMessage() . PHP_EOL . $e->getTraceAsString() . PHP_EOL);
  exit(1);
}
