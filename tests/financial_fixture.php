<?php
if (
  PHP_SAPI !== "cli" ||
  !str_starts_with((string) getenv("DRIVEEASE_DB_NAME"), "driveease_test_")
) {
  exit(1);
}
require_once __DIR__ . "/../backend/includes/connection.php";
require_once __DIR__ . "/../backend/includes/payment-functions.php";
$pdo = de_db();
$uid = (int) $argv[1];
$vehicle = (int) $argv[2];
$staff = (int) $argv[3];
$q = $pdo->prepare("SELECT customer_id FROM customers WHERE user_id=?");
$q->execute([$uid]);
$cid = $q->fetchColumn();
if (!$cid) {
  throw new RuntimeException("Fixture customer missing");
}
$pdo->beginTransaction();
$pdo
  ->prepare(
    "INSERT INTO reservations(customer_id,vehicle_id,pickup_date,dropoff_date,total_amount,daily_rate_snapshot,status) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 DAY),DATE_ADD(NOW(),INTERVAL 31 DAY),'1000.00','1000.00','Confirmed')",
  )
  ->execute([$cid, $vehicle]);
$rid = (int) $pdo->lastInsertId();
$pid = driveease_save_payment(
  $pdo,
  [
    "reservation_id" => $rid,
    "amount" => "1000.00",
    "status" => "Paid",
    "payment_method" => "Cash",
    "request_key" => "refund-fixture-" . bin2hex(random_bytes(10)),
  ],
  $staff,
);
$pdo->commit();
echo json_encode(["reservation_id" => $rid, "payment_id" => $pid]);
