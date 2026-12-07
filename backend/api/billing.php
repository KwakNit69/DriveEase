<?php

/** One-reservation billing breakdown, scoped to its owner or authorized staff. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function billing_reply(int $status, array $response): void
{
  http_response_code($status);
  echo json_encode($response, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  billing_reply(401, ["message" => "Sign in required"]);
}
if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "GET") {
  header("Allow: GET");
  billing_reply(405, ["message" => "Method not allowed"]);
}
$role = strtolower(trim(currentUserRole()));
if (!in_array($role, ["customer", "staff", "administrator"], true)) {
  billing_reply(403, ["message" => "Access denied"]);
}
$id = filter_var($_GET["reservation_id"] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
  billing_reply(422, ["message" => "Select a reservation"]);
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/billing-functions.php";
try {
  $q = $pdo->prepare(
    "SELECT r.reservation_id,r.status,c.user_id AS owner_user_id FROM reservations r JOIN customers c ON c.customer_id=r.customer_id WHERE r.reservation_id=?",
  );
  $q->execute([$id]);
  $r = $q->fetch(PDO::FETCH_ASSOC);
  if (!$r) {
    billing_reply(404, ["message" => "Reservation not found"]);
  }
  if ($role === "customer" && (int) $r["owner_user_id"] !== (int) $_SESSION["user_id"]) {
    billing_reply(403, ["message" => "Access denied"]);
  }
  $bill = driveease_billing_summary($pdo, $id);
  $q = $pdo->prepare(
    "SELECT payment_id,amount,payment_date,status,payment_method,reference_no FROM payments WHERE reservation_id=? ORDER BY payment_date DESC,payment_id DESC LIMIT 100",
  );
  $q->execute([$id]);
  $payments = $q->fetchAll(PDO::FETCH_ASSOC);
  $q = $pdo->prepare(
    "SELECT f.refund_id,f.amount,f.status,f.completed_at,f.reference_no FROM payment_refunds f JOIN payments p ON p.payment_id=f.payment_id WHERE p.reservation_id=? ORDER BY f.refund_id DESC LIMIT 100",
  );
  $q->execute([$id]);
  $refunds = $q->fetchAll(PDO::FETCH_ASSOC);
  $q = $pdo->prepare(
    "SELECT assessment_id,total_charge,status,notes,decided_at FROM rental_return_assessments WHERE reservation_id=? ORDER BY assessment_id DESC LIMIT 100",
  );
  $q->execute([$id]);
  $assessments = $q->fetchAll(PDO::FETCH_ASSOC);
  billing_reply(200, [
    "reservation_id" => (int) $id,
    "reservation_status" => $r["status"],
    "summary" => $bill,
    "payments" => $payments,
    "refunds" => $refunds,
    "assessments" => $assessments,
  ]);
} catch (Throwable $e) {
  error_log("DriveEase billing: " . $e->getMessage());
  billing_reply(500, [
    "message" =>
      "Unable to load billing. Make sure the refund and return-assessment migrations are installed.",
  ]);
}
