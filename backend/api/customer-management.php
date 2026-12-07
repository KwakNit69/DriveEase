<?php

declare(strict_types=1);
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, private");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function customerReply(int $code, array $payload): never
{
  http_response_code($code);
  echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  customerReply(401, ["message" => "Sign in required"]);
}
$role = strtolower(currentUserRole());
if (!in_array($role, ["administrator", "staff"], true)) {
  customerReply(403, ["message" => "Staff access required"]);
}
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
if (!in_array($method, ["GET", "POST"], true)) {
  header("Allow: GET, POST");
  customerReply(405, ["message" => "Method not allowed"]);
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/audit-events.php";
function customerCsrf(): string
{
  if (empty($_SESSION["customer_edit_csrf"])) {
    $_SESSION["customer_edit_csrf"] = bin2hex(random_bytes(32));
  }
  return $_SESSION["customer_edit_csrf"];
}
try {
  if ($method === "GET") {
    $id = filter_var($_GET["customer_id"] ?? null, FILTER_VALIDATE_INT, [
      "options" => ["min_range" => 1],
    ]);
    if (!$id) {
      customerReply(422, ["message" => "Invalid customer ID"]);
    }
    $stmt = $pdo->prepare(
      "SELECT c.customer_id,c.user_id,c.address,c.driver_license_no,c.license_expiry,c.date_of_birth,c.emergency_contact,c.status AS customer_status,u.first_name,u.last_name,u.email,u.phone,u.status AS user_status FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.customer_id=? LIMIT 1",
    );
    $stmt->execute([$id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) {
      customerReply(404, ["message" => "Customer not found"]);
    }
    customerReply(200, [
      "customer" => $item,
      "can_edit" => $role === "administrator",
      "csrf_token" => customerCsrf(),
    ]);
  }
  if ($role !== "administrator") {
    customerReply(403, ["message" => "Only administrators can edit customer records"]);
  }
  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
  $expected = de_public_origin();
  if ($origin !== "" && !hash_equals($expected, $origin)) {
    customerReply(403, ["message" => "Invalid request origin"]);
  }
  $body = json_decode(file_get_contents("php://input"), true);
  if (!is_array($body)) {
    customerReply(400, ["message" => "JSON body required"]);
  }
  if (!hash_equals(customerCsrf(), (string) ($body["csrf_token"] ?? ""))) {
    customerReply(403, ["message" => "Invalid form token"]);
  }
  $id = filter_var($body["customer_id"] ?? null, FILTER_VALIDATE_INT, [
    "options" => ["min_range" => 1],
  ]);
  if (!$id) {
    customerReply(422, ["message" => "Invalid customer ID"]);
  }
  $first = trim((string) ($body["first_name"] ?? ""));
  $last = trim((string) ($body["last_name"] ?? ""));
  $email = trim((string) ($body["email"] ?? ""));
  $phone = trim((string) ($body["phone"] ?? ""));
  $address = trim((string) ($body["address"] ?? ""));
  $license = trim((string) ($body["driver_license_no"] ?? ""));
  $emergency = trim((string) ($body["emergency_contact"] ?? ""));
  $expiry = trim((string) ($body["license_expiry"] ?? ""));
  $birth = trim((string) ($body["date_of_birth"] ?? ""));
  $customerStatus = (string) ($body["customer_status"] ?? "");
  $userStatus = (string) ($body["user_status"] ?? "");
  if (
    $first === "" ||
    $last === "" ||
    strlen($first) > 100 ||
    strlen($last) > 100 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 150 ||
    strlen($phone) > 30 ||
    strlen($address) > 500 ||
    strlen($license) > 100 ||
    strlen($emergency) > 255
  ) {
    customerReply(422, ["message" => "Please review contact and license fields"]);
  }
  if (
    !in_array($customerStatus, ["Active", "Inactive"], true) ||
    !in_array($userStatus, ["Active", "Inactive"], true)
  ) {
    customerReply(422, ["message" => "Invalid status"]);
  }
  foreach ([$expiry, $birth] as $date) {
    if (
      $date !== "" &&
      (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ||
        !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))
    ) {
      customerReply(422, ["message" => "Dates must be valid YYYY-MM-DD values"]);
    }
  }
  $pdo->beginTransaction();
  $q = $pdo->prepare("SELECT user_id FROM customers WHERE customer_id=? FOR UPDATE");
  $q->execute([$id]);
  $userId = (int) $q->fetchColumn();
  if (!$userId) {
    $pdo->rollBack();
    customerReply(404, ["message" => "Customer not found"]);
  }
  require_once __DIR__ . "/../includes/verification.php";
  $q = $pdo->prepare(
    "SELECT c.*,u.first_name,u.last_name FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.customer_id=? FOR UPDATE",
  );
  $q->execute([$id]);
  $before = $q->fetch();
  de_invalidate_identity(
    $pdo,
    $before,
    [
      "first_name" => $first,
      "last_name" => $last,
      "date_of_birth" => $birth,
      "driver_license_no" => $license,
      "license_expiry" => $expiry,
    ],
    (int) $id,
    (int) $_SESSION["user_id"],
  );
  $q = $pdo->prepare("SELECT user_id FROM users WHERE email=? AND user_id<>? LIMIT 1");
  $q->execute([$email, $userId]);
  if ($q->fetchColumn()) {
    $pdo->rollBack();
    customerReply(409, ["message" => "Email address already in use"]);
  }
  $pdo
    ->prepare("UPDATE users SET first_name=?,last_name=?,email=?,phone=?,status=? WHERE user_id=?")
    ->execute([$first, $last, $email, $phone ?: null, $userStatus, $userId]);
  $pdo
    ->prepare(
      "UPDATE customers SET address=?,driver_license_no=?,license_expiry=?,date_of_birth=?,emergency_contact=?,status=?,updated_at=CURRENT_TIMESTAMP WHERE customer_id=?",
    )
    ->execute([
      $address ?: null,
      $license ?: null,
      $expiry ?: null,
      $birth ?: null,
      $emergency ?: null,
      $customerStatus,
      $id,
    ]);
  driveease_audit(
    $pdo,
    (int) $_SESSION["user_id"],
    "customer.updated",
    "customer",
    (int) $id,
    "Administrator updated customer contact, license, or account settings",
  );
  $pdo->commit();
  customerReply(200, ["ok" => true, "message" => "Customer record updated"]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("DriveEase customer management: " . $e->getMessage());
  customerReply(500, [
    "message" => "Customer record could not be processed. See the local PHP error log.",
  ]);
}
