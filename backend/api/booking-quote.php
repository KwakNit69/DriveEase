<?php

/** Read-only quote and availability check; the POST endpoint rechecks on save. */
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
  echo json_encode(["message" => "Customer account required"]);
  exit();
}
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
  header("Allow: GET");
  http_response_code(405);
  echo json_encode(["message" => "Method not allowed"]);
  exit();
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/driveease-enhancements.php";
require_once __DIR__ . "/../includes/admin-functions.php";
require_once __DIR__ . "/../includes/reservation-functions.php";
function booking_out(int $status, array $result): void
{
  http_response_code($status);
  echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
try {
  $customerQuery = $pdo->prepare("SELECT customer_id FROM customers WHERE user_id=? LIMIT 1");
  $customerQuery->execute([(int) $_SESSION["user_id"]]);
  $customerId = (int) $customerQuery->fetchColumn();
  if (!$customerId) {
    booking_out(403, ["message" => "Customer profile missing"]);
  }
  [$allowed, $reason] = de_eligibility($pdo, $customerId);
  if (!$allowed) {
    booking_out(403, ["message" => (string) $reason]);
  }
  if (de_existing_reservation($pdo, $customerId, 0)) {
    booking_out(409, [
      "message" => "Please complete or cancel your existing reservation before booking again.",
    ]);
  }
  $vehicleId = filter_var($_GET["vehicle_id"] ?? null, FILTER_VALIDATE_INT);
  $pickup = driveease_parse_datetime_local((string) ($_GET["pickup_date"] ?? ""));
  $dropoff = driveease_parse_datetime_local((string) ($_GET["dropoff_date"] ?? ""));
  if (
    !$vehicleId ||
    !$pickup ||
    !$dropoff ||
    $pickup->getTimestamp() < time() ||
    $dropoff <= $pickup
  ) {
    booking_out(422, ["message" => "Select a vehicle and a valid future pickup and return date."]);
  }
  $vehicleQuery = $pdo->prepare(
    "SELECT vehicle_id,vehicle_name,daily_rate FROM vehicles WHERE vehicle_id=? LIMIT 1",
  );
  $vehicleQuery->execute([$vehicleId]);
  $vehicle = $vehicleQuery->fetch(PDO::FETCH_ASSOC);
  if (!$vehicle) {
    booking_out(404, ["message" => "Vehicle not found"]);
  }
  $available = driveease_get_available_vehicles(
    $pdo,
    $pickup->format("Y-m-d H:i:s"),
    $dropoff->format("Y-m-d H:i:s"),
  );
  $isAvailable = false;
  foreach ($available as $row) {
    if ((int) $row["vehicle_id"] === (int) $vehicleId) {
      $isAvailable = true;
      break;
    }
  }
  if (!$isAvailable) {
    booking_out(409, [
      "message" =>
        "This vehicle is unavailable for the selected period. Try different dates or another vehicle.",
      "available" => false,
    ]);
  }
  require_once __DIR__ . "/../includes/rental-policy.php";
  $policy = de_rental_policy($pdo);
  $days = driveease_rental_days($pickup, $dropoff);
  booking_out(200, [
    "policy" => $policy,
    "policy_hash" => de_policy_hash($policy),
    "available" => true,
    "vehicle_id" => (int) $vehicleId,
    "vehicle_name" => $vehicle["vehicle_name"],
    "days" => $days,
    "daily_rate" => $vehicle["daily_rate"],
    "estimated_total" => de_decimal($days * de_cents($vehicle["daily_rate"])),
    "currency" => "PHP",
    "message" =>
      "Available at the time of this check. Availability is verified again when submitting.",
  ]);
} catch (Throwable $e) {
  error_log("DriveEase booking quote: " . $e->getMessage());
  booking_out(500, ["message" => "Unable to check booking availability right now."]);
}
