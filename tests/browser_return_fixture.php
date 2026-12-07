<?php
/** Component regression fixture only; the main browser journey uses normal forms. */
if (
  PHP_SAPI !== "cli" ||
  !str_starts_with((string) getenv("DRIVEEASE_DB_NAME"), "driveease_test_audit_")
) {
  exit(1);
}
require_once __DIR__ . "/../backend/includes/connection.php";
require_once __DIR__ . "/../backend/includes/storage.php";
$pdo = de_db();
$q = $pdo->prepare(
  "SELECT c.customer_id FROM customers c JOIN users u ON u.user_id=c.user_id WHERE u.email='browser-customer-audit@example.invalid'",
);
$q->execute();
$cid = $q->fetchColumn();
if (!$cid) {
  throw new RuntimeException("Synthetic browser customer not found");
}
$category = $pdo->query("SELECT category_id FROM vehicle_categories LIMIT 1")->fetchColumn();
$pdo->beginTransaction();
$pdo
  ->prepare(
    "INSERT INTO vehicles(category_id,plate_number,vehicle_name,daily_rate,status) VALUES(?,?,'Inspection handoff fixture','1000.00','Maintenance')",
  )
  ->execute([$category, "HANDOFF-" . bin2hex(random_bytes(5))]);
$vid = (int) $pdo->lastInsertId();
$pdo
  ->prepare(
    "INSERT INTO reservations(customer_id,vehicle_id,pickup_date,dropoff_date,total_amount,daily_rate_snapshot,status,released_at,returned_at) VALUES(?,?,DATE_SUB(NOW(),INTERVAL 1 HOUR),DATE_ADD(NOW(),INTERVAL 23 HOUR),'1000.00','1000.00','Returned',DATE_SUB(NOW(),INTERVAL 1 HOUR),NOW())",
  )
  ->execute([$cid, $vid]);
$rid = (int) $pdo->lastInsertId();
$dir = de_storage_root() . "/inspection-photos";
if (!is_dir($dir)) {
  mkdir($dir, 0700, true);
}
$file = "handoff-" . bin2hex(random_bytes(6)) . ".png";
copy(__DIR__ . "/.runtime/audit-document.png", $dir . "/" . $file);
$pdo
  ->prepare(
    "INSERT INTO rental_inspections(reservation_id,vehicle_id,inspection_type,mileage_km,fuel_level,condition_rating,photo_file,photo_mime,inspected_by) VALUES(?,?,'Checkout',100,'Full','Good',?,'image/png',2)",
  )
  ->execute([$rid, $vid, $file]);
$pdo->commit();
echo json_encode(["reservation_id" => $rid]);
