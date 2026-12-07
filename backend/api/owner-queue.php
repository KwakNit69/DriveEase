<?php

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/../includes/auth.php";

if (!isLoggedIn()) {
  http_response_code(401);
  exit(json_encode(["message" => "Sign in required"]));
}

if (!in_array(strtolower(currentUserRole()), ["administrator", "staff"], true)) {
  http_response_code(403);
  exit(json_encode(["message" => "Staff access required"]));
}

if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "GET") {
  http_response_code(405);
  exit(json_encode(["message" => "Method not allowed"]));
}

require_once __DIR__ . "/../config/database.php";

try {
  $sql = "SELECT

 (SELECT COUNT(*) FROM reservations WHERE status IN ('Confirmed','For Release') AND DATE(pickup_date)=CURDATE()) AS pickups_today,

 (SELECT COUNT(*) FROM reservations WHERE status='Active' AND DATE(dropoff_date)=CURDATE()) AS returns_today,

 (SELECT COUNT(*) FROM reservations WHERE status='Active' AND dropoff_date<NOW()) AS overdue,

 (SELECT COUNT(*) FROM reservations WHERE status='Pending') AS booking_decisions,

 (SELECT COUNT(*) FROM reservations r WHERE r.status IN ('Cancelled','Rejected','No Show') AND NOT EXISTS(SELECT 1 FROM rental_terminal_settlements s WHERE s.reservation_id=r.reservation_id)) AS financial_reviews,
 (SELECT COUNT(*) FROM documents WHERE status='Pending') AS document_decisions,

 (SELECT COUNT(*) FROM rental_extensions WHERE status='Pending') AS extension_decisions,

 (SELECT COUNT(*) FROM rental_return_assessments WHERE status='Proposed') AS assessment_decisions,

 (SELECT COUNT(*) FROM maintenance WHERE status IN ('Pending','In Progress') AND schedule_date<=CURDATE()) AS maintenance_due,

 (SELECT COUNT(*) FROM reservations r WHERE r.status IN ('Confirmed','For Release','Active','Returned') AND r.total_amount+COALESCE((SELECT SUM(total_charge) FROM rental_return_assessments a WHERE a.reservation_id=r.reservation_id AND a.status='Approved'),0)>COALESCE((SELECT SUM(amount) FROM payments p WHERE p.reservation_id=r.reservation_id AND p.status='Paid'),0)-COALESCE((SELECT SUM(f.amount) FROM payment_refunds f JOIN payments p ON p.payment_id=f.payment_id WHERE p.reservation_id=r.reservation_id AND f.status='Completed'),0)+COALESCE((SELECT SUM(e.amount) FROM security_deposit_entries e WHERE e.reservation_id=r.reservation_id AND e.entry_type='Applied'),0)) AS unpaid_rentals";

  require_once __DIR__ . "/../includes/storage.php";

  $path = de_storage_root() . "/backups/automated/latest.json";
  $backup = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

  $failurePath = de_storage_root() . "/backups/automated/latest-failure.json";
  $failure = is_file($failurePath)
    ? json_decode((string) file_get_contents($failurePath), true)
    : null;
  $backupFailed =
    $failure &&
    (!$backup ||
      (strtotime($failure["at"] ?? "") > strtotime($backup["created_at"] ?? "") ||
        (strtotime($failure["at"] ?? "") === strtotime($backup["created_at"] ?? "") &&
          empty($backup["restore_verified"]))));

  echo json_encode([
    "backup_failed" => (bool) $backupFailed,
    "counts" => $pdo->query($sql)->fetch(),
    "backup" => $backup
      ? [
        "created_at" => $backup["created_at"] ?? null,
        "restore_verified" => $backup["restore_verified"] ?? false,
        "bundle_verified" => $backup["bundle_verified"] ?? false,
        "external_copy_at" => $backup["external_copy_at"] ?? null,
        "verified_at" => $backup["verified_at"] ?? null,
      ]
      : null,
  ]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(["message" => "Daily queue unavailable"]);
}
