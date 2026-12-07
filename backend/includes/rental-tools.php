<?php

declare(strict_types=1);

require_once __DIR__ . "/reservation-functions.php";

function de_deposit_summary(PDO $pdo, int $id): array
{
  $q = $pdo->prepare(
    "SELECT COALESCE(SUM(CASE WHEN entry_type='Collected' THEN amount ELSE -amount END),0) FROM security_deposit_entries WHERE reservation_id=?",
  );
  $q->execute([$id]);

  return ["held" => (string) $q->fetchColumn()];
}

/** Customer -> vehicle -> reservation: same lock order as booking and lifecycle. */

function de_lock_rental(PDO $pdo, int $id, int $actor): array
{
  $q = $pdo->prepare("SELECT customer_id,vehicle_id FROM reservations WHERE reservation_id=?");
  $q->execute([$id]);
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
  $q->execute([$id]);
  $r = $q->fetch();

  if (
    (int) $r["vehicle_id"] !== (int) $ids["vehicle_id"] ||
    (int) $r["customer_id"] !== (int) $ids["customer_id"]
  ) {
    throw new DomainException("Reservation changed. Refresh and retry.");
  }

  $role = strtolower(de_actor($pdo, $actor)["role_name"]);

  if ($role === "customer" && $owner !== $actor) {
    throw new DomainException("Access denied");
  }

  $r["owner"] = $owner;
  $r["actor_role"] = $role;
  $r["vehicle_status"] = $vehicleStatus;
  return $r;
}

function de_extension_price(array $r, string $end): string
{
  $date = driveease_parse_datetime_local($end);
  if (
    !$date ||
    $date <= new DateTimeImmutable($r["dropoff_date"]) ||
    $date <= new DateTimeImmutable()
  ) {
    throw new DomainException("Choose a future return later than the current return");
  }

  if ($r["daily_rate_snapshot"] === null) {
    throw new DomainException("Legacy rate requires manual review");
  }

  return de_decimal(
    driveease_rental_days(new DateTimeImmutable($r["pickup_date"]), $date) *
      de_cents($r["daily_rate_snapshot"]),
  );
}

function de_check_extension(PDO $pdo, array $r, string $end): void
{
  if (!in_array($r["status"], ["Confirmed", "For Release", "Active"], true)) {
    throw new DomainException("Only approved or active rentals may be extended");
  }

  [$eligible, $reason] = de_eligibility($pdo, (int) $r["customer_id"]);
  if (!$eligible) {
    throw new DomainException($reason);
  }

  if (in_array($r["vehicle_status"], ["Unavailable", "Retired", "Maintenance"], true)) {
    throw new DomainException("Vehicle is unavailable");
  }

  if (
    de_vehicle_maintenance_overlap($pdo, (int) $r["vehicle_id"], $r["pickup_date"], $end) ||
    driveease_vehicle_has_overlap(
      $pdo,
      (int) $r["vehicle_id"],
      $r["pickup_date"],
      $end,
      (int) $r["reservation_id"],
    )
  ) {
    throw new DomainException("Extension conflicts with a booking or maintenance");
  }
}

