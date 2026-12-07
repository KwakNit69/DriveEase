<?php

/** Authenticated rental inspection API. JSON-only; photos are stored privately. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function ri_out(int $code, array $value): void
{
  http_response_code($code);
  echo json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  ri_out(401, ["message" => "Please sign in"]);
}
$role = strtolower(trim(currentUserRole()));
if (!in_array($role, ["administrator", "staff", "customer"], true)) {
  ri_out(403, ["message" => "Not authorized"]);
}
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
if (!in_array($method, ["GET", "POST"], true)) {
  ri_out(405, ["message" => "Method not allowed"]);
}
if (empty($_SESSION["ri_csrf"])) {
  $_SESSION["ri_csrf"] = bin2hex(random_bytes(32));
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/storage.php";
try {
  $id = filter_var(
    $method === "GET" ? $_GET["reservation_id"] ?? null : $_POST["reservation_id"] ?? null,
    FILTER_VALIDATE_INT,
  );
  if (!$id || $id < 1) {
    ri_out(422, ["message" => "Choose a reservation"]);
  }
  $q = $pdo->prepare(
    "SELECT r.reservation_id,r.status,r.vehicle_id,c.user_id AS customer_user_id FROM reservations r JOIN customers c ON c.customer_id=r.customer_id WHERE r.reservation_id=?",
  );
  $q->execute([$id]);
  $r = $q->fetch(PDO::FETCH_ASSOC);
  if (!$r) {
    ri_out(404, ["message" => "Reservation not found"]);
  }
  if ($role === "customer" && (int) $r["customer_user_id"] !== (int) $_SESSION["user_id"]) {
    ri_out(403, ["message" => "This is not your reservation"]);
  }
  if ($method === "GET" && isset($_GET["photo_id"])) {
    $photoId = filter_var($_GET["photo_id"], FILTER_VALIDATE_INT);
    if (!$photoId) {
      ri_out(422, ["message" => "Invalid image"]);
    }
    $q = $pdo->prepare(
      "SELECT photo_file,photo_mime FROM rental_inspections WHERE inspection_id=? AND reservation_id=?",
    );
    $q->execute([$photoId, $id]);
    $photo = $q->fetch(PDO::FETCH_ASSOC);
    if (!$photo || !$photo["photo_file"]) {
      ri_out(404, ["message" => "Image not found"]);
    }
    $path = de_storage_root() . "/inspection-photos/" . basename($photo["photo_file"]);
    if (!is_file($path)) {
      ri_out(404, ["message" => "Image unavailable"]);
    }
    header("Content-Type: " . $photo["photo_mime"]);
    header("Content-Length: " . filesize($path));
    header('Content-Disposition: inline; filename="inspection-photo"');
    header("X-Content-Type-Options: nosniff");
    readfile($path);
    exit();
  }
  if ($method === "GET") {
    $q = $pdo->prepare(
      'SELECT i.inspection_id,i.inspection_type,i.mileage_km,i.fuel_level,i.condition_rating,i.notes,i.has_damage,i.photo_file IS NOT NULL AS has_photo,i.created_at,CONCAT_WS(" ",u.first_name,u.last_name) AS inspected_by FROM rental_inspections i LEFT JOIN users u ON u.user_id=i.inspected_by WHERE i.reservation_id=? ORDER BY i.inspection_id DESC',
    );
    $q->execute([$id]);
    ri_out(200, [
      "items" => $q->fetchAll(PDO::FETCH_ASSOC),
      "csrf_token" => $_SESSION["ri_csrf"],
      "can_edit" => $role !== "customer",
      "reservation_status" => $r["status"],
    ]);
  }
  if ($role === "customer") {
    ri_out(403, ["message" => "Only staff can record inspections"]);
  }
  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
  $expected = de_public_origin();
  if ($origin !== "" && $origin !== $expected) {
    ri_out(403, ["message" => "Invalid origin"]);
  }
  if (!hash_equals($_SESSION["ri_csrf"], (string) ($_POST["csrf_token"] ?? ""))) {
    ri_out(403, ["message" => "Invalid form token"]);
  }
  $type = (string) ($_POST["inspection_type"] ?? "");
  $fuel = (string) ($_POST["fuel_level"] ?? "");
  $rating = (string) ($_POST["condition_rating"] ?? "");
  $notes = trim((string) ($_POST["notes"] ?? ""));
  $damage = (string) ($_POST["has_damage"] ?? "0");
  $mileage = filter_var($_POST["mileage_km"] ?? null, FILTER_VALIDATE_INT);
  if (
    !in_array($type, ["Checkout", "Return"], true) ||
    $mileage === false ||
    $mileage < 0 ||
    $mileage > 2000000 ||
    !in_array($fuel, ["Empty", "1/4", "1/2", "3/4", "Full"], true) ||
    !in_array($rating, ["Excellent", "Good", "Fair", "Damaged"], true) ||
    !in_array($damage, ["0", "1"], true) ||
    strlen($notes) > 2000
  ) {
    ri_out(422, ["message" => "Review the inspection fields"]);
  }
  if ($damage === "1" && strlen($notes) < 5) {
    ri_out(422, ["message" => "Describe any damage in the notes"]);
  }
  $upload = $_FILES["photo"] ?? null;
  $tmp = null;
  $filename = null;
  $mime = null;
  if ($upload && ($upload["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    if (
      $upload["error"] !== UPLOAD_ERR_OK ||
      $upload["size"] > 5242880 ||
      $upload["size"] < 1 ||
      !is_uploaded_file($upload["tmp_name"])
    ) {
      ri_out(422, ["message" => "Image upload failed or exceeds 5 MB"]);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload["tmp_name"]);
    $types = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
    if (!isset($types[$mime]) || @getimagesize($upload["tmp_name"]) === false) {
      ri_out(422, ["message" => "Upload a valid JPG, PNG or WEBP image"]);
    }
    $filename = bin2hex(random_bytes(20)) . "." . $types[$mime];
    $folder = de_storage_root() . "/inspection-photos";
    if (!is_dir($folder) && !mkdir($folder, 0700, true)) {
      ri_out(500, ["message" => "Photo storage unavailable"]);
    }
    $tmp = $folder . "/" . $filename;
    if (!move_uploaded_file($upload["tmp_name"], $tmp)) {
      ri_out(500, ["message" => "Cannot save photo"]);
    }
  }
  $pdo->beginTransaction();
  try {
    $lock = $pdo->prepare("SELECT status FROM reservations WHERE reservation_id=? FOR UPDATE");
    $lock->execute([$id]);
    $status = $lock->fetchColumn();
    if (
      ($type === "Checkout" && !in_array($status, ["Confirmed", "For Release"], true)) ||
      ($type === "Return" && $status !== "Returned")
    ) {
      throw new DomainException("Record physical return before the return inspection");
    }
    if (!$filename) {
      throw new DomainException("A vehicle condition photo is required for the inspection");
    }
    $check = $pdo->prepare(
      "SELECT inspection_id,mileage_km FROM rental_inspections WHERE reservation_id=? AND inspection_type=? LIMIT 1",
    );
    $check->execute([$id, $type]);
    if ($check->fetch()) {
      throw new DomainException("This inspection has already been recorded");
    }
    if ($type === "Return") {
      $q = $pdo->prepare(
        "SELECT mileage_km FROM rental_inspections WHERE reservation_id=? AND inspection_type='Checkout'",
      );
      $q->execute([$id]);
      $previous = $q->fetchColumn();
      if ($previous === false) {
        throw new DomainException("Checkout inspection is required first");
      }
      if ($mileage < (int) $previous) {
        throw new DomainException("Return mileage cannot be lower than checkout mileage");
      }
    }
    $q = $pdo->prepare(
      "INSERT INTO rental_inspections (reservation_id,vehicle_id,inspection_type,mileage_km,fuel_level,condition_rating,has_damage,notes,photo_file,photo_mime,inspected_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
    );
    $q->execute([
      $id,
      $r["vehicle_id"],
      $type,
      $mileage,
      $fuel,
      $rating,
      (int) $damage,
      $notes ?: null,
      $filename,
      $mime,
      (int) $_SESSION["user_id"],
    ]);
    if ($type === "Return" && ($damage === "1" || $rating === "Damaged")) {
      $pdo
        ->prepare("UPDATE vehicles SET status='Unavailable' WHERE vehicle_id=?")
        ->execute([$r["vehicle_id"]]);
      require_once __DIR__ . "/../includes/driveease-enhancements.php";
      de_notify_admins(
        $pdo,
        "Vehicle safety hold",
        "Return inspection flagged vehicle #" .
          $r["vehicle_id"] .
          " as damaged. Staff must resolve the safety hold before renting it again.",
        (int) $id,
      );
    }
    require_once __DIR__ . "/../includes/audit-events.php";
    driveease_audit(
      $pdo,
      (int) $_SESSION["user_id"],
      "inspection.recorded",
      "reservation",
      (int) $id,
      $type . " inspection recorded with mileage, fuel and condition photo",
    );
    $pdo->commit();
    ri_out(201, ["ok" => true, "message" => $type . " inspection saved"]);
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    if ($tmp && is_file($tmp)) {
      unlink($tmp);
    }
    throw $e;
  }
} catch (DomainException $e) {
  ri_out(422, ["message" => $e->getMessage()]);
} catch (Throwable $e) {
  error_log("DriveEase rental inspection: " . $e->getMessage());
  ri_out(500, [
    "message" =>
      "Unable to load or save inspection. Check that the database migration was imported.",
  ]);
}
