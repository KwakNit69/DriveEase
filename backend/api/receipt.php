<?php

/** Read-only receipt data; no payment mutation. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, private");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function receiptReply(int $status, array $data): never
{
  http_response_code($status);
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  receiptReply(401, ["message" => "Sign in required"]);
}
if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "GET") {
  receiptReply(405, ["message" => "Method not allowed"]);
}
$id = filter_var($_GET["payment_id"] ?? 0, FILTER_VALIDATE_INT);
if (!$id) {
  receiptReply(422, ["message" => "Choose a payment"]);
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/billing-functions.php";
try {
  $q = $pdo->prepare("SELECT p.payment_id,p.reference_no,p.amount,p.payment_date,p.payment_method,p.status,p.reservation_id,c.user_id AS 
    owner_id,CONCAT(u.first_name,' ',u.last_name) AS customer_name,v.vehicle_name,v.plate_number FROM payments p JOIN reservations r ON 
    r.reservation_id=p.reservation_id JOIN customers c ON c.customer_id=r.customer_id JOIN users u ON u.user_id=c.user_id JOIN vehicles v 
    ON v.vehicle_id=r.vehicle_id WHERE p.payment_id=?");

  $q->execute([$id]);
  $payment = $q->fetch();
  if (!$payment) {
    receiptReply(404, ["message" => "Payment not found"]);
  }
  $role = strtolower(currentUserRole());
  if (
    !in_array($role, ["administrator", "staff"], true) &&
    !($role === "customer" && (int) $payment["owner_id"] === (int) $_SESSION["user_id"])
  ) {
    receiptReply(403, ["message" => "Access denied"]);
  }
  if ($payment["status"] !== "Paid") {
    receiptReply(422, ["message" => "Only recorded paid transactions have receipts"]);
  }
  unset($payment["owner_id"]);
  $company =
    $pdo
      ->query("SELECT setting_value FROM system_settings WHERE setting_key='company_name'")
      ->fetchColumn() ?:
    "DriveEase";
  receiptReply(200, [
    "company" => $company,
    "payment" => $payment,
    "current_bill" => driveease_billing_summary($pdo, (int) $payment["reservation_id"]),
    "notice" =>
      "Counter payment acknowledgment. This is not a tax invoice. Current balance may reflect later transactions.",
  ]);
} catch (Throwable $e) {
  error_log("DriveEase receipt: " . $e->getMessage());
  receiptReply(500, ["message" => "Receipt unavailable"]);
}
