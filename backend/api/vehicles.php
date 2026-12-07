<?php
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
  http_response_code(405);
  echo json_encode(["message" => "Method not allowed"]);
  exit();
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) {
  http_response_code(401);
  echo json_encode(["message" => "Please sign in"]);
  exit();
}
if (!in_array(strtolower(currentUserRole()), ["administrator", "staff", "customer"], true)) {
  http_response_code(403);
  echo json_encode(["message" => "Forbidden"]);
  exit();
}
try {
  if (strcasecmp(currentUserRole(), "Customer") === 0) {
    require_once __DIR__ . "/../includes/driveease-enhancements.php";
    $customerLookup = $pdo->prepare("SELECT customer_id FROM customers WHERE user_id=? LIMIT 1");
    $customerLookup->execute([(int) ($_SESSION["user_id"] ?? 0)]);
    $customerId = (int) $customerLookup->fetchColumn();
    if (!$customerId) {
      http_response_code(403);
      echo json_encode(["message" => "Customer profile is missing"]);
      exit();
    }
    [$allowed, $reason] = de_browse_eligibility($pdo, $customerId);
    if (!$allowed) {
      http_response_code(403);
      echo json_encode(["message" => (string) $reason]);
      exit();
    }
  }
  $q = trim((string) ($_GET["q"] ?? ""));
  if (strlen($q) > 240) {
    http_response_code(422);
    echo json_encode(["message" => "Search is too long"]);
    exit();
  }
  $sql = "SELECT v.vehicle_id,v.vehicle_name,v.brand,v.model,v.year,v.seats,v.transmission,v.fuel_type,v.description,v.status,v.daily_rate,v.image_path,vc.category_name
          FROM vehicles v LEFT JOIN vehicle_categories vc ON v.category_id=vc.category_id
          WHERE v.status IN ('Available','Rented')";
  $params = [];
  if ($q !== "") {
    $sql .= " AND (v.vehicle_name LIKE ? OR v.brand LIKE ? OR v.model LIKE ?)";
    $like = "%" . $q . "%";
    $params = [$like, $like, $like];
  }
  $sql .= " ORDER BY v.created_at DESC LIMIT 100";
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  require_once __DIR__ . "/../includes/vehicle-photos.php";
  $rows = de_vehicle_photo_catalog($pdo, $rows);
  // Never return server filesystem paths, credentials, or other internal columns.
  foreach ($rows as &$row) {
    $raw = (string) ($row["image_path"] ?? "");
    $raw = str_replace("\\", "/", $raw);
    $row["image_path"] = preg_match(
      '~^(uploads/vehicles/|assets/uploads/vehicles/)[a-zA-Z0-9_.-]+$~',
      $raw,
    )
      ? "/" . $raw
      : null;
  }
  unset($row);
  echo json_encode(["vehicles" => $rows], JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
  error_log("DriveEase vehicle API: " . $e->getMessage());
  http_response_code(500);
  echo json_encode(["message" => "Unable to load vehicles"]);
}
