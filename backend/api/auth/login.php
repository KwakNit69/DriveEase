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
$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
  http_response_code(400);
  echo json_encode(["message" => "Invalid JSON request"]);
  exit();
}
$email = trim((string) ($data["email"] ?? ""));
$pass = (string) ($data["password"] ?? "");
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $pass === "") {
  http_response_code(422);
  echo json_encode(["message" => "Enter a valid email and password"]);
  exit();
}
try {
  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
  $expected = de_public_origin();
  if ($origin !== "" && !hash_equals($expected, $origin)) {
    http_response_code(403);
    echo json_encode(["message" => "Invalid origin"]);
    exit();
  }
  $attemptKey = hash("sha256", strtolower($email) . "|" . ($_SERVER["REMOTE_ADDR"] ?? ""));
  $pdo
    ->prepare("INSERT IGNORE INTO auth_login_attempts(attempt_key,window_started) VALUES (?,NOW())")
    ->execute([$attemptKey]);
  $pdo->beginTransaction();
  $attempt = $pdo->prepare(
    "SELECT failures,window_started,blocked_until FROM auth_login_attempts WHERE attempt_key=? FOR UPDATE",
  );
  $attempt->execute([$attemptKey]);
  $a = $attempt->fetch();
  if ($a["blocked_until"] && strtotime($a["blocked_until"]) > time()) {
    $pdo->rollBack();
    http_response_code(429);
    header("Retry-After: 900");
    echo json_encode(["message" => "Too many attempts. Try again in 15 minutes."]);
    exit();
  }
  if (strtotime($a["window_started"]) < time() - 900) {
    $pdo
      ->prepare(
        "UPDATE auth_login_attempts SET failures=0,window_started=NOW(),blocked_until=NULL WHERE attempt_key=?",
      )
      ->execute([$attemptKey]);
    $a["failures"] = 0;
  }
  $stmt = $pdo->prepare(
    "SELECT u.user_id,u.first_name,u.last_name,u.email,u.password,u.status,r.role_name FROM users u INNER JOIN roles r ON u.role_id=r.role_id WHERE u.email=? LIMIT 1",
  );
  $stmt->execute([$email]);
  $user = $stmt->fetch();
  if (
    !$user ||
    strcasecmp(trim((string) $user["status"]), "Active") !== 0 ||
    !password_verify($pass, $user["password"])
  ) {
    $failures = (int) $a["failures"] + 1;
    $pdo
      ->prepare("UPDATE auth_login_attempts SET failures=?,blocked_until=? WHERE attempt_key=?")
      ->execute([
        $failures,
        $failures >= 5 ? date("Y-m-d H:i:s", time() + 900) : null,
        $attemptKey,
      ]);
    $pdo->commit();
    http_response_code(401);
    echo json_encode(["message" => "Invalid credentials or inactive account"]);
    exit();
  }
  $pdo->prepare("DELETE FROM auth_login_attempts WHERE attempt_key=?")->execute([$attemptKey]);
  $pdo->commit();
  $role = strtolower(trim((string) $user["role_name"]));
  $dest =
    [
      "administrator" => "/DriveEase/frontend/workspace.html",
      "staff" => "/DriveEase/frontend/workspace.html",
      "customer" => "/DriveEase/frontend/workspace.html",
    ][$role] ?? null;
  if (!$dest) {
    http_response_code(403);
    echo json_encode(["message" => "Account role is not supported"]);
    exit();
  }
  session_regenerate_id(true);
  $_SESSION = [];
  foreach (["user_id", "first_name", "last_name", "email", "role_name"] as $key) {
    $_SESSION[$key] = $user[$key];
  }
  $_SESSION["auth_hash"] = hash("sha256", $user["password"]);
  $_SESSION["authenticated_at"] = time();
  $_SESSION["last_activity"] = time();
  try {
    $check = $pdo->query("SHOW COLUMNS FROM users LIKE 'last_login'")->fetch();
    if ($check) {
      $pdo
        ->prepare("UPDATE users SET last_login=CURRENT_TIMESTAMP WHERE user_id=?")
        ->execute([$user["user_id"]]);
    }
  } catch (Throwable $e) {
    error_log($e->getMessage());
  }
  echo json_encode(["ok" => true, "redirect" => $dest]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("DriveEase login API: " . $e->getMessage());
  http_response_code(500);
  echo json_encode(["message" => "Unable to log in right now"]);
}
