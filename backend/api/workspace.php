<?php

/** Role-scoped, read-only workspace API. Does not render HTML. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
  header("Allow: GET");
  http_response_code(405);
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
  echo json_encode(["message" => "Access denied"]);
  exit();
}
require_once __DIR__ . "/../config/database.php";
$type = (string) ($_GET["type"] ?? "summary");
$userId = (int) ($_SESSION["user_id"] ?? 0);
function output($result): void
{
  echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
function rows(PDO $pdo, string $sql, array $params = []): array
{
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
try {
  $cid = null;
  if ($role === "customer") {
    $found = rows($pdo, "SELECT customer_id FROM customers WHERE user_id=? LIMIT 1", [$userId]);
    if (!$found) {
      http_response_code(403);
      output(["message" => "Customer profile missing"]);
    }
    $cid = (int) $found[0]["customer_id"];
  }
  if ($type === "summary") {
    if ($role === "customer") {
      $count = rows($pdo, "SELECT COUNT(*) AS total FROM reservations WHERE customer_id=?", [
        $cid,
      ])[0]["total"];
      $pending = rows(
        $pdo,
        "SELECT COUNT(*) AS total FROM reservations WHERE customer_id=? AND status='Pending'",
        [$cid],
      )[0]["total"];
      output([
        "role" => $role,
        "metrics" => [
          ["label" => "My reservations", "value" => (int) $count],
          ["label" => "Pending bookings", "value" => (int) $pending],
        ],
      ]);
    }
    $vehicles = rows($pdo, "SELECT COUNT(*) AS total FROM vehicles")[0]["total"];
    $bookings = rows($pdo, "SELECT COUNT(*) AS total FROM reservations")[0]["total"];
    $customers = rows($pdo, "SELECT COUNT(*) AS total FROM customers")[0]["total"];
    output([
      "role" => $role,
      "metrics" => [
        ["label" => "Vehicles", "value" => (int) $vehicles],
        ["label" => "Reservations", "value" => (int) $bookings],
        ["label" => "Customers", "value" => (int) $customers],
      ],
    ]);
  }
  if ($type === "reservations") {
    $sql = <<<'SQL'
      SELECT
        r.reservation_id,
        r.status,
        r.pickup_date,
        r.dropoff_date,
        r.total_amount,
        v.vehicle_name,
        u.phone
      FROM reservations r
      JOIN vehicles v ON v.vehicle_id = r.vehicle_id
      JOIN customers c ON c.customer_id = r.customer_id
      JOIN users u ON u.user_id = c.user_id
      SQL;
    if ($role === "customer") {
      $sql .= " WHERE r.customer_id=?";
      $params = [$cid];
    } else {
      $params = [];
    }
    $sql .= <<<'SQL'
      ORDER BY
        (r.status IN ('Pending', 'Confirmed', 'For Release', 'Active', 'Returned')) DESC,
        r.reservation_id DESC
      LIMIT 300
      SQL;
    output(["items" => rows($pdo, $sql, $params)]);
  }
  if ($type === "vehicles") {
    $sql = <<<'SQL'
      SELECT
        v.vehicle_id,
        v.vehicle_name,
        v.brand,
        v.model,
        v.year,
        v.seats,
        v.transmission,
        v.fuel_type,
        v.daily_rate,
        v.status,
        v.image_path,
        v.description,
        vc.category_name
      FROM vehicles v
      LEFT JOIN vehicle_categories vc ON vc.category_id = v.category_id
      SQL;
    if ($role === "customer") {
      require_once __DIR__ . "/../includes/driveease-enhancements.php";
      [$eligible, $reason] = de_browse_eligibility($pdo, $cid);
      if (!$eligible) {
        http_response_code(403);
        output(["message" => (string) $reason]);
      }
      $sql .= " WHERE v.status IN ('Available','Rented')";
    }
    require_once __DIR__ . "/../includes/vehicle-photos.php";
    output([
      "items" => de_vehicle_photo_catalog(
        $pdo,
        rows($pdo, $sql . " ORDER BY vehicle_id DESC LIMIT 100"),
      ),
    ]);
  }
  if ($type === "customers" && $role !== "customer") {
    output([
      "items" => rows(
        $pdo,
        <<<'SQL'
          SELECT
            c.customer_id,
            u.first_name,
            u.last_name,
            u.email,
            c.status
          FROM customers c
          JOIN users u ON u.user_id = c.user_id
          ORDER BY c.customer_id DESC
          LIMIT 100
          SQL,
      ),
    ]);
  }
  if ($type === "operations" && $role !== "customer") {
    require_once __DIR__ . "/../includes/billing-functions.php";
    $items = rows(
      $pdo,
      <<<'SQL'
        SELECT
          r.reservation_id,
          r.status,
          v.vehicle_name,
          v.plate_number,
          CONCAT(u.first_name, ' ', u.last_name) AS customer_name,
          r.released_at,
          r.dropoff_date,
          r.returned_at,
          (r.status = 'Active' AND r.dropoff_date < NOW()) AS is_overdue
        FROM reservations r
        JOIN vehicles v ON v.vehicle_id = r.vehicle_id
        JOIN customers c ON c.customer_id = r.customer_id
        JOIN users u ON u.user_id = c.user_id
        WHERE r.status IN ('For Release', 'Active', 'Returned')
        ORDER BY is_overdue DESC, r.dropoff_date
        LIMIT 300
        SQL,
    );
    foreach ($items as &$item) {
      $bill = driveease_billing_summary($pdo, (int) $item["reservation_id"]);
      $item["payment_status"] = $bill["payment_status"];
      $item["balance"] = $bill["balance"];
      $item["overdue"] = $item["is_overdue"] ? "Overdue" : "—";
      unset($item["is_overdue"]);
    }
    unset($item);
    output(["items" => $items]);
  }
  if ($type === "payments") {
    require_once __DIR__ . "/../includes/billing-functions.php";
    $sql = <<<'SQL'
      SELECT
        r.reservation_id,
        r.status,
        r.total_amount,
        v.vehicle_name,
        CONCAT(u.first_name, ' ', u.last_name) AS customer_name
      FROM reservations r
      JOIN vehicles v ON v.vehicle_id = r.vehicle_id
      JOIN customers c ON c.customer_id = r.customer_id
      JOIN users u ON u.user_id = c.user_id
      SQL;
    $params = [];
    if ($role === "customer") {
      $sql .= " WHERE r.customer_id=?";
      $params[] = $cid;
    }
    $sql .=
      ($role === "customer" ? " AND " : " WHERE ") .
      "r.status <> 'Cancelled' ORDER BY r.reservation_id DESC LIMIT 150";
    $items = rows($pdo, $sql, $params);
    foreach ($items as &$item) {
      $bill = driveease_billing_summary($pdo, (int) $item["reservation_id"]);
      $item = array_merge($item, $bill);
    }
    unset($item);
    output(["items" => $items]);
  }
  http_response_code(404);
  output(["message" => "Unknown module or insufficient privileges"]);
} catch (Throwable $error) {
  error_log("DriveEase workspace API: " . $error->getMessage());
  http_response_code(500);
  output(["message" => "Unable to load this module. Check database schema and PHP error log."]);
}
