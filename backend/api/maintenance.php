<?php

/** Maintenance management JSON API. No UI markup. */

header("Content-Type: application/json; charset=utf-8");

header("Cache-Control: no-store");

header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/../includes/auth.php";

function maintenanceReply(int $code, array $data): void
{
  http_response_code($code);

  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);

  exit();
}

if (!isLoggedIn()) {
  maintenanceReply(401, ["message" => "Sign in required"]);
}

$role = strtolower(trim(currentUserRole()));

if (!in_array($role, ["administrator", "staff"], true)) {
  maintenanceReply(403, ["message" => "Staff or administrator access required"]);
}

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

if (!in_array($method, ["GET", "POST"], true)) {
  header("Allow: GET, POST");

  maintenanceReply(405, ["message" => "Method not allowed"]);
}

require_once __DIR__ . "/../config/database.php";

require_once __DIR__ . "/../includes/rental-lifecycle.php";

require_once __DIR__ . "/../includes/maintenance-conflicts.php";

try {
  if ($method === "GET") {
    if (($_GET["action"] ?? "") === "csrf") {
      if (empty($_SESSION["maintenance_csrf"])) {
        $_SESSION["maintenance_csrf"] = bin2hex(random_bytes(32));
      }

      maintenanceReply(200, ["csrf_token" => $_SESSION["maintenance_csrf"]]);
    }

    $list = $pdo
      ->query(
        "SELECT m.maintenance_id,m.vehicle_id,m.service_type,m.description,m.schedule_date,m.planned_end_date,m.completed_date,m.status,m.cost,v.vehicle_name FROM maintenance m JOIN vehicles v ON v.vehicle_id=m.vehicle_id ORDER BY m.maintenance_id DESC LIMIT 100",
      )
      ->fetchAll(PDO::FETCH_ASSOC);

    $vehicles = $pdo
      ->query("SELECT vehicle_id,vehicle_name,status FROM vehicles ORDER BY vehicle_name")
      ->fetchAll(PDO::FETCH_ASSOC);

    maintenanceReply(200, ["items" => $list, "vehicles" => $vehicles]);
  }

  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";

  $expectedOrigin = de_public_origin();

  if ($origin !== "" && $origin !== $expectedOrigin) {
    maintenanceReply(403, ["message" => "Invalid origin"]);
  }

  $body = json_decode(file_get_contents("php://input"), true);

  if (!is_array($body)) {
    maintenanceReply(400, ["message" => "Invalid JSON"]);
  }

  $token = (string) ($body["csrf_token"] ?? "");

  if (empty($_SESSION["maintenance_csrf"]) || !hash_equals($_SESSION["maintenance_csrf"], $token)) {
    maintenanceReply(403, ["message" => "Invalid form token; refresh and try again"]);
  }

  $id = filter_var($body["maintenance_id"] ?? 0, FILTER_VALIDATE_INT) ?: 0;

  $vehicleId = filter_var($body["vehicle_id"] ?? 0, FILTER_VALIDATE_INT) ?: 0;

  $type = trim((string) ($body["service_type"] ?? ""));

  $description = trim((string) ($body["description"] ?? ""));

  $status = (string) ($body["status"] ?? "Pending");

  $cost = filter_var($body["cost"] ?? 0, FILTER_VALIDATE_FLOAT);

  $scheduled = trim((string) ($body["schedule_date"] ?? ""));

  $plannedEnd = trim((string) ($body["planned_end_date"] ?? $scheduled));

  $completed = trim((string) ($body["completed_date"] ?? ""));

  if (
    $vehicleId <= 0 ||
    $type === "" ||
    mb_strlen($type) > 150 ||
    mb_strlen($description) > 5000 ||
    $cost === false ||
    $cost < 0 ||
    !in_array($status, ["Pending", "In Progress", "Completed", "Cancelled"], true)
  ) {
    maintenanceReply(422, [
      "message" => "Check vehicle, service type, status, and non-negative cost",
    ]);
  }

  foreach ([$scheduled, $plannedEnd, $completed] as $date) {
    if (
      $date !== "" &&
      (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || date("Y-m-d", strtotime($date)) !== $date)
    ) {
      maintenanceReply(422, ["message" => "Invalid date"]);
    }
  }

  // A completed date is meaningful only after service is marked completed.

  if ($status === "Completed" && $completed === "") {
    maintenanceReply(422, ["message" => "Completed date is required when status is Completed"]);
  }

  if ($status !== "Completed") {
    $completed = "";
  }

  if ($status === "Completed" && $completed > date("Y-m-d")) {
    maintenanceReply(422, ["message" => "Actual completion date cannot be in the future"]);
  }

  if ($completed !== "" && $scheduled !== "" && $completed < $scheduled) {
    maintenanceReply(422, ["message" => "Completed date cannot precede scheduled date"]);
  }

  $check = $pdo->prepare("SELECT vehicle_id FROM vehicles WHERE vehicle_id=?");

  $check->execute([$vehicleId]);

  if (!$check->fetchColumn()) {
    maintenanceReply(404, ["message" => "Vehicle not found"]);
  }

  $oldVehicle = 0;

  if ($id > 0) {
    $check = $pdo->prepare("SELECT vehicle_id FROM maintenance WHERE maintenance_id=?");

    $check->execute([$id]);

    $oldVehicle = (int) $check->fetchColumn();

    if (!$oldVehicle) {
      maintenanceReply(404, ["message" => "Maintenance record not found"]);
    }
  }

  $pdo->beginTransaction();

  try {
    $lockIds = array_unique(array_filter([$vehicleId, $oldVehicle]));
    sort($lockIds, SORT_NUMERIC);

    foreach ($lockIds as $lockId) {
      $lock = $pdo->prepare("SELECT vehicle_id FROM vehicles WHERE vehicle_id=? FOR UPDATE");
      $lock->execute([$lockId]);
    }

    if ($id > 0) {
      $lock = $pdo->prepare(
        "SELECT vehicle_id,status,schedule_date FROM maintenance WHERE maintenance_id=? FOR UPDATE",
      );
      $lock->execute([$id]);
      $current = $lock->fetch();

      if (!$current || (int) $current["vehicle_id"] !== $oldVehicle) {
        throw new DomainException("Maintenance record changed. Refresh and try again.");
      }
    }

    de_assert_maintenance_slot($pdo, $vehicleId, $id, $scheduled, $status, $plannedEnd);

    if ($status === "In Progress") {
      $lock = $pdo->prepare(
        "SELECT reservation_id FROM reservations WHERE vehicle_id=? AND status='Active' LIMIT 1 FOR UPDATE",
      );
      $lock->execute([$vehicleId]);
      if ($lock->fetchColumn()) {
        throw new DomainException("Receive the active rental before starting maintenance");
      }
    }

    $values = [
      $vehicleId,
      $type,
      $description ?: null,
      $scheduled ?: null,
      $plannedEnd ?: null,
      $completed ?: null,
      $status,
      $cost,
    ];

    if ($id > 0) {
      $stmt = $pdo->prepare(
        "UPDATE maintenance SET vehicle_id=?,service_type=?,description=?,schedule_date=?,planned_end_date=?,completed_date=?,status=?,cost=? WHERE maintenance_id=?",
      );

      $stmt->execute([...$values, $id]);
    } else {
      $stmt = $pdo->prepare(
        "INSERT INTO maintenance (vehicle_id,service_type,description,schedule_date,planned_end_date,completed_date,status,cost,created_by) VALUES (?,?,?,?,?,?,?,?,?)",
      );

      $stmt->execute([...$values, (int) ($_SESSION["user_id"] ?? 0)]);

      $id = (int) $pdo->lastInsertId();
    }

    de_reconcile_vehicle($pdo, $vehicleId);

    if ($oldVehicle && $oldVehicle !== $vehicleId) {
      de_reconcile_vehicle($pdo, $oldVehicle);
    }

    require_once __DIR__ . "/../includes/audit-events.php";
    require_once __DIR__ . "/../includes/driveease-enhancements.php";

    driveease_audit(
      $pdo,
      (int) $_SESSION["user_id"],
      "maintenance.saved",
      "maintenance",
      (int) $id,
      "Maintenance updated to " . $status . " for vehicle #" . $vehicleId,
    );

    if (in_array($status, ["Pending", "In Progress"], true)) {
      $affected = $pdo->prepare(
        "SELECT r.reservation_id,c.user_id FROM reservations r JOIN customers c ON c.customer_id=r.customer_id WHERE r.vehicle_id=? AND r.status IN ('Pending','Confirmed','For Release')",
      );
      $affected->execute([$vehicleId]);

      foreach ($affected->fetchAll() as $booking) {
        de_notify(
          $pdo,
          (int) $booking["user_id"],
          "Vehicle maintenance affects your booking",
          "Staff will contact you about vehicle availability for reservation #" .
            $booking["reservation_id"] .
            ".",
          "Reservation",
          (int) $booking["reservation_id"],
        );
        de_notify_admins(
          $pdo,
          "Maintenance booking conflict",
          "Maintenance #" .
            $id .
            " affects reservation #" .
            $booking["reservation_id"] .
            ". Arrange an alternative or policy-based cancellation.",
          (int) $booking["reservation_id"],
        );
      }
    }

    $pdo->commit();
  } catch (Throwable $error) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }

    throw $error;
  }

  maintenanceReply(200, [
    "ok" => true,
    "maintenance_id" => $id,
    "message" => "Maintenance record saved",
  ]);
} catch (DomainException $e) {
  maintenanceReply(422, ["message" => $e->getMessage()]);
} catch (Throwable $e) {
  error_log("DriveEase maintenance API: " . $e->getMessage());

  maintenanceReply(500, [
    "message" => "Unable to complete maintenance request; check PHP error log",
  ]);
}
