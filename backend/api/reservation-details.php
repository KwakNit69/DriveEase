<?php

/** Reservation detail and replacement proposal workflow. JSON responses only. */

header("Content-Type: application/json; charset=utf-8");

header("Cache-Control: no-store");

header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/../includes/auth.php";

function rd_response(int $code, array $payload): void
{
  http_response_code($code);
  echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}

if (!isLoggedIn()) {
  rd_response(401, ["message" => "Sign in required"]);
}

$role = strtolower(trim(currentUserRole()));

if (!in_array($role, ["customer", "staff", "administrator"], true)) {
  rd_response(403, ["message" => "Access denied"]);
}

if (!in_array($_SERVER["REQUEST_METHOD"] ?? "GET", ["GET", "POST"], true)) {
  rd_response(405, ["message" => "Method not allowed"]);
}

require_once __DIR__ . "/../config/database.php";

require_once __DIR__ . "/../includes/admin-functions.php";

require_once __DIR__ . "/../includes/reservation-functions.php";

require_once __DIR__ . "/../includes/driveease-enhancements.php";

if (empty($_SESSION["rd_csrf"])) {
  $_SESSION["rd_csrf"] = bin2hex(random_bytes(32));
}

$method = $_SERVER["REQUEST_METHOD"];
$payload = [];

if ($method === "POST") {
  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";

  $expected = de_public_origin();

  if ($origin !== "" && $origin !== $expected) {
    rd_response(403, ["message" => "Invalid origin"]);
  }

  $payload = json_decode(file_get_contents("php://input"), true);

  if (!is_array($payload)) {
    rd_response(400, ["message" => "Invalid JSON"]);
  }

  if (!hash_equals($_SESSION["rd_csrf"], (string) ($payload["csrf_token"] ?? ""))) {
    rd_response(403, ["message" => "Invalid form token"]);
  }
}

$id = filter_var(
  $method === "GET" ? $_GET["id"] ?? null : $payload["reservation_id"] ?? null,
  FILTER_VALIDATE_INT,
);

if (!$id || $id < 1) {
  rd_response(422, ["message" => "Select a valid reservation"]);
}

