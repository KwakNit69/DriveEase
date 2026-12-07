<?php

/** JSON-only manual payment recording for staff and administrators. */

header("Content-Type: application/json; charset=utf-8");

header("Cache-Control: no-store");

header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/../includes/auth.php";

function paymentReply(int $status, array $data): void
{
  http_response_code($status);

  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);

  exit();
}

if (!isLoggedIn()) {
  paymentReply(401, ["message" => "Sign in required"]);
}

$role = strtolower(trim(currentUserRole()));

if (!in_array($role, ["administrator", "staff"], true)) {
  paymentReply(403, ["message" => "Staff or administrator access required"]);
}

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

if (!in_array($method, ["GET", "POST"], true)) {
  header("Allow: GET, POST");

  paymentReply(405, ["message" => "Method not allowed"]);
}

require_once __DIR__ . "/../config/database.php";

require_once __DIR__ . "/../includes/admin-functions.php";

require_once __DIR__ . "/../includes/payment-functions.php";

require_once __DIR__ . "/../includes/audit-events.php";

try {
  if ($method === "GET") {
    if (empty($_SESSION["payment_csrf"])) {
      $_SESSION["payment_csrf"] = bin2hex(random_bytes(32));
    }

    require_once __DIR__ . "/../includes/billing-functions.php";

    $sql = "SELECT r.reservation_id, r.total_amount, r.status, v.vehicle_name, CONCAT(u.first_name,' ',u.last_name) AS customer_name

                FROM reservations r JOIN vehicles v ON v.vehicle_id=r.vehicle_id

                JOIN customers c ON c.customer_id=r.customer_id JOIN users u ON u.user_id=c.user_id

                WHERE r.status IN ('Confirmed','For Release','Active','Returned') OR (r.status IN ('Cancelled','Rejected','No Show') AND EXISTS(SELECT 1 FROM rental_terminal_settlements s WHERE s.reservation_id=r.reservation_id))

                ORDER BY r.reservation_id DESC LIMIT 150";

    $items = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    foreach ($items as &$item) {
      $bill = driveease_billing_summary($pdo, (int) $item["reservation_id"]);

      $item = array_merge($item, $bill);
    }

    unset($item);

    paymentReply(200, ["csrf_token" => $_SESSION["payment_csrf"], "reservations" => $items]);
  }

  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";

  $expected = de_public_origin();

  if ($origin !== "" && $origin !== $expected) {
    paymentReply(403, ["message" => "Invalid origin"]);
  }

  $body = json_decode(file_get_contents("php://input"), true);

  if (!is_array($body)) {
    paymentReply(400, ["message" => "Invalid JSON request"]);
  }

  $token = (string) ($body["csrf_token"] ?? "");

  if (empty($_SESSION["payment_csrf"]) || !hash_equals($_SESSION["payment_csrf"], $token)) {
    paymentReply(403, ["message" => "Invalid security token"]);
  }

  $requestKey = (string) ($body["request_key"] ?? "");

  if (!preg_match('/^[a-zA-Z0-9-]{16,48}$/D', $requestKey)) {
    paymentReply(422, ["message" => "A valid payment request key is required"]);
  }

  $reservationId = filter_var($body["reservation_id"] ?? null, FILTER_VALIDATE_INT);

  $amountText = trim((string) ($body["amount"] ?? ""));

  $methodValue = (string) ($body["payment_method"] ?? "");

  $status = (string) ($body["status"] ?? "");

  $remarks = trim((string) ($body["remarks"] ?? ""));

  $date = trim((string) ($body["payment_date"] ?? ""));

  if (
    !$reservationId ||
    $reservationId < 1 ||
    !preg_match('/^\d+(?:\.\d{1,2})?$/', $amountText) ||
    (float) $amountText <= 0 ||
    !in_array($methodValue, ["Cash", "Card", "Other"], true) ||
    !in_array($status, ["Pending", "Paid", "Cancelled"], true) ||
    strlen($remarks) > 2000
  ) {
    paymentReply(422, [
      "message" => "Check the reservation, amount, payment method, status and remarks",
    ]);
  }

  if ($date !== "") {
    $dt = DateTimeImmutable::createFromFormat("!Y-m-d\TH:i", $date);

    if (!$dt || $dt->format("Y-m-d\TH:i") !== $date) {
      paymentReply(422, ["message" => "Invalid payment date"]);
    }
  }

  $pdo->beginTransaction();

  try {
    $id = driveease_save_payment(
      $pdo,
      [
        "reservation_id" => $reservationId,

        "amount" => $amountText,

        "payment_method" => $methodValue,

        "status" => $status,

        "payment_date" => $date,

        "remarks" => $remarks,

        "request_key" => "payment:" . (int) $_SESSION["user_id"] . ":" . $requestKey,
      ],
      admin_current_user_id(),
    );

    // The payment service records the audit and notification exactly once.

    $pdo->commit();
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }

    if ($e instanceof DomainException || $e instanceof InvalidArgumentException) {
      paymentReply(422, ["message" => $e->getMessage()]);
    }

    throw $e;
  }

  paymentReply(201, ["message" => "Payment recorded successfully", "payment_id" => $id]);
} catch (Throwable $e) {
  error_log("DriveEase payment API: " . $e->getMessage());

  paymentReply(500, ["message" => "Unable to process payment. Check the server error log."]);
}
