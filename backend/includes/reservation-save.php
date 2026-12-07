<?php
require_once __DIR__ . "/rental-policy.php";
/** Booking mutation: locks customer and vehicle before revalidating business rules. */
function de_save_booking(PDO $pdo, array $data): int
{
  $cid = (int) ($data["customer_id"] ?? 0);
  $vid = (int) ($data["vehicle_id"] ?? 0);
  $rid = (int) ($data["reservation_id"] ?? 0);
  $pickup =
    ($data["pickup"] ?? null) instanceof DateTimeInterface
      ? $data["pickup"]
      : driveease_parse_datetime_local((string) ($data["pickup"] ?? ""));
  $dropoff =
    ($data["dropoff"] ?? null) instanceof DateTimeInterface
      ? $data["dropoff"]
      : driveease_parse_datetime_local((string) ($data["dropoff"] ?? ""));
  if (!$pickup || !$dropoff || $dropoff <= $pickup || $cid < 1 || $vid < 1) {
    throw new DomainException("Valid customer, vehicle and dates are required");
  }
  if ($rid === 0 && $pickup->getTimestamp() < time()) {
    throw new DomainException("Pickup must be in the future");
  }
  if (($data["status"] ?? "Pending") !== "Pending") {
    throw new DomainException("Bookings start Pending; use the lifecycle service for approval");
  }
  $actor = (int) ($data["actor_id"] ?? ($_SESSION["user_id"] ?? 0));
  de_actor($pdo, $actor);
  $key = $data["request_key"] ?? null;
  $start = $pickup->format("Y-m-d H:i:s");
  $end = $dropoff->format("Y-m-d H:i:s");
  $owned = !$pdo->inTransaction();
  if ($owned) {
    $pdo->beginTransaction();
  }
  try {
    $q = $pdo->prepare("SELECT user_id FROM customers WHERE customer_id = ? FOR UPDATE");
    $q->execute([$cid]);
    $owner = (int) $q->fetchColumn();
    if (!$owner) {
      throw new DomainException("Customer not found");
    }
    $role = de_actor($pdo, $actor)["role_name"];
    if ($actor !== $owner && !in_array(strtolower($role), ["staff", "administrator"], true)) {
      throw new DomainException("Not authorized for this customer");
    }
    if ($key) {
      $q = $pdo->prepare("SELECT * FROM reservations WHERE request_key = ? FOR UPDATE");
      $q->execute([$key]);
      $existing = $q->fetch();
      if ($existing) {
        if (
          (int) $existing["customer_id"] !== $cid ||
          (int) $existing["vehicle_id"] !== $vid ||
          $existing["pickup_date"] !== $start ||
          $existing["dropoff_date"] !== $end
        ) {
          throw new DomainException("Request key already used for a different booking");
        }
        if ($owned) {
          $pdo->commit();
        }
        return (int) $existing["reservation_id"];
      }
    }
    [$ok, $reason] = de_eligibility($pdo, $cid);
    if (!$ok) {
      throw new DomainException($reason);
    }
    $q = $pdo->prepare(
      "SELECT reservation_id FROM reservations WHERE customer_id = ? AND reservation_id <> ? AND status IN ('Pending','Confirmed','For Release','Active','Returned') LIMIT 1 FOR UPDATE",
    );
    $q->execute([$cid, $rid]);
    if ($q->fetchColumn()) {
      throw new DomainException("Complete or cancel your existing reservation first");
    }
    $q = $pdo->prepare("SELECT * FROM vehicles WHERE vehicle_id = ? FOR UPDATE");
    $q->execute([$vid]);
    $v = $q->fetch();
    if (!$v || !in_array($v["status"], ["Available", "Rented"], true)) {
      throw new DomainException("Vehicle is operationally unavailable");
    }
    if (de_vehicle_maintenance_overlap($pdo, $vid, $start, $end)) {
      throw new DomainException("Vehicle has maintenance during the selected dates");
    }
    $q = $pdo->prepare(
      'SELECT reservation_id FROM reservations WHERE vehicle_id = ? AND status = \'Active\' AND dropoff_date <= NOW() LIMIT 1 FOR UPDATE',
    );
    $q->execute([$vid]);
    if ($q->fetchColumn()) {
      throw new DomainException(
        "Vehicle is overdue on an active rental; availability cannot be guaranteed",
      );
    }
    if (driveease_vehicle_has_overlap($pdo, $vid, $start, $end, $rid)) {
      throw new DomainException("Vehicle is reserved for the selected dates");
    }
    $rate = $v["daily_rate"];
    $policy = de_rental_policy($pdo);
    if (
      isset($data["expected_policy"]) &&
      !hash_equals(de_policy_hash($policy), (string) $data["expected_policy"])
    ) {
      throw new DomainException(
        "Rental terms changed. Check availability and review the updated terms.",
      );
    }
    if (
      isset($data["expected_rate"]) &&
      de_cents((string) $data["expected_rate"]) !== de_cents($rate)
    ) {
      throw new DomainException(
        "The rental rate changed. Check availability and review the new quote before submitting.",
      );
    }
    if ($rid > 0) {
      $q = $pdo->prepare("SELECT * FROM reservations WHERE reservation_id = ? FOR UPDATE");
      $q->execute([$rid]);
      $old = $q->fetch();
      if (
        !$old ||
        $old["status"] !== "Pending" ||
        (int) $old["customer_id"] !== $cid ||
        (int) $old["vehicle_id"] !== $vid
      ) {
        throw new DomainException(
          "Only dates and locations of a pending booking may be edited here",
        );
      }
      $rate = $old["daily_rate_snapshot"];
      if ($rate === null) {
        throw new DomainException(
          "Legacy booking has no agreed rate snapshot; staff must review it separately",
        );
      }
    }
    $days = driveease_rental_days($pickup, $dropoff);
    $total = de_decimal(de_cents($rate) * $days);
    de_cents($total);
    $values = [
      $cid,
      $vid,
      $start,
      $end,
      trim((string) ($data["pickup_location"] ?? "")) ?: null,
      trim((string) ($data["dropoff_location"] ?? "")) ?: null,
      $total,
      $rate,
    ];
    if ($rid > 0) {
      $pdo
        ->prepare(
          "UPDATE reservations SET customer_id = ?, vehicle_id = ?, pickup_date = ?, dropoff_date = ?, pickup_location = ?, dropoff_location = ?, total_amount = ?, daily_rate_snapshot = ? WHERE reservation_id = ?",
        )
        ->execute([...$values, $rid]);
    } else {
      $expiresAt =
        ($data["expires_at"] ?? null) instanceof DateTimeImmutable
          ? $data["expires_at"]->format("Y-m-d H:i:s")
          : (isset($data["expires_at"])
            ? $data["expires_at"]
            : null);
      if ($expiresAt === null) {
        $expiresAt = date("Y-m-d H:i:s", time() + 1800);
      }
      $pdo
        ->prepare(
          "INSERT INTO reservations(customer_id, vehicle_id, pickup_date, dropoff_date, pickup_location, dropoff_location, total_amount, daily_rate_snapshot, status, expires_at, request_key)
                VALUES(?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, ?)",
        )
        ->execute([...$values, $expiresAt, $key]);
      $pdo
        ->prepare(
          "UPDATE reservations SET required_deposit = ?, policy_snapshot = ? WHERE reservation_id = ?",
        )
        ->execute([
          $policy["security_deposit"],
          json_encode($policy, JSON_UNESCAPED_UNICODE),
          $rid,
        ]);
      $pdo
        ->prepare(
          "INSERT INTO reservation_status_history(reservation_id, old_status, new_status, changed_by, note)
                VALUES(?, 'None', 'Pending', ?, 'Reservation submitted')",
        )
        ->execute([$rid, $actor]);
    }
    driveease_audit(
      $pdo,
      $actor,
      "reservation.saved",
      "reservation",
      $rid,
      "Booking saved with an agreed daily rate and date-specific availability",
    );
    de_notify_admins(
      $pdo,
      "Reservation submitted",
      "Reservation #" . $rid . " awaits review.",
      $rid,
      "booking:" . $rid,
    );
    de_notify(
      $pdo,
      $owner,
      "Reservation submitted",
      "Reservation #" . $rid . " has been submitted for staff review.",
      "Reservation",
      $rid,
      "booking:" . $rid,
    );
    if ($owned) {
      $pdo->commit();
    }
    return $rid;
  } catch (Throwable $e) {
    if ($owned && $pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
}
