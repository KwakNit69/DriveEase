<?php

/** Read-only, staff-scoped customer details and fleet availability. */

declare(strict_types=1);
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, private");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function insightOut(int $status, array $payload): never
{
  http_response_code($status);
  echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (($_SERVER["REQUEST_METHOD"] ?? "") !== "GET") {
  header("Allow: GET");
  insightOut(405, ["message" => "Method not allowed"]);
}
if (!isLoggedIn()) {
  insightOut(401, ["message" => "Sign in required"]);
}
if (!in_array(strtolower(currentUserRole()), ["administrator", "staff"], true)) {
  insightOut(403, ["message" => "Staff access required"]);
}
require_once __DIR__ . "/../config/database.php";
try {
  $type = (string) ($_GET["type"] ?? "");
  if ($type === "customer") {
    $id = filter_var($_GET["customer_id"] ?? null, FILTER_VALIDATE_INT, [
      "options" => ["min_range" => 1],
    ]);
    if (!$id) {
      insightOut(422, ["message" => "Select a valid customer"]);
    }
    $q = $pdo->prepare(
      "SELECT c.customer_id,c.status,u.first_name,u.last_name,u.email,u.phone,u.status AS account_status FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.customer_id=? LIMIT 1",
    );
    $q->execute([$id]);
    $customer = $q->fetch(PDO::FETCH_ASSOC);
    if (!$customer) {
      insightOut(404, ["message" => "Customer not found"]);
    }
    $q = $pdo->prepare(
      "SELECT r.reservation_id,r.status,r.pickup_date,r.dropoff_date,r.total_amount,v.vehicle_name FROM reservations r JOIN vehicles v ON v.vehicle_id=r.vehicle_id WHERE r.customer_id=? ORDER BY r.reservation_id DESC LIMIT 40",
    );
    $q->execute([$id]);
    $reservations = $q->fetchAll(PDO::FETCH_ASSOC);
    $q = $pdo->prepare(
      "SELECT document_id,document_type,status,created_at FROM documents WHERE customer_id=? ORDER BY document_id DESC LIMIT 40",
    );
    $q->execute([$id]);
    $documents = $q->fetchAll(PDO::FETCH_ASSOC);
    $q = $pdo->prepare(
      "SELECT COUNT(*) FROM reservations WHERE customer_id=? AND status NOT IN ('Cancelled','Rejected')",
    );
    $q->execute([$id]);
    insightOut(200, [
      "customer" => $customer,
      "reservations" => $reservations,
      "documents" => $documents,
      "reservation_count" => (int) $q->fetchColumn(),
    ]);
  }
  if ($type === "fleet") {
    $q = $pdo->query(
      "SELECT v.vehicle_id,v.vehicle_name,v.plate_number,v.status,v.daily_rate, (SELECT COUNT(*) FROM maintenance m WHERE m.vehicle_id=v.vehicle_id AND m.status IN ('Pending','In Progress')) AS open_maintenance, (SELECT COUNT(*) FROM reservations r WHERE r.vehicle_id=v.vehicle_id AND r.status IN ('Confirmed','For Release','Active') AND r.pickup_date<=NOW() AND r.dropoff_date>=NOW()) AS current_reservations FROM vehicles v ORDER BY v.vehicle_name LIMIT 300",
    );
    $items = $q->fetchAll(PDO::FETCH_ASSOC);
    foreach ($items as &$v) {
      $v["availability_note"] =
        (int) $v["open_maintenance"] > 0
          ? "Maintenance scheduled or in progress"
          : ((int) $v["current_reservations"] > 0
            ? "Reserved for the current period"
            : ($v["status"] === "Available"
              ? "Available at present"
              : "Vehicle status: " . $v["status"]));
    }
    unset($v);
    insightOut(200, [
      "items" => $items,
      "note" =>
        "Current overview only. Date-specific bookings must use the reservation availability check.",
    ]);
  }
  insightOut(404, ["message" => "Unknown insights request"]);
} catch (Throwable $e) {
  error_log("DriveEase operational insights: " . $e->getMessage());
  insightOut(500, ["message" => "Could not load details. Review the PHP error log."]);
}
