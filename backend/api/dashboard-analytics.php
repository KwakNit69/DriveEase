<?php

/** Read-only, role-aware data for the DriveEase dashboard. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
  http_response_code(405);
  header("Allow: GET");
  echo json_encode(["message" => "Method not allowed"]);
  exit();
}
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) {
  http_response_code(401);
  echo json_encode(["message" => "Sign in required"]);
  exit();
}
$role = strtolower(trim(currentUserRole()));
if (!in_array($role, ["administrator", "staff", "customer"], true)) {
  http_response_code(403);
  echo json_encode(["message" => "Forbidden"]);
  exit();
}
require_once __DIR__ . "/../config/database.php";
function daRows(PDO $pdo, string $sql, array $params = []): array
{
  $s = $pdo->prepare($sql);
  $s->execute($params);
  return $s->fetchAll(PDO::FETCH_ASSOC);
}
function daValue(PDO $pdo, string $sql, array $params = []): float
{
  $s = $pdo->prepare($sql);
  $s->execute($params);
  return (float) $s->fetchColumn();
}
function daReturn(array $data): void
{
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
try {
  $year = filter_var($_GET["year"] ?? date("Y"), FILTER_VALIDATE_INT, [
    "options" => ["min_range" => 2020, "max_range" => 2100],
  ]);
  if ($year === false) {
    http_response_code(422);
    daReturn(["message" => "Choose a valid reporting year."]);
  }
  $start = sprintf("%04d-01-01 00:00:00", $year);
  $end = sprintf("%04d-01-01 00:00:00", $year + 1);
  $cid = null;
  if ($role === "customer") {
    $customer = daRows($pdo, "SELECT customer_id FROM customers WHERE user_id=? LIMIT 1", [
      (int) ($_SESSION["user_id"] ?? 0),
    ]);
    if (!$customer) {
      http_response_code(403);
      daReturn(["message" => "Customer profile not found."]);
    }
    $cid = (int) $customer[0]["customer_id"];
  }
  $owned = $cid !== null ? " AND r.customer_id=?" : "";
  $scope = $cid !== null ? [$cid] : [];
  $totals = daRows(
    $pdo,
    "SELECT r.status, COUNT(*) AS count FROM reservations r WHERE 1=1" .
      $owned .
      " GROUP BY r.status",
    $scope,
  );
  $status = [];
  foreach (
    [
      "Pending",
      "Confirmed",
      "For Release",
      "Active",
      "Returned",
      "Completed",
      "Cancelled",
      "Rejected",
      "No Show",
    ]
    as $s
  ) {
    $status[$s] = 0;
  }
  foreach ($totals as $r) {
    $status[$r["status"]] = (int) $r["count"];
  }
  $bookings = daRows(
    $pdo,
    "SELECT MONTH(r.created_at) AS month_no,COUNT(*) AS count FROM reservations r WHERE r.created_at>=? AND r.created_at<?" .
      $owned .
      " GROUP BY MONTH(r.created_at)",
    array_merge([$start, $end], $scope),
  );
  $monthBookings = array_fill(0, 12, 0);
  foreach ($bookings as $r) {
    $monthBookings[(int) $r["month_no"] - 1] = (int) $r["count"];
  }
  // Rankings are based on non-cancelled reservations created during the selected year.
  // A customer sees only their own rented vehicles, never other customers' activity.
  $mostRented = daRows(
    $pdo,
    "SELECT v.vehicle_id,v.vehicle_name,COUNT(*) AS rental_count FROM reservations r JOIN vehicles v ON v.vehicle_id=r.vehicle_id WHERE r.status NOT IN ('Cancelled','Rejected','No Show') AND r.created_at>=? AND r.created_at<?" .
      $owned .
      " GROUP BY v.vehicle_id,v.vehicle_name ORDER BY rental_count DESC,v.vehicle_name ASC LIMIT 5",
    array_merge([$start, $end], $scope),
  );
  $result = [
    "role" => $role,
    "year" => $year,
    "bookings" => $monthBookings,
    "statuses" => $status,
    "most_rented" => $mostRented,
    "totals" => ["reservations" => array_sum($status)],
  ];
  if ($role === "customer") {
    $result["totals"]["upcoming"] = (int) daValue(
      $pdo,
      "SELECT COUNT(*) FROM reservations WHERE customer_id=? AND pickup_date>=NOW() AND status IN ('Pending','Confirmed','For Release')",
      [$cid],
    );
    $result["totals"]["completed"] = $status["Completed"];
    $result["recent"] = daRows(
      $pdo,
      "SELECT r.reservation_id,r.status,r.pickup_date,v.vehicle_name FROM reservations r JOIN vehicles v ON v.vehicle_id=r.vehicle_id WHERE r.customer_id=? ORDER BY r.created_at DESC LIMIT 5",
      [$cid],
    );
  } else {
    $result["totals"]["vehicles"] = (int) daValue($pdo, "SELECT COUNT(*) FROM vehicles");
    $result["totals"]["customers"] = (int) daValue($pdo, "SELECT COUNT(*) FROM customers");
    $result["totals"]["active"] = $status["Active"];
    $result["fleet"] = daRows(
      $pdo,
      "SELECT status, COUNT(*) AS count FROM vehicles GROUP BY status",
    );
    $result["recent"] = daRows(
      $pdo,
      "SELECT r.reservation_id,r.status,r.pickup_date,v.vehicle_name FROM reservations r JOIN vehicles v ON v.vehicle_id=r.vehicle_id ORDER BY r.created_at DESC LIMIT 5",
    );
    // Financial data is administrator-only. Revenue and refunds are cash flows, not accounting profit.
    if ($role === "administrator") {
      $paid = daRows(
        $pdo,
        "SELECT MONTH(payment_date) AS month_no,SUM(amount) AS amount FROM payments WHERE status='Paid' AND payment_date>=? AND payment_date<? GROUP BY MONTH(payment_date)",
        [$start, $end],
      );
      $refunds = daRows(
        $pdo,
        "SELECT MONTH(completed_at) AS month_no,SUM(amount) AS amount FROM payment_refunds WHERE status='Completed' AND completed_at>=? AND completed_at<? GROUP BY MONTH(completed_at)",
        [$start, $end],
      );
      $p = array_fill(0, 12, 0.0);
      $f = array_fill(0, 12, 0.0);
      foreach ($paid as $r) {
        $p[(int) $r["month_no"] - 1] = (float) $r["amount"];
      }
      foreach ($refunds as $r) {
        $f[(int) $r["month_no"] - 1] = (float) $r["amount"];
      }
      $result["payments"] = $p;
      $result["refunds"] = $f;
      $result["totals"]["gross_paid"] = round(array_sum($p), 2);
      $result["totals"]["refunded"] = round(array_sum($f), 2);
      $result["totals"]["net_cash"] = round(array_sum($p) - array_sum($f), 2);
    }
  }
  daReturn($result);
} catch (Throwable $e) {
  error_log("DriveEase dashboard analytics: " . $e->getMessage());
  http_response_code(500);
  daReturn(["message" => "Dashboard data unavailable. Check database tables and PHP error log."]);
}
