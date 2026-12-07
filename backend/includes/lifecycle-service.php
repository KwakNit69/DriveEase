<?php

declare(strict_types=1);
require_once __DIR__ . "/driveease-enhancements.php";
require_once __DIR__ . "/billing-functions.php";
require_once __DIR__ . "/audit-events.php";
require_once __DIR__ . "/maintenance-conflicts.php";

function de_reservation_transitions(): array
{
  return [
    "Pending" => ["Confirmed", "Rejected", "Cancelled"],
    "Confirmed" => ["For Release", "Cancelled", "No Show"],
    "For Release" => ["Active", "Cancelled"],
    "Active" => ["Returned"],
    "Returned" => ["Completed"],
    "Completed" => [],
    "Cancelled" => [],
    "Rejected" => [],
    "No Show" => [],
  ];
}
function de_actor(PDO $pdo, int $id): array
{
  $q = $pdo->prepare(
    "SELECT u.user_id,r.role_name FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id=? AND u.status='Active'",
  );
  $q->execute([$id]);
  $actor = $q->fetch();
  if (!$actor) {
    throw new DomainException("Active authorized account required");
  }
  return $actor;
}
/** The staff member attests to physical presence and an accepted/signed agreement. */
function de_record_checkin(PDO $pdo, int $id, int $actorId, string $agreement, bool $present): void
{
  $actor = de_actor($pdo, $actorId);
  if (!in_array(strtolower($actor["role_name"]), ["staff", "administrator"], true)) {
    throw new DomainException("Staff access required");
  }
  $agreement = trim($agreement);
  if (!$present || strlen($agreement) < 5 || strlen($agreement) > 200) {
    throw new DomainException(
      "Confirm physical presence and record an agreement reference (5–200 characters)",
    );
  }
  $owned = !$pdo->inTransaction();
  if ($owned) {
    $pdo->beginTransaction();
  }
  try {
    $q = $pdo->prepare("SELECT customer_id,vehicle_id FROM reservations WHERE reservation_id=?");
    $q->execute([$id]);
    $ids = $q->fetch();
    if (!$ids) {
      throw new DomainException("Reservation not found");
    }
    $q = $pdo->prepare("SELECT customer_id FROM customers WHERE customer_id=? FOR UPDATE");
    $q->execute([$ids["customer_id"]]);
    $q = $pdo->prepare("SELECT vehicle_id FROM vehicles WHERE vehicle_id=? FOR UPDATE");
    $q->execute([$ids["vehicle_id"]]);
    $q = $pdo->prepare("SELECT status FROM reservations WHERE reservation_id=? FOR UPDATE");
    $q->execute([$id]);
    if ($q->fetchColumn() !== "Confirmed") {
      throw new DomainException("Counter check-in requires a confirmed reservation");
    }
    $pdo
      ->prepare(
        "UPDATE reservations SET checked_in_at=NOW(),checked_in_by=?,agreement_accepted_at=NOW(),agreement_reference=? WHERE reservation_id=?",
      )
      ->execute([$actorId, $agreement, $id]);
    de_change_reservation_status(
      $pdo,
      $id,
      "For Release",
      $actorId,
      "Customer present; signed agreement reference recorded",
    );
    driveease_audit(
      $pdo,
      $actorId,
      "rental.checked_in",
      "reservation",
      $id,
      "Staff confirmed physical presence and signed agreement",
    );
    if ($owned) {
      $pdo->commit();
    }
  } catch (Throwable $e) {
    if ($owned && $pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
}
/**
 * Cancel confirmed bookings whose customer has not checked in within the
 * one-hour pickup grace period. A counter check-in moves a booking to
 * "For Release", so it can never be cancelled by this job after the
 * customer has arrived. State changes go through the normal lifecycle
 * service to preserve notifications, audit history and vehicle availability.
 */
function de_auto_cancel_missed_pickups(PDO $pdo): int
{
  $actorId = $pdo
    ->query(
      "SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.status='Active' AND r.role_name IN ('Administrator','Staff') ORDER BY (r.role_name='Administrator') DESC,u.user_id ASC LIMIT 1",
    )
    ->fetchColumn();
  if (!$actorId) {
    throw new RuntimeException(
      "An active administrator or staff account is required for automatic no-show cancellations",
    );
  }

  $due = $pdo
    ->query(
      "SELECT reservation_id FROM reservations WHERE status='Confirmed' AND pickup_date<=DATE_SUB(NOW(),INTERVAL 1 HOUR) ORDER BY reservation_id FOR UPDATE",
    )
    ->fetchAll(PDO::FETCH_COLUMN);
  foreach ($due as $reservationId) {
    de_change_reservation_status(
      $pdo,
      (int) $reservationId,
      "Cancelled",
      (int) $actorId,
      "Automatically cancelled: customer did not arrive within one hour of pickup.",
    );
  }
  return count($due);
}

/** Scheduled pickup reminders never imply physical customer arrival or release. */
function de_sync_due_pickups(PDO $pdo): int
{
  $rows = $pdo
    ->query(
      "SELECT r.reservation_id,r.status,r.pickup_date,r.dropoff_date,c.user_id FROM reservations r JOIN customers c ON c.customer_id=r.customer_id WHERE (r.status='Confirmed' AND r.pickup_date<=DATE_ADD(NOW(),INTERVAL 24 HOUR)) OR (r.status='Active' AND r.dropoff_date<=DATE_ADD(NOW(),INTERVAL 24 HOUR))",
    )
    ->fetchAll();
  foreach ($rows as $row) {
    $kind =
      $row["status"] === "Confirmed"
        ? "Upcoming pickup"
        : (strtotime($row["dropoff_date"]) < time()
          ? "Overdue rental"
          : "Upcoming return");
    $message =
      $kind .
      " for reservation #" .
      $row["reservation_id"] .
      ". Contact the rental counter for assistance.";
    $key = strtolower(str_replace(" ", "-", $kind)) . ":" . $row["reservation_id"];
    de_notify_admins($pdo, $kind, $message, (int) $row["reservation_id"], $key);
    de_notify(
      $pdo,
      (int) $row["user_id"],
      $kind,
      $message,
      "Reservation",
      (int) $row["reservation_id"],
      $key,
    );
  }
  $licenses = $pdo
    ->query(
      "SELECT c.customer_id,c.user_id,c.license_expiry FROM customers c JOIN users u ON u.user_id=c.user_id WHERE u.status='Active' AND c.license_expiry IS NOT NULL AND c.license_expiry<=DATE_ADD(CURDATE(),INTERVAL 30 DAY)",
    )
    ->fetchAll();
  foreach ($licenses as $license) {
    $expired = $license["license_expiry"] < date("Y-m-d");
    $kind = $expired ? "License expired" : "License expiring soon";
    $key =
      "license:" .
      $license["customer_id"] .
      ":" .
      $license["license_expiry"] .
      ":" .
      ($expired ? "expired" : "soon");
    de_notify(
      $pdo,
      (int) $license["user_id"],
      $kind,
      "Your recorded license expires on " .
        $license["license_expiry"] .
        ". Update your profile and submit a current license for review.",
      "System",
      (int) $license["customer_id"],
      $key,
    );
  }
  $services = $pdo
    ->query(
      "SELECT maintenance_id,vehicle_id,schedule_date FROM maintenance WHERE status IN ('Pending','In Progress') AND schedule_date<=DATE_ADD(CURDATE(),INTERVAL 1 DAY)",
    )
    ->fetchAll();
  foreach ($services as $service) {
    foreach (
      $pdo
        ->query(
          "SELECT u.user_id FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.status='Active' AND r.role_name IN ('Administrator','Staff')",
        )
        ->fetchAll()
      as $recipient
    ) {
      de_notify(
        $pdo,
        (int) $recipient["user_id"],
        "Maintenance due",
        "Maintenance #" .
          $service["maintenance_id"] .
          " is scheduled for " .
          $service["schedule_date"] .
          ". Review Maintenance.",
        "Maintenance",
        (int) $service["maintenance_id"],
        "maintenance-due:" . $service["maintenance_id"] . ":" . $service["schedule_date"],
      );
    }
  }
  return count($rows);
}
function de_reconcile_vehicle(PDO $pdo, int $vehicleId): void
{
  $q = $pdo->prepare(
    "SELECT COUNT(*) FROM maintenance WHERE vehicle_id=? AND status='In Progress'",
  );
  $q->execute([$vehicleId]);
  $status = (int) $q->fetchColumn() > 0 ? "Maintenance" : "Available";
  $q = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE vehicle_id=? AND status='Returned'");
  $q->execute([$vehicleId]);
  if ((int) $q->fetchColumn() > 0) {
    $status = "Maintenance";
  } // Return inspection/closure hold.
  $q = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE vehicle_id=? AND status='Active'");
  $q->execute([$vehicleId]);
  if ((int) $q->fetchColumn() > 0) {
    $status = "Rented";
  }
  $pdo
    ->prepare(
      "UPDATE vehicles SET status=? WHERE vehicle_id=? AND status NOT IN ('Unavailable','Retired')",
    )
    ->execute([$status, $vehicleId]);
}
/** All state changes, including customer cancellations, pass through this service. */
function de_change_reservation_status(
  PDO $pdo,
  int $reservationId,
  string $newStatus,
  ?int $actorId = null,
  string $note = "",
): void {
  $actorId ??= (int) ($_SESSION["user_id"] ?? 0);
  $actor = de_actor($pdo, $actorId);
  $staff = in_array(strtolower($actor["role_name"]), ["staff", "administrator"], true);
  $owned = !$pdo->inTransaction();
  if ($owned) {
    $pdo->beginTransaction();
  }
  try {
    $q = $pdo->prepare("SELECT customer_id,vehicle_id FROM reservations WHERE reservation_id=?");
    $q->execute([$reservationId]);
    $ids = $q->fetch();
    if (!$ids) {
      throw new DomainException("Reservation not found");
    }
    $q = $pdo->prepare("SELECT user_id FROM customers WHERE customer_id=? FOR UPDATE");
    $q->execute([$ids["customer_id"]]);
    $owner = (int) $q->fetchColumn();
    $q = $pdo->prepare("SELECT status FROM vehicles WHERE vehicle_id=? FOR UPDATE");
    $q->execute([$ids["vehicle_id"]]);
    $vehicleStatus = $q->fetchColumn();
    $q = $pdo->prepare("SELECT * FROM reservations WHERE reservation_id=? FOR UPDATE");
    $q->execute([$reservationId]);
    $r = $q->fetch();
    if (
      (int) $r["vehicle_id"] !== (int) $ids["vehicle_id"] ||
      (int) $r["customer_id"] !== (int) $ids["customer_id"]
    ) {
      throw new DomainException("Reservation changed. Refresh and retry.");
    }
    if (
      !$staff &&
      !(
        strtolower($actor["role_name"]) === "customer" &&
        $owner === $actorId &&
        $newStatus === "Cancelled" &&
        in_array($r["status"], ["Pending", "Confirmed"], true)
      )
    ) {
      throw new DomainException("Not authorized for this transition");
    }
    if (!in_array($newStatus, de_reservation_transitions()[$r["status"]] ?? [], true)) {
      throw new DomainException(
        "Invalid status transition from " . $r["status"] . " to " . $newStatus,
      );
    }
    $note = trim($note);
    if (strlen($note) > 500) {
      throw new DomainException("Reason must not exceed 500 bytes");
    }
    if (in_array($newStatus, ["Cancelled", "Rejected", "No Show"], true) && strlen($note) < 5) {
      throw new DomainException("Record a reason of at least five characters");
    }
    if ($newStatus === "No Show" && strtotime($r["pickup_date"]) + 3600 > time()) {
      throw new DomainException("The one-hour pickup grace period has not elapsed");
    }
    if (in_array($newStatus, ["Confirmed", "For Release", "Active"], true)) {
      if (
        de_vehicle_maintenance_overlap(
          $pdo,
          (int) $r["vehicle_id"],
          $r["pickup_date"],
          $r["dropoff_date"],
        ) ||
        in_array($vehicleStatus, ["Unavailable", "Retired", "Maintenance"], true)
      ) {
        throw new DomainException("Vehicle is unavailable or has maintenance during these dates");
      }
    }
    if ($newStatus === "Confirmed" || $newStatus === "Active") {
      [$eligible, $why] = de_eligibility($pdo, (int) $r["customer_id"]);
      if (!$eligible) {
        throw new DomainException($why);
      }
      require_once __DIR__ . "/reservation-functions.php";
      if (
        driveease_vehicle_has_overlap(
          $pdo,
          (int) $r["vehicle_id"],
          $r["pickup_date"],
          $r["dropoff_date"],
          $reservationId,
        )
      ) {
        throw new DomainException("Vehicle has a conflicting reservation");
      }
    }
    if ($newStatus === "For Release" && (!$r["checked_in_at"] || !$r["agreement_accepted_at"])) {
      throw new DomainException("Record physical counter check-in and the signed agreement first");
    }
    if ($newStatus === "Active") {
      if (!$r["checked_in_at"] || !$r["agreement_accepted_at"]) {
        throw new DomainException("Counter check-in and signed agreement are required");
      }
      if (strtotime($r["pickup_date"]) > time() || strtotime($r["dropoff_date"]) <= time()) {
        throw new DomainException("Vehicle release must be within the scheduled rental period");
      }
      require_once __DIR__ . "/rental-tools.php";
      if (
        de_cents(de_deposit_summary($pdo, $reservationId)["held"]) <
        de_cents($r["required_deposit"])
      ) {
        throw new DomainException("Record the agreed security deposit before release");
      }
      $bill = driveease_billing_summary($pdo, $reservationId);
      if (de_cents($bill["balance"]) > 0) {
        throw new DomainException("Record the full required counter payment before release");
      }
      $q = $pdo->prepare(
        "SELECT inspection_id FROM rental_inspections WHERE reservation_id=? AND inspection_type='Checkout' AND photo_file IS NOT NULL",
      );
      $q->execute([$reservationId]);
      if (!$q->fetchColumn()) {
        throw new DomainException(
          "Checkout inspection with a condition photo is required before release",
        );
      }
      $q = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations WHERE vehicle_id=? AND status='Active' AND reservation_id<>?",
      );
      $q->execute([$r["vehicle_id"], $reservationId]);
      if ((int) $q->fetchColumn() > 0) {
        throw new DomainException("Vehicle is physically out on another rental");
      }
    }
    if ($newStatus === "Completed") {
      require_once __DIR__ . "/rental-tools.php";
      if (de_cents(de_deposit_summary($pdo, $reservationId)["held"]) > 0) {
        throw new DomainException(
          "Settle the held security deposit through refunds or approved deductions before completion",
        );
      }
      $pendingExtensions = $pdo->prepare(
        "SELECT extension_id FROM rental_extensions WHERE reservation_id=? AND status='Pending' LIMIT 1",
      );
      $pendingExtensions->execute([$reservationId]);
      if ($pendingExtensions->fetchColumn()) {
        throw new DomainException("Decide the pending extension before completion");
      }
      $q = $pdo->prepare(
        "SELECT inspection_id FROM rental_inspections WHERE reservation_id=? AND inspection_type='Return' AND photo_file IS NOT NULL",
      );
      $q->execute([$reservationId]);
      if (!$q->fetchColumn()) {
        throw new DomainException("Return inspection with a condition photo is required");
      }
      $q = $pdo->prepare("SELECT status FROM rental_return_assessments WHERE reservation_id=?");
      $q->execute([$reservationId]);
      $assessment = $q->fetchColumn();
      if (!in_array($assessment, ["Approved", "Rejected"], true)) {
        throw new DomainException(
          "An administrator must decide the return assessment before completion",
        );
      }
      $bill = driveease_billing_summary($pdo, $reservationId);
      if (de_cents($bill["balance"]) > 0 || de_cents($bill["credit"]) > 0) {
        throw new DomainException(
          "Settle the outstanding balance or refundable credit before completion",
        );
      }
      $q = $pdo->prepare(
        "SELECT COUNT(*) FROM payment_refunds f JOIN payments p ON p.payment_id=f.payment_id WHERE p.reservation_id=? AND f.status='Pending'",
      );
      $q->execute([$reservationId]);
      if ((int) $q->fetchColumn() > 0) {
        throw new DomainException("Resolve pending refunds first");
      }
    }
    $extra = "";
    $args = [$newStatus];
    if ($newStatus === "Active") {
      $extra = ",released_at=NOW(),released_by=?";
      $args[] = $actorId;
    }
    if ($newStatus === "Returned") {
      $extra = ",returned_at=NOW(),returned_by=?";
      $args[] = $actorId;
    }
    $args[] = $reservationId;
    $pdo
      ->prepare(
        "UPDATE reservations SET status=?,updated_at=NOW()" . $extra . " WHERE reservation_id=?",
      )
      ->execute($args);
    $pdo
      ->prepare(
        "INSERT INTO reservation_status_history(reservation_id,old_status,new_status,changed_by,note) VALUES(?,?,?,?,?)",
      )
      ->execute([$reservationId, $r["status"], $newStatus, $actorId, $note ?: null]);
    if (in_array($newStatus, ["Cancelled", "Rejected", "No Show"], true)) {
      $pdo
        ->prepare(
          "UPDATE reservation_replacements SET status='Rejected',responded_at=NOW() WHERE reservation_id=? AND status='Proposed'",
        )
        ->execute([$reservationId]);
    }
    if (in_array($newStatus, ["Active", "Returned", "Completed", "Cancelled"], true)) {
      de_reconcile_vehicle($pdo, (int) $r["vehicle_id"]);
    }
    driveease_audit(
      $pdo,
      $actorId,
      "reservation.status_changed",
      "reservation",
      $reservationId,
      $r["status"] . " → " . $newStatus . ($note !== "" ? ": " . $note : ""),
    );
    de_notify(
      $pdo,
      $owner,
      "Reservation " . $newStatus,
      "Reservation #" .
        $reservationId .
        " is now " .
        $newStatus .
        ($note !== "" ? ". " . $note : ""),
      "Reservation",
      $reservationId,
      "status:" . $reservationId . ":" . $newStatus,
    );
    de_notify_admins(
      $pdo,
      "Reservation " . $newStatus,
      "Reservation #" .
        $reservationId .
        " changed from " .
        $r["status"] .
        " to " .
        $newStatus .
        ".",
      $reservationId,
      "status:" . $reservationId . ":" . $newStatus,
    );
    if ($owned) {
      $pdo->commit();
    }
  } catch (Throwable $e) {
    if ($owned && $pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
}
