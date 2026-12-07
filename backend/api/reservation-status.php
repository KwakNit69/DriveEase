<?php

/** Authenticated, role-scoped reservation lifecycle API. JSON only. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function reservationResponse(int $status, array $body): void
{
  http_response_code($status);
  echo json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  reservationResponse(401, ["message" => "Sign in required"]);
}
if (!in_array(strtolower(trim(currentUserRole())), ["administrator", "staff"], true)) {
  reservationResponse(403, ["message" => "Admin or staff access required"]);
}
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
if ($method === "GET") {
  if (empty($_SESSION["reservation_status_csrf"])) {
    $_SESSION["reservation_status_csrf"] = bin2hex(random_bytes(32));
  }
  require_once __DIR__ . "/../includes/rental-lifecycle.php";
  reservationResponse(200, [
    "csrf_token" => $_SESSION["reservation_status_csrf"],
    "transitions" => de_reservation_transitions(),
  ]);
}
if ($method !== "POST") {
  header("Allow: GET, POST");
  reservationResponse(405, ["message" => "Method not allowed"]);
}
$origin = $_SERVER["HTTP_ORIGIN"] ?? "";
$expected = de_public_origin();
if ($origin !== "" && $origin !== $expected) {
  reservationResponse(403, ["message" => "Invalid origin"]);
}
$body = json_decode(file_get_contents("php://input"), true);
if (!is_array($body)) {
  reservationResponse(400, ["message" => "Invalid JSON"]);
}
if (
  empty($_SESSION["reservation_status_csrf"]) ||
  !hash_equals($_SESSION["reservation_status_csrf"], (string) ($body["csrf_token"] ?? ""))
) {
  reservationResponse(403, ["message" => "Invalid form token"]);
}
$id = filter_var($body["reservation_id"] ?? null, FILTER_VALIDATE_INT);
$status = (string) ($body["status"] ?? "");
$note = trim((string) ($body["note"] ?? ""));
if (strlen($note) > 500) {
  reservationResponse(422, ["message" => "Status note must not exceed 500 bytes"]);
}
if (
  !$id ||
  $id <= 0 ||
  (($body["action"] ?? "") !== "checkin" &&
    !in_array(
      $status,
      [
        "Confirmed",
        "For Release",
        "Active",
        "Returned",
        "Completed",
        "Cancelled",
        "Rejected",
        "No Show",
      ],
      true,
    ))
) {
  reservationResponse(422, ["message" => "Invalid reservation or status"]);
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/rental-lifecycle.php";
try {
  if (($body["action"] ?? "") === "checkin") {
    de_record_checkin(
      $pdo,
      (int) $id,
      (int) $_SESSION["user_id"],
      (string) ($body["agreement_reference"] ?? ""),
      ($body["customer_present"] ?? false) === true,
    );
  } else {
    de_change_reservation_status($pdo, $id, $status, (int) $_SESSION["user_id"], $note);
  }
  reservationResponse(200, ["ok" => true, "message" => "Reservation status updated"]);
} catch (DomainException $e) {
  reservationResponse(422, ["message" => $e->getMessage()]);
} catch (Throwable $e) {
  error_log("DriveEase reservation status: " . $e->getMessage());
  reservationResponse(500, ["message" => "Unable to update reservation; check error log"]);
}
