<?php

/** Vehicle photo management API — no HTML output. */

header("Content-Type: application/json; charset=utf-8");

header("Cache-Control: no-store");

header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/../includes/auth.php";

function imageReply(int $code, array $payload): void
{
  http_response_code($code);

  echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);

  exit();
}

if (!isLoggedIn()) {
  imageReply(401, ["message" => "Sign in required"]);
}

if (!in_array(strtolower(currentUserRole()), ["administrator", "staff"], true)) {
  imageReply(403, ["message" => "Staff or administrator access required"]);
}

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

if (!in_array($method, ["GET", "POST"], true)) {
  header("Allow: GET, POST");

  imageReply(405, ["message" => "Method not allowed"]);
}

require_once __DIR__ . "/../config/database.php";

require_once __DIR__ . "/../includes/audit-events.php";
require_once __DIR__ . "/../includes/storage.php";

require_once __DIR__ . "/../includes/vehicle-photos.php";
$stored = [];
try {
  if (empty($_SESSION["vehicle_image_csrf"])) {
    $_SESSION["vehicle_image_csrf"] = bin2hex(random_bytes(32));
  }

  if ($method === "GET") {
    $vehicleId = filter_input(INPUT_GET, "vehicle_id", FILTER_VALIDATE_INT);

    if (!$vehicleId || $vehicleId < 1) {
      imageReply(422, ["message" => "Select a vehicle"]);
    }

    $check = $pdo->prepare("SELECT vehicle_id FROM vehicles WHERE vehicle_id = ?");

    $check->execute([$vehicleId]);

    if (!$check->fetchColumn()) {
      imageReply(404, ["message" => "Vehicle not found"]);
    }

    $stmt = $pdo->prepare(
      "SELECT image_id, image_path, is_primary, photo_view FROM vehicle_images WHERE vehicle_id = ? ORDER BY is_primary DESC, image_id DESC",
    );

    $stmt->execute([$vehicleId]);

    imageReply(200, [
      "images" => $stmt->fetchAll(PDO::FETCH_ASSOC),
      "csrf_token" => $_SESSION["vehicle_image_csrf"],
    ]);
  }

  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";

  $scheme = !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off" ? "https" : "http";

  if ($origin !== "" && !hash_equals(de_public_origin(), $origin)) {
    imageReply(403, ["message" => "Invalid origin"]);
  }

  if (!hash_equals($_SESSION["vehicle_image_csrf"], (string) ($_POST["csrf_token"] ?? ""))) {
    imageReply(403, ["message" => "Invalid form token"]);
  }

  $vehicleId = filter_var($_POST["vehicle_id"] ?? null, FILTER_VALIDATE_INT);

  if (!$vehicleId || $vehicleId < 1) {
    imageReply(422, ["message" => "Select a saved vehicle first"]);
  }

  $stmt = $pdo->prepare("SELECT vehicle_id FROM vehicles WHERE vehicle_id = ?");

  $stmt->execute([$vehicleId]);

  if (!$stmt->fetchColumn()) {
    imageReply(404, ["message" => "Vehicle not found"]);
  }

  $uploads = de_vehicle_photo_uploads($_FILES);
  if (!$uploads) {
    imageReply(422, ["message" => "Choose at least one photo"]);
  }
  $pdo->beginTransaction();
  de_vehicle_photo_store($pdo, (int) $vehicleId, $uploads, $stored);
  driveease_audit(
    $pdo,
    (int) $_SESSION["user_id"],
    "vehicle.photo_uploaded",
    "vehicle",
    (int) $vehicleId,
    count($uploads) . " vehicle photo(s) uploaded",
  );
  $pdo->commit();
  imageReply(201, [
    "message" => "Vehicle photos saved",
    "image_path" => "uploads/vehicles/" . basename($stored[0]),
  ]);
} catch (DomainException $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  de_vehicle_photo_cleanup($stored);
  imageReply(422, ["message" => $e->getMessage()]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  de_vehicle_photo_cleanup($stored);

  error_log("DriveEase vehicle images: " . $e->getMessage());

  imageReply(500, ["message" => "Could not save vehicle photos. Please try again."]);
}
