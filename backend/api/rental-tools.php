<?php

declare(strict_types=1);

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

require_once __DIR__ . "/../includes/auth.php";

function rt_reply(int $status, array $body): never
{
  http_response_code($status);
  echo json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}

if (!isLoggedIn()) {
  rt_reply(401, ["message" => "Sign in required"]);
}

if (!in_array(strtolower(currentUserRole()), ["customer", "staff", "administrator"], true)) {
  rt_reply(403, ["message" => "Access denied"]);
}

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/rental-tools.php";

$method = $_SERVER["REQUEST_METHOD"];
if (!in_array($method, ["GET", "POST"], true)) {
  rt_reply(405, ["message" => "Method not allowed"]);
}

$data = $method === "POST" ? json_decode(file_get_contents("php://input"), true) : $_GET;
if (!is_array($data)) {
  rt_reply(400, ["message" => "Invalid JSON"]);
}

$id = filter_var($data["reservation_id"] ?? 0, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
  rt_reply(422, ["message" => "Choose a reservation"]);
}

if (empty($_SESSION["rental_tools_csrf"])) {
  $_SESSION["rental_tools_csrf"] = bin2hex(random_bytes(32));
}

try {
  $q = $pdo->prepare(
    "SELECT c.user_id FROM reservations r JOIN customers c ON c.customer_id=r.customer_id WHERE r.reservation_id=?",
  );
  $q->execute([$id]);
  $owner = $q->fetchColumn();

  if (!$owner) {
    rt_reply(404, ["message" => "Reservation not found"]);
  }
  if (strtolower(currentUserRole()) === "customer" && (int) $owner !== (int) $_SESSION["user_id"]) {
    rt_reply(403, ["message" => "Access denied"]);
  }

  if ($method === "POST") {
    $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
    $expected = de_public_origin();

    if (
      ($origin !== "" && $origin !== $expected) ||
      !hash_equals($_SESSION["rental_tools_csrf"], (string) ($data["csrf_token"] ?? ""))
    ) {
      rt_reply(403, ["message" => "Invalid form token or origin"]);
    }

    $pdo->beginTransaction();
    de_rental_tool_action($pdo, (int) $id, (int) $_SESSION["user_id"], $data);
    $pdo->commit();
    rt_reply(200, ["message" => "Rental updated"]);
  }

  $pdo->beginTransaction();
  $r = de_lock_rental($pdo, (int) $id, (int) $_SESSION["user_id"]);

  $quote = null;
  if (!empty($data["requested_dropoff"])) {
    $quote = de_extension_price($r, (string) $data["requested_dropoff"]);
    de_check_extension($pdo, $r, (string) $data["requested_dropoff"]);
  }

  $q = $pdo->prepare(
    "SELECT * FROM rental_extensions WHERE reservation_id=? ORDER BY extension_id DESC LIMIT 30",
  );
  $q->execute([$id]);
  $extensions = $q->fetchAll();

  $q = $pdo->prepare(
    "SELECT entry_id,entry_type,amount,reference,reason,created_at FROM security_deposit_entries WHERE reservation_id=? ORDER BY entry_id DESC LIMIT 100",
  );
  $q->execute([$id]);
  $entries = $q->fetchAll();
  $deposit = de_deposit_summary($pdo, (int) $id);

  $q = $pdo->prepare(
    'SELECT s.*,CONCAT_WS(" ",u.first_name,u.last_name) AS decided_by_name FROM rental_terminal_settlements s JOIN users u ON u.user_id=s.decided_by WHERE s.reservation_id=?',
  );
  $q->execute([$id]);
  $settlement = $q->fetch() ?: null;

  $bill = driveease_billing_summary($pdo, (int) $id);

  $pdo->commit();
  rt_reply(200, [
    "settlement" => $settlement,
    "bill" => $bill,
    "reservation" => $r,
    "extensions" => $extensions,
    "deposit" => $deposit,
    "deposit_entries" => $entries,
    "extension_total" => $quote,
    "csrf_token" => $_SESSION["rental_tools_csrf"],
  ]);
} catch (DomainException | InvalidArgumentException $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  rt_reply(422, ["message" => $e->getMessage()]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("DriveEase rental tools failure: " . get_class($e));
  rt_reply(500, ["message" => "Rental tools temporarily unavailable"]);
}
