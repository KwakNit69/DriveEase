<?php

header("Content-Type: application/json; charset=utf-8");

header("Cache-Control: no-store");

header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/../includes/auth.php";

if (!isLoggedIn()) {
  http_response_code(401);
  echo json_encode(["message" => "Sign in required"]);
  exit();
}

if (strtolower(currentUserRole()) !== "customer") {
  http_response_code(403);
  echo json_encode(["message" => "Customer role required"]);
  exit();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Allow: POST");
  http_response_code(405);
  echo json_encode(["message" => "Method not allowed"]);
  exit();
}

// Ensure browser actions come from our own local application.

$origin = $_SERVER["HTTP_ORIGIN"] ?? "";

if ($origin !== "" && $origin !== de_public_origin()) {
  http_response_code(403);
  echo json_encode(["message" => "Invalid request origin"]);
  exit();
}

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
  http_response_code(400);
  echo json_encode(["message" => "Invalid JSON"]);
  exit();
}

if (
  empty($_SESSION["booking_csrf"]) ||
  !hash_equals($_SESSION["booking_csrf"], (string) ($data["csrf_token"] ?? ""))
) {
  http_response_code(403);
  echo json_encode(["message" => "Invalid booking security token"]);
  exit();
}

$requestKey = (string) ($data["request_key"] ?? "");

if (!preg_match('/^[a-zA-Z0-9-]{16,48}$/D', $requestKey)) {
  http_response_code(422);
  echo json_encode(["message" => "A valid request key is required"]);
  exit();
}

if (!preg_match('/^[a-f0-9]{64}$/D', (string) ($data["expected_policy"] ?? ""))) {
  http_response_code(422);
  exit(json_encode(["message" => "Review the current rental terms before submitting"]));
}

$expectedRate = (string) ($data["expected_rate"] ?? "");
if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $expectedRate)) {
  http_response_code(422);
  echo json_encode(["message" => "Check the current quote before submitting"]);
  exit();
}

require_once __DIR__ . "/../config/database.php";

require_once __DIR__ . "/../includes/driveease-enhancements.php";

require_once __DIR__ . "/../includes/reservation-functions.php";

try {
  $s = $pdo->prepare("SELECT customer_id FROM customers WHERE user_id=? LIMIT 1");
  $s->execute([(int) $_SESSION["user_id"]]);
  $cid = (int) $s->fetchColumn();

  if (!$cid) {
    http_response_code(403);
    echo json_encode(["message" => "Customer profile missing"]);
    exit();
  }

  // Eligibility and the single-open-booking rule are rechecked under lock in the service.

  $vehicleId = (int) ($data["vehicle_id"] ?? 0);

  $pickup = driveease_parse_datetime_local((string) ($data["pickup_date"] ?? ""));

  $dropoff = driveease_parse_datetime_local((string) ($data["dropoff_date"] ?? ""));

  if (
    !$vehicleId ||
    !$pickup ||
    !$dropoff ||
    $pickup->getTimestamp() < time() ||
    $dropoff <= $pickup
  ) {
    http_response_code(422);
    echo json_encode(["message" => "Choose a vehicle and valid future rental dates"]);
    exit();
  }

  $id = driveease_save_reservation($pdo, [
    "reservation_id" => 0,
    "customer_id" => $cid,
    "vehicle_id" => $vehicleId,
    "pickup" => $pickup,
    "dropoff" => $dropoff,
    "pickup_location" => substr(trim((string) ($data["pickup_location"] ?? "")), 0, 180),
    "dropoff_location" => substr(trim((string) ($data["dropoff_location"] ?? "")), 0, 180),
    "status" => "Pending",
    "expected_rate" => $expectedRate,
    "expected_policy" => (string) ($data["expected_policy"] ?? ""),
    "request_key" => "booking:" . (int) $_SESSION["user_id"] . ":" . $requestKey,
  ]);

  echo json_encode([
    "ok" => true,
    "reservation_id" => (int) $id,
    "message" => "Reservation submitted for confirmation",
  ]);
} catch (DomainException $e) {
  http_response_code(422);
  echo json_encode(["message" => $e->getMessage()]);
} catch (Throwable $e) {
  error_log("DriveEase reservation API: " . $e->getMessage());
  http_response_code(500);
  echo json_encode(["message" => "Reservation could not be saved. Please refresh and try again."]);
}
