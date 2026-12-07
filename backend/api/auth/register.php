<?php
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  http_response_code(405);
  echo json_encode(["message" => "Method not allowed"]);
  exit();
}
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/auth.php";
if (getenv("DRIVEEASE_DEMO") === "1") {
  http_response_code(403);
  echo json_encode([
    "message" =>
      "Use the sample accounts shown on the demo login page. Do not enter real personal information.",
  ]);
  exit();
}
$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
  http_response_code(400);
  echo json_encode(["message" => "Invalid JSON request"]);
  exit();
}
$first = trim((string) ($data["first_name"] ?? ""));
$last = trim((string) ($data["last_name"] ?? ""));
$email = trim((string) ($data["email"] ?? ""));
$phone = trim((string) ($data["phone"] ?? ""));
$password = (string) ($data["password"] ?? "");
$confirm = (string) ($data["confirm_password"] ?? "");
if (
  $first === "" ||
  $last === "" ||
  mb_strlen($first) > 100 ||
  mb_strlen($last) > 100 ||
  strlen($email) > 150 ||
  strlen($phone) > 30 ||
  !filter_var($email, FILTER_VALIDATE_EMAIL) ||
  strlen($password) < 8 ||
  strlen($password) > 72 ||
  $password !== $confirm
) {
  http_response_code(422);
  echo json_encode(["message" => "Check name, email, phone, and matching passwords (8–72 bytes)"]);
  exit();
}
$origin = $_SERVER["HTTP_ORIGIN"] ?? "";
$expected = de_public_origin();
if ($origin !== "" && !hash_equals($expected, $origin)) {
  http_response_code(403);
  echo json_encode(["message" => "Invalid origin"]);
  exit();
}
try {
  $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email=? LIMIT 1");
  $stmt->execute([$email]);
  if ($stmt->fetch()) {
    http_response_code(409);
    echo json_encode(["message" => "Email is already registered"]);
    exit();
  }
  $pdo->beginTransaction();
  $r = $pdo->query("SELECT role_id FROM roles WHERE role_name='Customer' LIMIT 1")->fetch();
  if (!$r) {
    throw new RuntimeException("Customer role missing");
  }
  $stmt = $pdo->prepare(
    "INSERT INTO users (role_id,first_name,last_name,email,password,phone,status) VALUES (?,?,?,?,?,?,'Active')",
  );
  $stmt->execute([
    $r["role_id"],
    $first,
    $last,
    $email,
    password_hash($password, PASSWORD_DEFAULT),
    $phone,
  ]);
  $stmt = $pdo->prepare("INSERT INTO customers (user_id,status) VALUES (?,'Active')");
  $stmt->execute([$pdo->lastInsertId()]);
  $pdo->commit();
  echo json_encode(["ok" => true, "message" => "Registration successful! You can now sign in."]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("DriveEase registration API: " . $e->getMessage());
  http_response_code(500);
  echo json_encode(["message" => "Registration failed. Please try again."]);
}