function de_rental_tool_action(PDO $pdo, int $id, int $actor, array $data): void
{
  $r = de_lock_rental($pdo, $id, $actor);
  $staff = in_array($r["actor_role"], ["staff", "administrator"], true);
  $action = $data["action"] ?? "";

  if ($action === "terminal_settlement") {
    if ($r["actor_role"] !== "administrator") {
      throw new DomainException("Administrator financial review required");
    }
    if (!in_array($r["status"], ["Cancelled", "Rejected", "No Show"], true)) {
      throw new DomainException("Financial review is for cancelled, rejected or no-show bookings");
    }
    $charge = de_cents((string) ($data["rental_charge"] ?? ""));
    $reason = trim((string) ($data["reason"] ?? ""));
    if ($charge > de_cents($r["total_amount"]) || strlen($reason) < 10 || strlen($reason) > 1000) {
      throw new DomainException(
        "Final charge must be between zero and the agreed rental total, with a reason of 10–1000 characters",
      );
    }
    $q = $pdo->prepare(
      "SELECT settlement_id FROM rental_terminal_settlements WHERE reservation_id=? FOR UPDATE",
    );
    $q->execute([$id]);
    if ($q->fetchColumn()) {
      throw new DomainException(
        "This financial decision is already recorded and cannot be silently changed",
      );
    }
    $pdo
      ->prepare(
        "INSERT INTO rental_terminal_settlements(reservation_id,rental_charge,original_rental_amount,reason,decided_by) VALUES(?,?,?,?,?)",
      )
      ->execute([$id, de_decimal($charge), $r["total_amount"], $reason, $actor]);
  } elseif ($action === "extension_request") {
    $end = driveease_parse_datetime_local((string) ($data["requested_dropoff"] ?? ""));
    if (!$end) {
      throw new DomainException("Choose a valid return date");
    }
    $end = $end->format("Y-m-d H:i:s");

    $total = de_extension_price($r, $end);
    de_check_extension($pdo, $r, $end);

    $q = $pdo->prepare(
      "SELECT extension_id FROM rental_extensions WHERE reservation_id=? AND status='Pending' FOR UPDATE",
    );
    $q->execute([$id]);
    if ($q->fetchColumn()) {
      throw new DomainException("An extension is already awaiting a decision");
    }

    if (de_cents((string) ($data["expected_total"] ?? "0")) !== de_cents($total)) {
      throw new DomainException("Review the extension total before submitting");
    }

    $pdo
      ->prepare(
        "INSERT INTO rental_extensions(reservation_id,original_dropoff,requested_dropoff,quoted_total,requested_by) VALUES(?,?,?,?,?)",
      )
      ->execute([$id, $r["dropoff_date"], $end, $total, $actor]);
  } elseif (in_array($action, ["extension_approve", "extension_reject"], true)) {
    if (!$staff) {
      throw new DomainException("Staff access required");
    }

    $q = $pdo->prepare(
      "SELECT * FROM rental_extensions WHERE reservation_id=? AND extension_id=? AND status='Pending' FOR UPDATE",
    );
    $q->execute([$id, (int) ($data["extension_id"] ?? 0)]);
    $e = $q->fetch();
    if (!$e) {
      throw new DomainException("No pending extension exists");
    }

    $note = trim((string) ($data["note"] ?? ""));
    if (strlen($note) > 500 || ($action === "extension_reject" && strlen($note) < 5)) {
      throw new DomainException("Rejection needs a reason of 5–500 characters");
    }

    if ($action === "extension_approve") {
      if ($r["dropoff_date"] !== $e["original_dropoff"]) {
        throw new DomainException("Return date changed; reject this request and submit a new one");
      }

      de_check_extension($pdo, $r, $e["requested_dropoff"]);
      if (de_extension_price($r, $e["requested_dropoff"]) !== $e["quoted_total"]) {
        throw new DomainException("Extension price changed");
      }

      $pdo
        ->prepare(
          "UPDATE reservations SET dropoff_date=?,total_amount=?,updated_at=NOW() WHERE reservation_id=?",
        )
        ->execute([$e["requested_dropoff"], $e["quoted_total"], $id]);
    }

    $pdo
      ->prepare(
        "UPDATE rental_extensions SET status=?,decided_by=?,decision_note=?,decided_at=NOW() WHERE extension_id=?",
      )
      ->execute([
        $action === "extension_approve" ? "Approved" : "Rejected",
        $actor,
        $note ?: null,
        $e["extension_id"],
      ]);
  } elseif (in_array($action, ["deposit_collect", "deposit_refund", "deposit_apply"], true)) {
    if (!$staff) {
      throw new DomainException("Staff access required");
    }

    if ($action === "deposit_apply" && $r["actor_role"] !== "administrator") {
      throw new DomainException("Only administrators can approve deposit deductions");
    }

    $key = (string) ($data["request_key"] ?? "");
    if (!preg_match('/^[a-zA-Z0-9-]{16,48}$/D', $key)) {
      throw new DomainException("Valid request key required");
    }
    $key = "deposit:" . $id . ":" . $key;

    $amount = de_cents((string) ($data["amount"] ?? ""));
    $reference = trim((string) ($data["reference"] ?? ""));
    if ($amount <= 0 || $amount > 100000000 || strlen($reference) < 3 || strlen($reference) > 150) {
      throw new DomainException("Enter an amount and counter/external transaction reference");
    }

    $type =
      $action === "deposit_collect"
        ? "Collected"
        : ($action === "deposit_apply"
          ? "Applied"
          : "Refunded");
    $reason = trim((string) ($data["reason"] ?? ""));
    if (strlen($reason) > 500) {
      throw new DomainException("Reason must not exceed 500 characters");
    }

    $q = $pdo->prepare("SELECT * FROM security_deposit_entries WHERE request_key=? FOR UPDATE");
    $q->execute([$key]);
    $previous = $q->fetch();

    if ($previous) {
      if (
        $previous["entry_type"] !== $type ||
        de_cents($previous["amount"]) !== $amount ||
        $previous["reference"] !== $reference ||
        ($previous["reason"] ?? "") !== $reason
      ) {
        throw new DomainException("Request key already used with different details");
      }
      return;
    }

    if (
      $action === "deposit_collect" &&
      !in_array($r["status"], ["Confirmed", "For Release", "Active"], true)
    ) {
      throw new DomainException("Deposits may be collected only for approved or active rentals");
    }

    if (
      $action === "deposit_refund" &&
      !in_array($r["status"], ["Returned", "Completed", "Cancelled", "Rejected", "No Show"], true)
    ) {
      throw new DomainException("Return or cancel the rental before refunding its deposit");
    }

    if ($action === "deposit_refund" && $amount > de_cents(de_deposit_summary($pdo, $id)["held"])) {
      throw new DomainException("Refund cannot exceed the held deposit");
    }

    if ($action === "deposit_apply") {
      if ($r["actor_role"] !== "administrator") {
        throw new DomainException("Only administrators can approve deposit deductions");
      }

      if ($r["status"] !== "Returned") {
        throw new DomainException("Deposit deductions require a physically returned rental");
      }

      if (strlen($reason) < 5 || strlen($reason) > 500) {
        throw new DomainException("Record a deduction reason of 5–500 characters");
      }

      $bill = driveease_billing_summary($pdo, $id);
      $remainingApproved = de_cents($bill["approved_charges"]) - de_cents($bill["deposit_applied"]);

      if (
        $amount > de_cents(de_deposit_summary($pdo, $id)["held"]) ||
        $amount > $remainingApproved ||
        $amount > de_cents($bill["balance"])
      ) {
        throw new DomainException(
          "Deduction exceeds held deposit, approved return charges, or outstanding balance",
        );
      }
    }

    $pdo
      ->prepare(
        "INSERT INTO security_deposit_entries(reservation_id,entry_type,amount,reference,request_key,recorded_by,reason) VALUES(?,?,?,?,?,?,?)",
      )
      ->execute([$id, $type, de_decimal($amount), $reference, $key, $actor, $reason ?: null]);
  } else {
    throw new DomainException("Unknown rental action");
  }

  driveease_audit(
    $pdo,
    $actor,
    "rental." . $action,
    "reservation",
    $id,
    "Rental operation recorded",
  );

  de_notify(
    $pdo,
    (int) $r["owner"],
    "Rental updated",
    "Reservation #" . $id . ": " . str_replace("_", " ", $action) . ". Review the rental details.",
    "Reservation",
    $id,
  );

  de_notify_admins(
    $pdo,
    "Rental updated",
    "Reservation #" . $id . ": " . str_replace("_", " ", $action) . ".",
    $id,
  );
}
