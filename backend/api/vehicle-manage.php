<?php

/** Vehicle create/edit/retire API; all presentation stays in frontend. */

header("Content-Type: application/json; charset=utf-8");

header("Cache-Control: no-store");

header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/../includes/auth.php";

function vehicleResponse(int $code, array $data): void
{
  http_response_code($code);
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}

if (!isLoggedIn()) {
  vehicleResponse(401, ["message" => "Sign in required"]);
}

if (!in_array(strtolower(currentUserRole()), ["administrator", "staff"], true)) {
  vehicleResponse(403, ["message" => "Staff access required"]);
}

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

if (!in_array($method, ["GET", "POST", "DELETE"], true)) {
  header("Allow: GET, POST, DELETE");
  vehicleResponse(405, ["message" => "Method not allowed"]);
}

$origin = $_SERVER["HTTP_ORIGIN"] ?? "";

$expected = de_public_origin();

if ($origin !== "" && $origin !== $expected) {
  vehicleResponse(403, ["message" => "Invalid origin"]);
}

require_once __DIR__ . "/../config/database.php";

require_once __DIR__ . "/../includes/vehicle-clearance.php";

require_once __DIR__ . "/../includes/audit-events.php";

require_once __DIR__ . "/../includes/vehicle-photos.php";
$stored = [];
try {
  if ($method === "GET") {
    if (empty($_SESSION["vehicle_manage_csrf"])) {
      $_SESSION["vehicle_manage_csrf"] = bin2hex(random_bytes(32));
    }

    $vehicles = $pdo
      ->query(
        "SELECT vehicle_id,category_id,plate_number,vehicle_name,brand,model,year,transmission,fuel_type,seats,daily_rate,status,description FROM vehicles ORDER BY vehicle_id DESC LIMIT 300",
      )
      ->fetchAll(PDO::FETCH_ASSOC);

    $categories = $pdo
      ->query("SELECT category_id,category_name FROM vehicle_categories ORDER BY category_name")
      ->fetchAll(PDO::FETCH_ASSOC);

    $repairs = $pdo
      ->query(
        "SELECT maintenance_id,vehicle_id,service_type,completed_date FROM maintenance WHERE status='Completed' ORDER BY maintenance_id DESC LIMIT 500",
      )
      ->fetchAll(PDO::FETCH_ASSOC);

    vehicleResponse(200, [
      "completed_maintenance" => $repairs,
      "items" => $vehicles,
      "categories" => $categories,
      "csrf_token" => $_SESSION["vehicle_manage_csrf"],
    ]);
  }

  if ($method === "DELETE") {
    $raw = file_get_contents("php://input");
    $body = $raw ? json_decode($raw, true) : [];

    if (!is_array($body)) {
      vehicleResponse(400, ["message" => "Expected JSON request"]);
    }

    if (
      empty($_SESSION["vehicle_manage_csrf"]) ||
      !hash_equals($_SESSION["vehicle_manage_csrf"], (string) ($body["csrf_token"] ?? ""))
    ) {
      vehicleResponse(403, ["message" => "Invalid form token"]);
    }

    $id = filter_var($body["vehicle_id"] ?? 0, FILTER_VALIDATE_INT) ?: 0;

    if ($id <= 0) {
      vehicleResponse(422, ["message" => "Invalid vehicle ID"]);
    }

    // Check for reservations (foreign key constraint)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE vehicle_id=?");
    $stmt->execute([$id]);
    if ((int) $stmt->fetchColumn() > 0) {
      vehicleResponse(422, [
        "message" =>
          "Cannot delete vehicle with existing reservations. Consider retiring it instead (via status update).",
      ]);
    }

    $pdo->beginTransaction();

    // Photos and maintenance will be deleted by CASCADE as per schema.
    $stmt = $pdo->prepare("DELETE FROM vehicles WHERE vehicle_id=?");
    $stmt->execute([$id]);

    driveease_audit(
      $pdo,
      (int) $_SESSION["user_id"],
      "vehicle.deleted",
      "vehicle",
      $id,
      "Vehicle permanently deleted from fleet",
    );

    $pdo->commit();

    vehicleResponse(200, [
      "ok" => true,
      "vehicle_id" => $id,
      "message" => "Vehicle deleted successfully",
    ]);
  }

  $multipart = str_starts_with(strtolower($_SERVER["CONTENT_TYPE"] ?? ""), "multipart/form-data");

  $body = $multipart ? $_POST : json_decode(file_get_contents("php://input"), true);

  if ($multipart && !$_POST && (int) ($_SERVER["CONTENT_LENGTH"] ?? 0) > 0) {
    vehicleResponse(413, ["message" => "The upload is too large. Choose smaller photos."]);
  }

  if (!is_array($body)) {
    vehicleResponse(400, ["message" => "Expected JSON request"]);
  }

  if (
    empty($_SESSION["vehicle_manage_csrf"]) ||
    !hash_equals($_SESSION["vehicle_manage_csrf"], (string) ($body["csrf_token"] ?? ""))
  ) {
    vehicleResponse(403, ["message" => "Invalid form token"]);
  }

  $id = filter_var($body["vehicle_id"] ?? 0, FILTER_VALIDATE_INT) ?: 0;

  $category = filter_var($body["category_id"] ?? 0, FILTER_VALIDATE_INT) ?: 0;

  $plate = strtoupper(trim((string) ($body["plate_number"] ?? "")));

  $name = trim((string) ($body["vehicle_name"] ?? ""));

  $brand = trim((string) ($body["brand"] ?? ""));

  $model = trim((string) ($body["model"] ?? ""));

  $year = ($body["year"] ?? "") === "" ? null : filter_var($body["year"], FILTER_VALIDATE_INT);

  $seats = ($body["seats"] ?? "") === "" ? null : filter_var($body["seats"], FILTER_VALIDATE_INT);

  $rate = filter_var($body["daily_rate"] ?? "", FILTER_VALIDATE_FLOAT);

  $transmission = (string) ($body["transmission"] ?? "Automatic");

  $fuel = (string) ($body["fuel_type"] ?? "Gasoline");

  $status = (string) ($body["status"] ?? "Available");

  $description = trim((string) ($body["description"] ?? ""));

  if (
    $category <= 0 ||
    $plate === "" ||
    strlen($plate) > 40 ||
    $name === "" ||
    mb_strlen($name) > 180 ||
    mb_strlen($brand) > 100 ||
    mb_strlen($model) > 100 ||
    mb_strlen($description) > 5000 ||
    ($year !== null && ($year === false || $year < 1900 || $year > (int) date("Y") + 1)) ||
    ($seats !== null && ($seats === false || $seats < 1 || $seats > 100)) ||
    $rate === false ||
    $rate < 0 ||
    !is_finite((float) $rate) ||
    !in_array($transmission, ["Automatic", "Manual"], true) ||
    !in_array($fuel, ["Gasoline", "Diesel", "Hybrid", "Electric"], true) ||
    !in_array($status, ["Available", "Rented", "Maintenance", "Unavailable", "Retired"], true)
  ) {
    vehicleResponse(422, ["message" => "Please review the vehicle fields"]);
  }

  $stmt = $pdo->prepare("SELECT category_id FROM vehicle_categories WHERE category_id=?");
  $stmt->execute([$category]);

  if (!$stmt->fetchColumn()) {
    vehicleResponse(422, ["message" => "Invalid category"]);
  }

  $stmt = $pdo->prepare(
    "SELECT vehicle_id FROM vehicles WHERE plate_number=? AND vehicle_id<>? LIMIT 1",
  );
  $stmt->execute([$plate, $id]);

  if ($stmt->fetchColumn()) {
    vehicleResponse(409, ["message" => "Plate number already registered"]);
  }

  $uploads = de_vehicle_photo_uploads($_FILES);

  $pdo->beginTransaction();

  if ($id > 0) {
    $stmt = $pdo->prepare("SELECT status FROM vehicles WHERE vehicle_id=? FOR UPDATE");
    $stmt->execute([$id]);
    $oldStatus = $stmt->fetchColumn();

    if ($oldStatus === false) {
      $pdo->rollBack();
      vehicleResponse(404, ["message" => "Vehicle not found"]);
    }

    // Do not let manual editing bypass rental or maintenance lifecycle checks.

    if ($oldStatus === "Unavailable" && $status === "Available") {
      de_assert_vehicle_clearance(
        $pdo,
        $id,
        (int) $_SESSION["user_id"],
        (int) ($body["clearance_maintenance_id"] ?? 0),
        trim((string) ($body["clearance_note"] ?? "")),
        in_array($body["clearance_confirmed"] ?? false, ["on", "1", true], true),
      );
    } elseif (
      $status !== $oldStatus &&
      in_array($status, ["Available", "Rented", "Maintenance"], true)
    ) {
      throw new DomainException(
        "Use reservation or maintenance workflows to change operational vehicle status",
      );
    }

    $stmt = $pdo->prepare(
      "UPDATE vehicles SET category_id=?,plate_number=?,vehicle_name=?,brand=?,model=?,year=?,transmission=?,fuel_type=?,seats=?,daily_rate=?,status=?,description=? WHERE vehicle_id=?",
    );

    $stmt->execute([
      $category,
      $plate,
      $name,
      $brand ?: null,
      $model ?: null,
      $year,
      $transmission,
      $fuel,
      $seats,
      $rate,
      $status,
      $description ?: null,
      $id,
    ]);
  } else {
    if ($status === "Rented" || $status === "Maintenance") {
      throw new DomainException(
        "New vehicles cannot start in an active rental or maintenance state",
      );
    }

    $stmt = $pdo->prepare(
      "INSERT INTO vehicles (category_id,plate_number,vehicle_name,brand,model,year,transmission,fuel_type,seats,daily_rate,status,description) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
    );

    $stmt->execute([
      $category,
      $plate,
      $name,
      $brand ?: null,
      $model ?: null,
      $year,
      $transmission,
      $fuel,
      $seats,
      $rate,
      $status,
      $description ?: null,
    ]);

    $id = (int) $pdo->lastInsertId();
  }

  de_vehicle_photo_store($pdo, $id, $uploads, $stored);

  driveease_audit(
    $pdo,
    (int) $_SESSION["user_id"],
    isset($oldStatus) && $oldStatus === "Unavailable" && $status === "Available"
      ? "vehicle.hold_cleared"
      : "vehicle.saved",
    "vehicle",
    $id,
    isset($oldStatus) && $oldStatus === "Unavailable" && $status === "Available"
      ? "Completed maintenance #" .
        (int) $body["clearance_maintenance_id"] .
        ": " .
        trim((string) $body["clearance_note"])
      : "Vehicle details updated",
  );

  $pdo->commit();

  vehicleResponse(200, [
    "ok" => true,
    "vehicle_id" => $id,
    "message" => "Vehicle saved successfully",
  ]);
} catch (DomainException $error) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  de_vehicle_photo_cleanup($stored);
  vehicleResponse(422, ["message" => $error->getMessage()]);
} catch (Throwable $error) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  de_vehicle_photo_cleanup($stored);
  if ($error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1062) {
    vehicleResponse(409, ["message" => "Plate number already registered"]);
  }
  error_log("DriveEase vehicle management API: " . $error->getMessage());
  vehicleResponse(500, ["message" => "Could not save vehicle; review PHP error log"]);
}
