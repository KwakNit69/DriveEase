<?php

/** Manual, approval-controlled return charges. No automatic payment or balance mutation. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function ra_reply(int $code, array $data): void
{
  http_response_code($code);
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  ra_reply(401, ["message" => "Sign in required"]);
}
$role = strtolower(trim(currentUserRole()));
if (!in_array($role, ["administrator", "staff", "customer"], true)) {
  ra_reply(403, ["message" => "Not allowed"]);
}
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
if (!in_array($method, ["GET", "POST"], true)) {
  ra_reply(405, ["message" => "Method not allowed"]);
}
if (empty($_SESSION["ra_csrf"])) {
  $_SESSION["ra_csrf"] = bin2hex(random_bytes(32));
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/money.php";
try {
  $data = $method === "POST" ? json_decode(file_get_contents("php://input"), true) : $_GET;
  if (!is_array($data)) {
    ra_reply(400, ["message" => "Invalid data"]);
  }
  $id = filter_var($data["reservation_id"] ?? null, FILTER_VALIDATE_INT);
  if (!$id || $id < 1) {
    ra_reply(422, ["message" => "Invalid reservation"]);
  }
  $q = $pdo->prepare(
    "SELECT r.reservation_id,r.status,c.user_id AS customer_user_id FROM reservations r JOIN customers c ON c.customer_id=r.customer_id WHERE r.reservation_id=?",
  );
  $q->execute([$id]);
  $r = $q->fetch();
  if (!$r) {
    ra_reply(404, ["message" => "Reservation missing"]);
  }
  if ($role === "customer" && (int) $r["customer_user_id"] !== (int) $_SESSION["user_id"]) {
    ra_reply(403, ["message" => "Access denied"]);
  }
  if ($method === "POST") {
    if ($role === "customer") {
      ra_reply(403, ["message" => "Customers cannot change assessments"]);
    }
    $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
    $expected = de_public_origin();
    if ($origin !== "" && $origin !== $expected) {
      ra_reply(403, ["message" => "Invalid origin"]);
    }
    if (!hash_equals($_SESSION["ra_csrf"], (string) ($data["csrf_token"] ?? ""))) {
      ra_reply(403, ["message" => "Invalid form token"]);
    }
    $action = (string) ($data["action"] ?? "");
    $pdo->beginTransaction();
    $lock = $pdo->prepare("SELECT status FROM reservations WHERE reservation_id=? FOR UPDATE");
    $lock->execute([$id]);
    $status = $lock->fetchColumn();
    $q = $pdo->prepare(
      "SELECT assessment_id,status FROM rental_return_assessments WHERE reservation_id=? FOR UPDATE",
    );
    $q->execute([$id]);
    $existing = $q->fetch();
    if ($action === "propose") {
      if ($existing) {
        throw new DomainException("An assessment is already recorded for this reservation");
      }
      if ($status !== "Returned") {
        throw new DomainException("Assessment requires a physically returned rental");
      }
      $q = $pdo->prepare(
        "SELECT inspection_type,mileage_km,fuel_level,has_damage FROM rental_inspections WHERE reservation_id=? AND inspection_type IN ('Checkout','Return')",
      );
      $q->execute([$id]);
      $ins = [];
      foreach ($q->fetchAll() as $v) {
        $ins[$v["inspection_type"]] = $v;
      }
      if (!isset($ins["Checkout"], $ins["Return"])) {
        throw new DomainException("Both checkout and return inspections are required");
      }
      $distance = (int) $ins["Return"]["mileage_km"] - (int) $ins["Checkout"]["mileage_km"];
      if ($distance < 0) {
        throw new DomainException("Invalid recorded mileage");
      }
      $charges = [];
      foreach (["Mileage", "Fuel", "Damage"] as $type) {
        $raw = (string) ($data[strtolower($type) . "_amount"] ?? "0");
        try {
          $cents = de_cents($raw);
        } catch (InvalidArgumentException $e) {
          throw new DomainException("Invalid " . $type . " charge");
        }
        if ($cents > 100000000) {
          throw new DomainException("Charge exceeds the allowed amount");
        }
        $charges[$type] = $cents;
      }
      $notes = trim((string) ($data["notes"] ?? ""));
      if (strlen($notes) > 2000) {
        throw new DomainException("Notes too long");
      }
      if (array_sum($charges) > 0 && strlen($notes) < 10) {
        throw new DomainException("Provide at least 10 characters explaining proposed charges");
      }
      $total = de_decimal(array_sum($charges));
      foreach ($charges as &$charge) {
        $charge = de_decimal($charge);
      }
      unset($charge);
      $q = $pdo->prepare(
        "INSERT INTO rental_return_assessments (reservation_id,checkout_mileage_km,return_mileage_km,distance_km,checkout_fuel,return_fuel,mileage_charge,fuel_charge,damage_charge,total_charge,notes,status,proposed_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,'Proposed',?)",
      );
      $q->execute([
        $id,
        $ins["Checkout"]["mileage_km"],
        $ins["Return"]["mileage_km"],
        $distance,
        $ins["Checkout"]["fuel_level"],
        $ins["Return"]["fuel_level"],
        $charges["Mileage"],
        $charges["Fuel"],
        $charges["Damage"],
        $total,
        $notes ?: null,
        $_SESSION["user_id"],
      ]);
      $message = "Assessment sent for administrator review";
    } elseif (in_array($action, ["approve", "reject"], true)) {
      if ($status !== "Returned") {
        throw new DomainException("Only returned rentals may receive an assessment decision");
      }
      if ($role !== "administrator") {
        throw new DomainException("Only an administrator can decide an assessment");
      }
      if (!$existing || $existing["status"] !== "Proposed") {
        throw new DomainException("No pending assessment exists");
      }
      $decision = $action === "approve" ? "Approved" : "Rejected";
      $note = trim((string) ($data["decision_note"] ?? ""));
      if (strlen($note) > 1000) {
        throw new DomainException("Decision note too long");
      }
      $q = $pdo->prepare(
        "UPDATE rental_return_assessments SET status=?,decision_note=?,decided_by=?,decided_at=NOW() WHERE assessment_id=? AND status=?",
      );
      $q->execute([
        $decision,
        $note ?: null,
        $_SESSION["user_id"],
        $existing["assessment_id"],
        "Proposed",
      ]);
      if ($q->rowCount() !== 1) {
        throw new DomainException("Assessment changed, refresh and retry");
      }
      $message = "Assessment " . $decision . ". No payment has been created.";
    } else {
      throw new DomainException("Unknown action");
    }
    require_once __DIR__ . "/../includes/audit-events.php";
    require_once __DIR__ . "/../includes/driveease-enhancements.php";
    driveease_audit(
      $pdo,
      (int) $_SESSION["user_id"],
      "assessment." . $action,
      "reservation",
      (int) $id,
      $message,
    );
    de_notify(
      $pdo,
      (int) $r["customer_user_id"],
      "Return assessment updated",
      "Return assessment for reservation #" . $id . ": " . $message,
      "Reservation",
      (int) $id,
    );
    de_notify_admins(
      $pdo,
      "Return assessment updated",
      "Reservation #" . $id . ": " . $message,
      (int) $id,
    );
    $pdo->commit();
    ra_reply(200, ["ok" => true, "message" => $message]);
  }
  $q = $pdo->prepare(
    'SELECT a.*,CONCAT_WS(" ",p.first_name,p.last_name) AS proposed_by_name,CONCAT_WS(" ",d.first_name,d.last_name) AS decided_by_name FROM rental_return_assessments a LEFT JOIN users p ON p.user_id=a.proposed_by LEFT JOIN users d ON d.user_id=a.decided_by WHERE a.reservation_id=?',
  );
  $q->execute([$id]);
  $assessment = $q->fetch() ?: null;
  $q = $pdo->prepare(
    "SELECT inspection_type,mileage_km,fuel_level,has_damage FROM rental_inspections WHERE reservation_id=?",
  );
  $q->execute([$id]);
  $inspections = [];
  foreach ($q->fetchAll() as $v) {
    $inspections[$v["inspection_type"]] = $v;
  }
  ra_reply(200, [
    "assessment" => $assessment,
    "inspections" => $inspections,
    "role" => $role,
    "reservation_status" => $r["status"],
    "csrf_token" => $_SESSION["ra_csrf"],
  ]);
} catch (DomainException $e) {
  if (isset($pdo) && $pdo->inTransaction()) {
    $pdo->rollBack();
  }
  ra_reply(422, ["message" => $e->getMessage()]);
} catch (Throwable $e) {
  if (isset($pdo) && $pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("DriveEase return assessment: " . $e->getMessage());
  ra_reply(500, ["message" => "Assessment unavailable. Verify that the migration is imported."]);
}
