<?php

/** DriveEase date-filtered admin reports. Read-only JSON; no markup. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function reportReply(int $code, array $value): void
{
  http_response_code($code);
  echo json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  reportReply(401, ["message" => "Sign in required"]);
}
if (strcasecmp(currentUserRole(), "Administrator") !== 0) {
  reportReply(403, ["message" => "Administrator access required"]);
}
if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "GET") {
  header("Allow: GET");
  reportReply(405, ["message" => "Method not allowed"]);
}
require_once __DIR__ . "/../config/database.php";
$report = (string) ($_GET["report"] ?? "overview");
$allowed = ["overview", "revenue", "reservations", "fleet", "maintenance", "customers"];
if (!in_array($report, $allowed, true)) {
  reportReply(422, ["message" => "Unknown report"]);
}
$from = (string) ($_GET["from"] ?? date("Y-m-01"));
$to = (string) ($_GET["to"] ?? date("Y-m-d"));
function validDate(string $d): bool
{
  $v = DateTimeImmutable::createFromFormat("!Y-m-d", $d);
  return $v !== false && $v->format("Y-m-d") === $d;
}
if (!validDate($from) || !validDate($to) || $from > $to) {
  reportReply(422, ["message" => "Provide a valid date range"]);
}
require_once __DIR__ . "/../includes/money.php";
$page = filter_var($_GET["page"] ?? 1, FILTER_VALIDATE_INT, [
  "options" => ["min_range" => 1, "max_range" => 100000],
]);
$size = filter_var($_GET["page_size"] ?? 100, FILTER_VALIDATE_INT, [
  "options" => ["min_range" => 1, "max_range" => 500],
]);
if (
  !$page ||
  !$size ||
  new DateTimeImmutable($to) > (new DateTimeImmutable($from))->modify("+5 years")
) {
  reportReply(422, ["message" => "Use a valid page and a report range of at most five years"]);
}
try {
  $query = static function (string $sql, array $args = []) use ($pdo): array {
    $q = $pdo->prepare($sql);
    $q->execute($args);
    return $q->fetchAll(PDO::FETCH_ASSOC);
  };
  $one = static fn(string $sql, array $args = []) => $query($sql, $args)[0];
  $summary = [];
  $sql = "";
  $args = [];
  if ($report === "revenue") {
    $sql = "SELECT report_date,SUM(payments) AS payments,SUM(refunds) AS refunds,SUM(gross_paid) AS gross_paid,SUM(refunds_completed) AS refunds_completed,SUM(gross_paid)-SUM(refunds_completed) AS net_cash_flow FROM (
   SELECT DATE(payment_date) AS report_date,COUNT(*) AS payments,0 AS refunds,SUM(amount) AS gross_paid,0 AS refunds_completed FROM payments WHERE status='Paid' AND payment_date>=? AND payment_date<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY DATE(payment_date)
   UNION ALL SELECT DATE(completed_at),0,COUNT(*),0,SUM(amount) FROM payment_refunds WHERE status='Completed' AND completed_at>=? AND completed_at<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY DATE(completed_at)) cash GROUP BY report_date";
    $args = [$from, $to, $from, $to];
    $s = $one(
      "SELECT COALESCE(SUM(payments),0) AS payments,COALESCE(SUM(refunds),0) AS refunds,COALESCE(SUM(gross_paid),0) AS gross_paid,COALESCE(SUM(refunds_completed),0) AS refunds_completed,COALESCE(SUM(gross_paid),0)-COALESCE(SUM(refunds_completed),0) AS net_cash_flow FROM (" .
        $sql .
        ") totals",
      $args,
    );
    $summary = $s;
    $order = "report_date DESC";
  } elseif ($report === "reservations") {
    $sql =
      "SELECT r.reservation_id,r.pickup_date,r.dropoff_date,CONCAT(u.first_name,' ',u.last_name) AS customer_name,v.vehicle_name,r.status,r.total_amount FROM reservations r JOIN customers c ON c.customer_id=r.customer_id JOIN users u ON u.user_id=c.user_id JOIN vehicles v ON v.vehicle_id=r.vehicle_id WHERE r.pickup_date>=? AND r.pickup_date<DATE_ADD(?,INTERVAL 1 DAY)";
    $args = [$from, $to];
    $summary = $one(
      "SELECT COUNT(*) AS records,COALESCE(SUM(total_amount),0) AS submitted_booking_value FROM (" .
        $sql .
        ") totals",
      $args,
    );
    $order = "pickup_date DESC,reservation_id DESC";
  } elseif ($report === "fleet") {
    $sql = "SELECT v.vehicle_id,v.vehicle_name,v.plate_number,vc.category_name,v.status,v.daily_rate,
   (SELECT COUNT(*) FROM reservations r WHERE r.vehicle_id=v.vehicle_id AND r.status IN ('Confirmed','For Release','Active','Returned','Completed') AND r.pickup_date<DATE_ADD(?,INTERVAL 1 DAY) AND r.dropoff_date>?) AS reservations_count,
   COALESCE((SELECT ROUND(SUM(GREATEST(0,TIMESTAMPDIFF(SECOND,GREATEST(r.released_at,?),LEAST(COALESCE(r.returned_at,NOW()),DATE_ADD(?,INTERVAL 1 DAY)))))/86400,4) FROM reservations r WHERE r.vehicle_id=v.vehicle_id AND r.released_at IS NOT NULL AND r.released_at<DATE_ADD(?,INTERVAL 1 DAY) AND COALESCE(r.returned_at,NOW())>?),0) AS rental_days,
   (SELECT COUNT(*) FROM reservations r WHERE r.vehicle_id=v.vehicle_id AND r.status IN ('Active','Returned','Completed') AND r.released_at IS NULL AND r.pickup_date<DATE_ADD(?,INTERVAL 1 DAY) AND r.dropoff_date>?) AS missing_release_history
   FROM vehicles v LEFT JOIN vehicle_categories vc ON vc.category_id=v.category_id";
    $args = [$to, $from, $from, $to, $to, $from, $to, $from];
    $summary = $one(
      "SELECT COUNT(*) AS vehicles,COALESCE(SUM(rental_days),0) AS recorded_actual_rental_days,COALESCE(SUM(missing_release_history),0) AS rentals_without_release_history FROM (" .
        $sql .
        ") totals",
      $args,
    );
    $order = "rental_days DESC,vehicle_id";
  } elseif ($report === "maintenance") {
    $sql =
      "SELECT m.maintenance_id,m.schedule_date AS scheduled_date,m.planned_end_date,m.completed_date,v.vehicle_name,v.plate_number,m.service_type AS maintenance_type,m.cost,m.status FROM maintenance m JOIN vehicles v ON v.vehicle_id=m.vehicle_id WHERE COALESCE(m.schedule_date,DATE(m.created_at)) BETWEEN ? AND ?";
    $args = [$from, $to];
    $summary = $one(
      "SELECT COUNT(*) AS records,COALESCE(SUM(CASE WHEN status='Completed' THEN cost ELSE 0 END),0) AS completed_service_cost,COALESCE(SUM(cost),0) AS quoted_service_cost FROM (" .
        $sql .
        ") totals",
      $args,
    );
    $order = "maintenance_id DESC";
  } elseif ($report === "customers") {
    $sql =
      "SELECT c.customer_id,CONCAT(u.first_name,' ',u.last_name) AS customer_name,u.email,u.phone,c.status,COUNT(r.reservation_id) AS reservations_count,COALESCE(SUM(CASE WHEN r.status NOT IN ('Cancelled','Rejected','No Show') THEN r.total_amount ELSE 0 END),0) AS reservation_value FROM customers c JOIN users u ON u.user_id=c.user_id LEFT JOIN reservations r ON r.customer_id=c.customer_id AND r.pickup_date>=? AND r.pickup_date<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY c.customer_id,u.first_name,u.last_name,u.email,u.phone,c.status";
    $args = [$from, $to];
    $summary = $one(
      "SELECT COUNT(*) AS customers,COALESCE(SUM(reservation_value),0) AS non_terminal_booking_value FROM (" .
        $sql .
        ") totals",
      $args,
    );
    $order = "reservation_value DESC,customer_id";
  } else {
    $summary = [
      "reservations" => (int) $one(
        "SELECT COUNT(*) AS n FROM reservations WHERE pickup_date>=? AND pickup_date<DATE_ADD(?,INTERVAL 1 DAY)",
        [$from, $to],
      )["n"],
      "vehicles" => (int) $one("SELECT COUNT(*) AS n FROM vehicles")["n"],
      "customers" => (int) $one("SELECT COUNT(*) AS n FROM customers")["n"],
    ];
    $gross = $one(
      "SELECT COALESCE(SUM(amount),0) AS n FROM payments WHERE status='Paid' AND payment_date>=? AND payment_date<DATE_ADD(?,INTERVAL 1 DAY)",
      [$from, $to],
    )["n"];
    $refund = $one(
      "SELECT COALESCE(SUM(amount),0) AS n FROM payment_refunds WHERE status='Completed' AND completed_at>=? AND completed_at<DATE_ADD(?,INTERVAL 1 DAY)",
      [$from, $to],
    )["n"];
    $summary += [
      "gross_paid" => $gross,
      "refunds_completed" => $refund,
      "net_cash_flow" => $one("SELECT CAST(? AS DECIMAL(32,2))-CAST(? AS DECIMAL(32,2)) AS n", [
        $gross,
        $refund,
      ])["n"],
    ];
  }
  $count =
    $sql === ""
      ? 0
      : (int) $one("SELECT COUNT(*) AS n FROM (" . $sql . ") report_rows", $args)["n"];
  $pages = max(1, (int) ceil($count / $size));
  $page = min($page, $pages);
  $offset = ($page - 1) * $size;
  $rows =
    $sql === ""
      ? []
      : $query($sql . " ORDER BY " . $order . " LIMIT " . $size . " OFFSET " . $offset, $args);
  reportReply(200, [
    "report" => $report,
    "from" => $from,
    "to" => $to,
    "summary" => $summary,
    "items" => $rows,
    "page" => $page,
    "page_size" => $size,
    "total_rows" => $count,
    "total_pages" => $pages,
    "note" =>
      "Summaries cover the whole filter. Rental cash excludes deposits and deposit allocations. Fleet rental days use actual recorded release/return time clipped to this interval; unknown legacy release history is counted separately. Booking values are not earned revenue.",
  ]);
} catch (Throwable $e) {
  error_log("DriveEase report failed: " . get_class($e));
  reportReply(500, ["message" => "Could not generate report"]);
}
