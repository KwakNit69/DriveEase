<?php

/** Manual refund ledger. JSON only. Never initiates a bank/card transfer. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function refundReply(int $status, array $data): void
{
  http_response_code($status);
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  refundReply(401, ["message" => "Sign in required"]);
}
$role = strtolower(trim(currentUserRole()));
if (!in_array($role, ["administrator", "staff"], true)) {
  refundReply(403, ["message" => "Access denied"]);
}
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
if (!in_array($method, ["GET", "POST"], true)) {
  header("Allow: GET, POST");
  refundReply(405, ["message" => "Method not allowed"]);
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/audit-events.php";
require_once __DIR__ . "/../includes/money.php";
require_once __DIR__ . "/../includes/driveease-enhancements.php";
try {
  if (empty($_SESSION["refund_csrf"])) {
    $_SESSION["refund_csrf"] = bin2hex(random_bytes(32));
  }
  if ($method === "GET") {
    $payments = $pdo
      ->query(
        "SELECT p.payment_id, p.reservation_id, p.amount, p.status, p.payment_method,
            COALESCE((SELECT SUM(f.amount) FROM payment_refunds f WHERE f.payment_id=p.payment_id AND f.status IN ('Pending','Completed')),0) AS allocated_refunds
            FROM payments p WHERE p.status='Paid' ORDER BY p.payment_id DESC LIMIT 200",
      )
      ->fetchAll(PDO::FETCH_ASSOC);
    $refunds = $pdo
      ->query(
        "SELECT f.refund_id, f.payment_id, f.amount, f.reason, f.status, f.reference_no,
            f.created_at, f.completed_at FROM payment_refunds f ORDER BY f.refund_id DESC LIMIT 200",
      )
      ->fetchAll(PDO::FETCH_ASSOC);
    refundReply(200, [
      "csrf_token" => $_SESSION["refund_csrf"],
      "payments" => $payments,
      "refunds" => $refunds,
      "can_complete" => $role === "administrator",
    ]);
  }
  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
  $scheme = !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off" ? "https" : "http";
  if ($origin !== "" && $origin !== de_public_origin()) {
    refundReply(403, ["message" => "Invalid origin"]);
  }
  $body = json_decode(file_get_contents("php://input"), true);
  if (!is_array($body)) {
    refundReply(400, ["message" => "Invalid JSON"]);
  }
  if (!hash_equals($_SESSION["refund_csrf"], (string) ($body["csrf_token"] ?? ""))) {
    refundReply(403, ["message" => "Invalid security token"]);
  }
  $action = (string) ($body["action"] ?? "create");
  if (!in_array($action, ["create", "complete", "cancel"], true)) {
    refundReply(422, ["message" => "Invalid action"]);
  }
  if ($action === "complete" && $role !== "administrator") {
    refundReply(403, ["message" => "Administrator approval required"]);
  }
  $pdo->beginTransaction();
  try {
    if ($action === "create") {
      $id = filter_var($body["payment_id"] ?? null, FILTER_VALIDATE_INT);
      $amount = (string) ($body["amount"] ?? "");
      $reason = trim((string) ($body["reason"] ?? ""));
      if (
        !$id ||
        $id < 1 ||
        !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $amount) ||
        (float) $amount <= 0 ||
        strlen($reason) < 5 ||
        strlen($reason) > 500
      ) {
        refundReplyError(
          422,
          "Enter a paid payment, positive amount, and reason (5–500 characters)",
        );
      }
      // Lock the payment row so competing refund requests cannot both spend the same balance.
      $parent = $pdo->prepare("SELECT reservation_id FROM payments WHERE payment_id=?");
      $parent->execute([$id]);
      $reservationId = (int) $parent->fetchColumn();
      $parent = $pdo->prepare("SELECT status FROM reservations WHERE reservation_id=? FOR UPDATE");
      $parent->execute([$reservationId]);
      if ($parent->fetchColumn() === "Completed") {
        refundReplyError(422, "Completed rentals require a separate financial adjustment workflow");
      }
      $stmt = $pdo->prepare(
        "SELECT payment_id, amount, status FROM payments WHERE payment_id=? FOR UPDATE",
      );
      $stmt->execute([$id]);
      $payment = $stmt->fetch(PDO::FETCH_ASSOC);
      if (!$payment || $payment["status"] !== "Paid") {
        refundReplyError(422, "Payment is not eligible for a refund");
      }
      $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount),0) FROM payment_refunds WHERE payment_id=? AND status IN ('Pending','Completed')",
      );
      $stmt->execute([$id]);
      $allocated = de_cents((string) $stmt->fetchColumn());
      if (de_cents($amount) > de_cents($payment["amount"]) - $allocated) {
        refundReplyError(422, "Refund exceeds remaining refundable amount");
      }
      $stmt = $pdo->prepare(
        "INSERT INTO payment_refunds (payment_id,amount,reason,status,created_by) VALUES (?,?,?,'Pending',?)",
      );
      $stmt->execute([$id, $amount, $reason, (int) ($_SESSION["user_id"] ?? 0)]);
      $createdRefundId = (int) $pdo->lastInsertId();
      driveease_audit(
        $pdo,
        (int) $_SESSION["user_id"],
        "refund.requested",
        "refund",
        (int) $pdo->lastInsertId(),
        "Refund request created for payment #" . (int) $id,
      );
      $message = "Refund request recorded; no money has been sent";
    } else {
      $id = filter_var($body["refund_id"] ?? null, FILTER_VALIDATE_INT);
      if (!$id || $id < 1) {
        refundReplyError(422, "Select a valid refund");
      }
      $parent = $pdo->prepare(
        "SELECT p.reservation_id FROM payment_refunds f JOIN payments p ON p.payment_id=f.payment_id WHERE f.refund_id=?",
      );
      $parent->execute([$id]);
      $reservationId = (int) $parent->fetchColumn();
      $parent = $pdo->prepare("SELECT status FROM reservations WHERE reservation_id=? FOR UPDATE");
      $parent->execute([$reservationId]);
      if ($action === "complete" && $parent->fetchColumn() === "Completed") {
        refundReplyError(422, "Completed rentals require a separate financial adjustment workflow");
      }
      $stmt = $pdo->prepare(
        "SELECT f.refund_id,f.status,f.payment_id FROM payment_refunds f WHERE f.refund_id=? FOR UPDATE",
      );
      $stmt->execute([$id]);
      $refund = $stmt->fetch(PDO::FETCH_ASSOC);
      if (!$refund || $refund["status"] !== "Pending") {
        refundReplyError(422, "Only pending refunds can be changed");
      }
      if ($action === "complete") {
        $reference = trim((string) ($body["reference_no"] ?? ""));
        if (strlen($reference) < 3 || strlen($reference) > 100) {
          refundReplyError(422, "Provide an external refund reference (3–100 characters)");
        }
        $stmt = $pdo->prepare(
          "UPDATE payment_refunds SET status='Completed',reference_no=?,completed_by=?,completed_at=NOW() WHERE refund_id=?",
        );
        $stmt->execute([$reference, (int) ($_SESSION["user_id"] ?? 0), $id]);
        $message = "Manual refund marked completed (external transfer must be verified separately)";
      } else {
        $stmt = $pdo->prepare("UPDATE payment_refunds SET status='Cancelled' WHERE refund_id=?");
        $stmt->execute([$id]);
        $message = "Refund request cancelled";
      }
    }
    if ($action !== "create") {
      driveease_audit(
        $pdo,
        (int) $_SESSION["user_id"],
        $action === "complete" ? "refund.completed" : "refund.cancelled",
        "refund",
        (int) $id,
        "Refund request " . ($action === "complete" ? "completed" : "cancelled"),
      );
    }
    $q = $pdo->prepare(
      "SELECT c.user_id FROM reservations r JOIN customers c ON c.customer_id=r.customer_id WHERE r.reservation_id=?",
    );
    $q->execute([$reservationId]);
    $owner = (int) $q->fetchColumn();
    if ($owner) {
      de_notify(
        $pdo,
        $owner,
        "Refund updated",
        "Reservation #" . $reservationId . ": " . $message,
        "Reservation",
        $reservationId,
      );
    }
    $pdo->commit();
    refundReply(200, ["message" => $message]);
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
} catch (DomainException $e) {
  refundReply(422, ["message" => $e->getMessage()]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("DriveEase refunds: " . $e->getMessage());
  refundReply(500, [
    "message" => "Refund operation failed. Import the refund migration and check PHP error logs.",
  ]);
}
function refundReplyError(int $status, string $message): never
{
  throw new DomainException($message, $status);
}