try {
  $pdo->beginTransaction();

  $s = $pdo->prepare(
    "SELECT r.*,v.vehicle_name,v.plate_number,v.brand,v.model,v.daily_rate,c.user_id AS customer_user_id FROM reservations r JOIN vehicles v ON v.vehicle_id=r.vehicle_id JOIN customers c ON c.customer_id=r.customer_id WHERE r.reservation_id=? FOR UPDATE",
  );
  $s->execute([$id]);
  $reservation = $s->fetch(PDO::FETCH_ASSOC);

  if (!$reservation) {
    $pdo->rollBack();
    rd_response(404, ["message" => "Reservation not found"]);
  }

  if (
    $role === "customer" &&
    (int) $reservation["customer_user_id"] !== (int) ($_SESSION["user_id"] ?? 0)
  ) {
    $pdo->rollBack();
    rd_response(403, ["message" => "This is not your reservation"]);
  }

  $rp = $pdo->prepare(
    "SELECT rr.*,v.vehicle_name,v.plate_number,v.daily_rate FROM reservation_replacements rr JOIN vehicles v ON v.vehicle_id=rr.proposed_vehicle_id WHERE rr.reservation_id=? ORDER BY rr.replacement_id DESC LIMIT 10",
  );
  $rp->execute([$id]);
  $replacements = $rp->fetchAll(PDO::FETCH_ASSOC);

  if ($method === "GET") {
    $alternatives = [];

    if ($role === "administrator" && $reservation["status"] === "Pending") {
      $vs = $pdo->prepare(
        "SELECT vehicle_id,vehicle_name,brand,model,plate_number,daily_rate FROM vehicles WHERE status='Available' AND vehicle_id<>? ORDER BY vehicle_name LIMIT 100",
      );
      $vs->execute([$reservation["vehicle_id"]]);

      foreach ($vs->fetchAll(PDO::FETCH_ASSOC) as $vehicle) {
        if (
          !driveease_vehicle_has_overlap(
            $pdo,
            (int) $vehicle["vehicle_id"],
            $reservation["pickup_date"],
            $reservation["dropoff_date"],
          ) &&
          !de_vehicle_maintenance_overlap(
            $pdo,
            (int) $vehicle["vehicle_id"],
            $reservation["pickup_date"],
            $reservation["dropoff_date"],
          )
        ) {
          $alternatives[] = $vehicle;
        }
      }
    }

    $ps = $pdo->prepare(
      "SELECT payment_id,amount,payment_date,status FROM payments WHERE reservation_id=? ORDER BY payment_id DESC LIMIT 50",
    );
    $ps->execute([$id]);
    $payments = $ps->fetchAll(PDO::FETCH_ASSOC);

    $hs = $pdo->prepare(
      'SELECT h.history_id,h.old_status,h.new_status,h.note,h.changed_at,CONCAT_WS(" ",u.first_name,u.last_name) AS changed_by_name FROM reservation_status_history h LEFT JOIN users u ON u.user_id=h.changed_by WHERE h.reservation_id=? ORDER BY h.history_id DESC LIMIT 60',
    );

    $hs->execute([$id]);
    $statusHistory = $hs->fetchAll(PDO::FETCH_ASSOC);

    $pdo->commit();
    rd_response(200, [
      "status_history" => $statusHistory,
      "reservation" => $reservation,
      "replacements" => $replacements,
      "alternatives" => $alternatives,
      "payments" => $payments,
      "csrf_token" => $_SESSION["rd_csrf"],
      "role" => $role,
    ]);
  }

  $action = (string) ($payload["action"] ?? "");

  if ($action === "propose") {
    if ($role !== "administrator") {
      throw new DomainException("Administrator access required");
    }

    if ($reservation["status"] !== "Pending") {
      throw new DomainException("Only pending reservations can receive a replacement proposal");
    }

    foreach ($replacements as $p) {
      if ($p["status"] === "Proposed") {
        throw new DomainException("A replacement proposal is already awaiting customer response");
      }
    }

    $vid = filter_var($payload["vehicle_id"] ?? null, FILTER_VALIDATE_INT);
    $reason = trim((string) ($payload["reason"] ?? ""));

    if (
      !$vid ||
      (int) $vid === (int) $reservation["vehicle_id"] ||
      strlen($reason) < 5 ||
      strlen($reason) > 500
    ) {
      throw new DomainException("Choose a different vehicle and enter a reason (5–500 characters)");
    }

    $s = $pdo->prepare(
      "SELECT vehicle_id,vehicle_name,plate_number,daily_rate FROM vehicles WHERE vehicle_id=? AND status='Available' FOR UPDATE",
    );
    $s->execute([$vid]);
    $vehicle = $s->fetch(PDO::FETCH_ASSOC);

    if (
      !$vehicle ||
      driveease_vehicle_has_overlap(
        $pdo,
        (int) $vid,
        $reservation["pickup_date"],
        $reservation["dropoff_date"],
      ) ||
      de_vehicle_maintenance_overlap(
        $pdo,
        (int) $vid,
        $reservation["pickup_date"],
        $reservation["dropoff_date"],
      )
    ) {
      throw new DomainException("The alternative vehicle is unavailable for those dates");
    }

    $s = $pdo->prepare(
      "INSERT INTO reservation_replacements(reservation_id,original_vehicle_id,proposed_vehicle_id,proposed_by,reason) VALUES(?,?,?,?,?)",
    );
    $s->execute([$id, $reservation["vehicle_id"], $vid, $_SESSION["user_id"], $reason]);

    de_notify(
      $pdo,
      (int) $reservation["customer_user_id"],
      "Replacement Vehicle Offered",
      "A replacement vehicle was proposed for reservation #" .
        $id .
        ". Review the offer in your reservations.",
      "Reservation",
      $id,
    );

    $message = "Replacement proposal sent";
  } elseif ($action === "respond") {
    if ($role !== "customer") {
      throw new DomainException("Only the reservation customer can respond");
    }

    if ($reservation["status"] !== "Pending") {
      throw new DomainException("Only pending reservations can accept replacements");
    }

    $decision = (string) ($payload["decision"] ?? "");
    if (!in_array($decision, ["Accepted", "Rejected"], true)) {
      throw new DomainException("Choose Accept or Reject");
    }

    $replacement = null;
    foreach ($replacements as $p) {
      if ($p["status"] === "Proposed") {
        $replacement = $p;
        break;
      }
    }

    if (!$replacement) {
      throw new DomainException("There is no pending replacement proposal");
    }

    $s = $pdo->prepare(
      "SELECT replacement_id FROM reservation_replacements WHERE replacement_id=? AND status='Proposed' FOR UPDATE",
    );
    $s->execute([$replacement["replacement_id"]]);
    if (!$s->fetchColumn()) {
      throw new DomainException("This offer was already handled");
    }

    if ($decision === "Accepted") {
      $s = $pdo->prepare("SELECT status,daily_rate FROM vehicles WHERE vehicle_id=? FOR UPDATE");
      $s->execute([$replacement["proposed_vehicle_id"]]);
      $v = $s->fetch(PDO::FETCH_ASSOC);

      if (
        !$v ||
        $v["status"] !== "Available" ||
        driveease_vehicle_has_overlap(
          $pdo,
          (int) $replacement["proposed_vehicle_id"],
          $reservation["pickup_date"],
          $reservation["dropoff_date"],
        )
      ) {
        throw new DomainException("The proposed vehicle is no longer available");
      }

      if (
        de_vehicle_maintenance_overlap(
          $pdo,
          (int) $replacement["proposed_vehicle_id"],
          $reservation["pickup_date"],
          $reservation["dropoff_date"],
        )
      ) {
        throw new DomainException("Proposed vehicle has conflicting maintenance");
      }

      if (de_cents((string) ($payload["expected_rate"] ?? "0")) !== de_cents($v["daily_rate"])) {
        throw new DomainException(
          "Replacement price changed. Refresh and review the current offer.",
        );
      }

      $days = driveease_rental_days(
        new DateTimeImmutable($reservation["pickup_date"]),
        new DateTimeImmutable($reservation["dropoff_date"]),
      );

      $s = $pdo->prepare(
        "UPDATE reservations SET vehicle_id=?,total_amount=?,daily_rate_snapshot=? WHERE reservation_id=? AND customer_id=? AND status='Pending'",
      );
      $s->execute([
        $replacement["proposed_vehicle_id"],
        de_decimal($days * de_cents($v["daily_rate"])),
        $v["daily_rate"],
        $id,
        $reservation["customer_id"],
      ]);
      if (!$s->rowCount()) {
        throw new DomainException("Reservation changed. Refresh and try again");
      }
    }

    $s = $pdo->prepare(
      "UPDATE reservation_replacements SET status=?,responded_at=NOW() WHERE replacement_id=?",
    );
    $s->execute([$decision, $replacement["replacement_id"]]);

    de_notify_admins(
      $pdo,
      "Replacement " . $decision,
      "Customer " . $decision . " the replacement for reservation #" . $id . ".",
      $id,
    );

    $message = "Replacement " . $decision;
  } elseif ($action === "cancel") {
    if ($role !== "customer") {
      throw new DomainException("Only the reservation customer can cancel online");
    }

    if (!in_array($reservation["status"], ["Pending", "Confirmed"], true)) {
      throw new DomainException("This reservation can no longer be cancelled online");
    }

    de_change_reservation_status(
      $pdo,
      (int) $id,
      "Cancelled",
      (int) $_SESSION["user_id"],
      trim((string) ($payload["reason"] ?? "")),
    );

    $s = $pdo->prepare(
      "UPDATE reservation_replacements SET status='Rejected',responded_at=NOW() WHERE reservation_id=? AND status='Proposed'",
    );
    $s->execute([$id]);

    // Lifecycle service writes history, audit and notifications in this transaction.

    $message = "Reservation cancelled";
  } else {
    throw new DomainException("Unknown action");
  }

  $pdo->commit();
  rd_response(200, ["ok" => true, "message" => $message]);
} catch (DomainException $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  rd_response(422, ["message" => $e->getMessage()]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("Reservation detail API: " . $e->getMessage());
  rd_response(500, [
    "message" =>
      "Unable to complete this action. Check the replacement table migration and PHP error log.",
  ]);
}
