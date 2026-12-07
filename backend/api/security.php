<?php

/** Password changes for every supported role, with current-password confirmation. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
require_once __DIR__ . "/../includes/auth.php";
function securityReply(int $status, array $data): never
{
  http_response_code($status);
  echo json_encode($data);
  exit();
}
if (!isLoggedIn()) {
  securityReply(401, ["message" => "Sign in required"]);
}
if (empty($_SESSION["security_csrf"])) {
  $_SESSION["security_csrf"] = bin2hex(random_bytes(32));
}
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
if ($method === "GET") {
  securityReply(200, ["csrf_token" => $_SESSION["security_csrf"]]);
}
if ($method !== "POST") {
  securityReply(405, ["message" => "Method not allowed"]);
}
$expected = de_public_origin();
$origin = $_SERVER["HTTP_ORIGIN"] ?? "";
if ($origin !== "" && !hash_equals($expected, $origin)) {
  securityReply(403, ["message" => "Invalid origin"]);
}
$data = json_decode(file_get_contents("php://input"), true);
if (
  !is_array($data) ||
  !hash_equals($_SESSION["security_csrf"], (string) ($data["csrf_token"] ?? ""))
) {
  securityReply(403, ["message" => "Invalid form token"]);
}
$password = (string) ($data["new_password"] ?? "");
if (
  strlen($password) < 8 ||
  strlen($password) > 72 ||
  $password !== ($data["confirm_password"] ?? "")
) {
  securityReply(422, ["message" => "Use matching passwords of 8–72 bytes"]);
}
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/audit-events.php";
try {
  $pdo->beginTransaction();
  $uid = (int) $_SESSION["user_id"];
  $q = $pdo->prepare("SELECT password FROM users WHERE user_id=? FOR UPDATE");
  $q->execute([$uid]);
  if (!password_verify((string) ($data["current_password"] ?? ""), (string) $q->fetchColumn())) {
    $pdo->rollBack();
    securityReply(422, ["message" => "Current password is incorrect"]);
  }
  $hash = password_hash($password, PASSWORD_DEFAULT);
  $pdo->prepare("UPDATE users SET password=? WHERE user_id=?")->execute([$hash, $uid]);
  driveease_audit(
    $pdo,
    $uid,
    "account.password_changed",
    "user",
    $uid,
    "Account owner changed password; other sessions are revoked",
  );
  $pdo->commit();
  $_SESSION["auth_hash"] = hash("sha256", $hash);
  session_regenerate_id(true);
  securityReply(200, ["message" => "Password changed. Other sessions must sign in again."]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("DriveEase password change: " . $e->getMessage());
  securityReply(500, ["message" => "Password could not be changed"]);
}
