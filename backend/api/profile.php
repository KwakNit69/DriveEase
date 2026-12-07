<?php

/** Customer self-service profile API; JSON only. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . "/../includes/auth.php";
function profileReply(int $code, array $data): void
{
  http_response_code($code);
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}
if (!isLoggedIn()) {
  profileReply(401, ["message" => "Sign in required"]);
}
if (strcasecmp(currentUserRole(), "Customer") !== 0) {
  profileReply(403, ["message" => "Customer account required"]);
}
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
if (!in_array($method, ["GET", "POST"], true)) {
  header("Allow: GET, POST");
  profileReply(405, ["message" => "Method not allowed"]);
}
require_once __DIR__ . "/../config/database.php";
$userId = (int) $_SESSION["user_id"];
try {
  if ($method === "GET") {
    if (empty($_SESSION["profile_csrf"])) {
      $_SESSION["profile_csrf"] = bin2hex(random_bytes(32));
    }
    $s = $pdo->prepare(
      "SELECT u.first_name,u.last_name,u.email,u.phone,c.address,c.date_of_birth,c.driver_license_no,c.license_expiry,c.emergency_contact FROM users u INNER JOIN customers c ON c.user_id=u.user_id WHERE u.user_id=? LIMIT 1",
    );
    $s->execute([$userId]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
      profileReply(404, ["message" => "Customer profile not found"]);
    }
    profileReply(200, ["profile" => $row, "csrf_token" => $_SESSION["profile_csrf"]]);
  }
  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
  $expected = de_public_origin();
  if ($origin !== "" && $origin !== $expected) {
    profileReply(403, ["message" => "Invalid origin"]);
  }
  $body = json_decode(file_get_contents("php://input"), true);
  if (!is_array($body)) {
    profileReply(400, ["message" => "Expected JSON"]);
  }
  if (
    empty($_SESSION["profile_csrf"]) ||
    !hash_equals($_SESSION["profile_csrf"], (string) ($body["csrf_token"] ?? ""))
  ) {
    profileReply(403, ["message" => "Invalid form token"]);
  }
  $first = trim((string) ($body["first_name"] ?? ""));
  $last = trim((string) ($body["last_name"] ?? ""));
  $phone = trim((string) ($body["phone"] ?? ""));
  $address = trim((string) ($body["address"] ?? ""));
  $dob = trim((string) ($body["date_of_birth"] ?? ""));
  $license = trim((string) ($body["driver_license_no"] ?? ""));
  $expiry = trim((string) ($body["license_expiry"] ?? ""));
  $emergency = trim((string) ($body["emergency_contact"] ?? ""));
  $pass = (string) ($body["new_password"] ?? "");
  $confirm = (string) ($body["confirm_password"] ?? "");
  if (
    $first === "" ||
    $last === "" ||
    mb_strlen($first) > 100 ||
    mb_strlen($last) > 100 ||
    mb_strlen($phone) > 30 ||
    mb_strlen($address) > 500 ||
    mb_strlen($license) > 100 ||
    mb_strlen($emergency) > 120 ||
    ($pass !== "" && (strlen($pass) < 8 || strlen($pass) > 72 || $pass !== $confirm))
  ) {
    profileReply(422, [
      "message" => "Please check your profile information and password confirmation",
    ]);
  }
  foreach ([$dob, $expiry] as $date) {
    if (
      $date !== "" &&
      (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || date("Y-m-d", strtotime($date)) !== $date)
    ) {
      profileReply(422, ["message" => "Invalid date"]);
    }
  }
  $pdo->beginTransaction();
  require_once __DIR__ . "/../includes/verification.php";
  $q = $pdo->prepare(
    "SELECT c.*,u.first_name,u.last_name,u.password FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.user_id=? FOR UPDATE",
  );
  $q->execute([$userId]);
  $before = $q->fetch();
  if (!$before) {
    throw new DomainException("Customer profile missing");
  }
  if (
    $pass !== "" &&
    !password_verify((string) ($body["current_password"] ?? ""), $before["password"])
  ) {
    $pdo->rollBack();
    profileReply(422, ["message" => "Enter your current password to change your password"]);
  }
  $review = de_invalidate_identity(
    $pdo,
    $before,
    [
      "first_name" => $first,
      "last_name" => $last,
      "date_of_birth" => $dob,
      "driver_license_no" => $license,
      "license_expiry" => $expiry,
    ],
    (int) $before["customer_id"],
    $userId,
  );
  $params = [$first, $last, $phone ?: null];
  $sql = "UPDATE users SET first_name=?,last_name=?,phone=?";
  if ($pass !== "") {
    $sql .= ",password=?";
    $params[] = password_hash($pass, PASSWORD_DEFAULT);
  }
  $sql .= " WHERE user_id=?";
  $params[] = $userId;
  $pdo->prepare($sql)->execute($params);
  $pdo
    ->prepare(
      "UPDATE customers SET address=?,date_of_birth=?,driver_license_no=?,license_expiry=?,emergency_contact=? WHERE user_id=?",
    )
    ->execute([
      $address ?: null,
      $dob ?: null,
      $license ?: null,
      $expiry ?: null,
      $emergency ?: null,
      $userId,
    ]);
  $pdo->commit();
  $_SESSION["first_name"] = $first;
  $_SESSION["last_name"] = $last;
  if ($pass !== "") {
    $q = $pdo->prepare("SELECT password FROM users WHERE user_id=?");
    $q->execute([$userId]);
    $_SESSION["auth_hash"] = hash("sha256", $q->fetchColumn());
    session_regenerate_id(true);
  }
  profileReply(200, [
    "ok" => true,
    "message" => $review
      ? "Profile updated. Identity documents require renewed review."
      : "Profile updated",
  ]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("DriveEase profile API: " . $e->getMessage());
  profileReply(500, ["message" => "Unable to update profile. Check the PHP error log."]);
}
