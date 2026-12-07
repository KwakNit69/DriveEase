<?php
require_once __DIR__ . "/admin-functions.php";
require_once __DIR__ . "/rental-lifecycle.php";
require_once __DIR__ . "/billing-functions.php";
require_once __DIR__ . "/reservation-functions.php";
function driveease_payment_columns(PDO $pdo): array
{
  return array_fill_keys(
    $pdo->query("SHOW COLUMNS FROM payments")->fetchAll(PDO::FETCH_COLUMN),
    true,
  );
}
function driveease_ensure_payments_table(PDO $pdo): void
{
  if (!admin_table_exists($pdo, "payments")) {
    throw new RuntimeException("Payments schema is missing. Run migrations.");
  }
}
function driveease_get_payment_summary(PDO $pdo, int $id): array
{
  $b = driveease_billing_summary($pdo, $id);
  return [
    "total_amount" => $b["total_due"],
    "paid_amount" => $b["net_paid"],
    "balance" => $b["balance"],
  ];
}
function driveease_save_payment(PDO $pdo, array $payment, int $receivedBy): int
{
  if (!$pdo->inTransaction()) {
    throw new LogicException("Payment must be recorded in a transaction");
  }
  if (
    !in_array(
      strtolower(de_actor($pdo, $receivedBy)["role_name"]),
      ["staff", "administrator"],
      true,
    )
  ) {
    throw new DomainException("Staff access required");
  }
  $id = (int) ($payment["reservation_id"] ?? 0);
  $amount = de_cents((string) ($payment["amount"] ?? ""));
  $method = (string) ($payment["payment_method"] ?? "");
  $status = (string) ($payment["status"] ?? "");
  $key = $payment["request_key"] ?? null;
  if (
    $amount <= 0 ||
    !in_array($method, ["Cash", "Card", "Other"], true) ||
    !in_array($status, ["Pending", "Paid", "Cancelled"], true)
  ) {
    throw new DomainException("Invalid payment details");
  }
  $q = $pdo->prepare("SELECT status FROM reservations WHERE reservation_id=? FOR UPDATE");
  $q->execute([$id]);
  $reservationStatus = $q->fetchColumn();
  if ($key) {
    $q = $pdo->prepare("SELECT * FROM payments WHERE request_key=? FOR UPDATE");
    $q->execute([$key]);
    $prior = $q->fetch();
    if ($prior) {
      if (
        (int) $prior["reservation_id"] !== $id ||
        de_cents($prior["amount"]) !== $amount ||
        $prior["payment_method"] !== $method ||
        $prior["status"] !== $status
      ) {
        throw new DomainException("Payment request key already used with different details");
      }
      return (int) $prior["payment_id"];
    }
  }
  $bill = driveease_billing_summary($pdo, $id);
  $terminal = in_array($reservationStatus, ["Cancelled", "Rejected", "No Show"], true);
  if (
    !in_array($reservationStatus, ["Confirmed", "For Release", "Active", "Returned"], true) &&
    !($terminal && !$bill["settlement_review_required"])
  ) {
    throw new DomainException(
      "Payments require an approved rental or an administrator-decided terminal settlement",
    );
  }
  $bill = driveease_billing_summary($pdo, $id);
  if ($amount > de_cents($bill["balance"])) {
    throw new DomainException("Payment exceeds the outstanding balance");
  }
  $date = trim((string) ($payment["payment_date"] ?? ""));
  if ($date !== "") {
    $parsed = driveease_parse_datetime_local($date);
    if (!$parsed || $parsed->getTimestamp() > time() + 60) {
      throw new DomainException("Invalid or future payment date");
    }
    $date = $parsed->format("Y-m-d H:i:s");
  }
  $pdo
    ->prepare(
      "INSERT INTO payments(reservation_id,payment_method,amount,payment_date,received_by,status,remarks,request_key) VALUES(?,?,?,?,?,?,?,?)",
    )
    ->execute([
      $id,
      $method,
      de_decimal($amount),
      $date ?: date("Y-m-d H:i:s"),
      $receivedBy,
      $status,
      trim((string) ($payment["remarks"] ?? "")) ?: null,
      $key,
    ]);
  $pid = (int) $pdo->lastInsertId();
  $ref = "CTR-" . date("Y") . "-" . str_pad((string) $pid, 7, "0", STR_PAD_LEFT);
  $pdo->prepare("UPDATE payments SET reference_no=? WHERE payment_id=?")->execute([$ref, $pid]);
  driveease_audit(
    $pdo,
    $receivedBy,
    "payment.recorded",
    "payment",
    $pid,
    "Counter payment " . $ref . " recorded as " . $status . " for reservation #" . $id,
  );
  $q = $pdo->prepare(
    "SELECT c.user_id FROM reservations r JOIN customers c ON c.customer_id=r.customer_id WHERE r.reservation_id=?",
  );
  $q->execute([$id]);
  $owner = (int) $q->fetchColumn();
  de_notify(
    $pdo,
    $owner,
    "Counter payment recorded",
    "Payment " .
      $ref .
      " for reservation #" .
      $id .
      ": PHP " .
      de_decimal($amount) .
      " (" .
      $status .
      ").",
    "Payment",
    $pid,
    "payment:" . $pid,
  );
  return $pid;
}
// Compatibility methods intentionally never change reservation state.
function driveease_sync_reservation_payment_status(PDO $pdo, int $id): void
{
  driveease_billing_summary($pdo, $id);
}
function driveease_mark_reservation_paid(PDO $pdo, int $id): void
{
  driveease_sync_reservation_payment_status($pdo, $id);
}
