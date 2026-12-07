<?php
require_once __DIR__ . "/deployment.php";
// Return controlled API errors; detailed diagnostics belong in server logs.
ini_set("display_errors", "0");
ini_set("log_errors", "1");

if (PHP_SAPI !== "cli" && session_status() === PHP_SESSION_NONE) {
  ini_set("session.use_strict_mode", "1");
  session_set_cookie_params([
    "lifetime" => 0,
    "path" => "/",
    "secure" => de_secure_cookie(),
    "httponly" => true,
    "samesite" => "Lax",
  ]);
  session_start();
}

require_once __DIR__ . "/connection.php";
function de_validate_session(PDO $pdo, array &$session, ?int $now = null): bool
{
  $now ??= time();
  if (
    empty($session["user_id"]) ||
    empty($session["auth_hash"]) ||
    empty($session["authenticated_at"]) ||
    empty($session["last_activity"])
  ) {
    return false;
  }
  if (
    $now - (int) $session["last_activity"] > 1800 ||
    $now - (int) $session["authenticated_at"] > 43200
  ) {
    return false;
  }
  $q = $pdo->prepare(
    "SELECT u.user_id,u.first_name,u.last_name,u.email,u.status,u.password,r.role_name FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id=?",
  );
  $q->execute([(int) $session["user_id"]]);
  $user = $q->fetch();
  if (
    !$user ||
    $user["status"] !== "Active" ||
    !in_array(strtolower($user["role_name"]), ["administrator", "staff", "customer"], true) ||
    !hash_equals((string) $session["auth_hash"], hash("sha256", $user["password"])) ||
    strcasecmp((string) ($session["role_name"] ?? ""), $user["role_name"]) !== 0
  ) {
    return false;
  }
  foreach (["first_name", "last_name", "email", "role_name"] as $key) {
    $session[$key] = $user[$key];
  }
  $session["last_activity"] = $now;
  return true;
}
function de_clear_session(): void
{
  $_SESSION = [];
  if (session_status() === PHP_SESSION_ACTIVE) {
    if (ini_get("session.use_cookies")) {
      $p = session_get_cookie_params();
      setcookie(session_name(), "", [
        "expires" => time() - 3600,
        "path" => $p["path"],
        "secure" => $p["secure"],
        "httponly" => true,
        "samesite" => "Lax",
      ]);
    }
    session_destroy();
  }
}

/**
 * Check if user is logged in.
 */
function isLoggedIn()
{
  if (empty($_SESSION["user_id"])) {
    return false;
  }
  try {
    $valid = de_validate_session(de_db(), $_SESSION);
  } catch (PDOException $e) {
    error_log("DriveEase authorization database: " . $e->getMessage());
    http_response_code(503);
    header("Content-Type: application/json");
    exit(json_encode(["message" => "Authorization service unavailable"]));
  }
  if (!$valid) {
    de_clear_session();
  }
  return $valid;
}

/**
 * Require user to be logged in.
 */
function requireLogin()
{
  if (!isLoggedIn()) {
    header("Location: /DriveEase/frontend/login.html");
    exit();
  }
}

/**
 * Get current user's role.
 */
function currentUserRole()
{
  return trim((string) ($_SESSION["role_name"] ?? ""));
}

/**
 * Require a specific role.
 */
function requireRole($role)
{
  requireLogin();

  if (strcasecmp(currentUserRole(), (string) $role) !== 0) {
    http_response_code(403);
    header("Content-Type: text/plain; charset=utf-8");
    exit("Access denied. Your account does not have permission for this page.");
  }
}

/**
 * Redirect logged-in users to their dashboard.
 */
function redirectByRole()
{
  if (!isLoggedIn()) {
    return;
  }

  $role = strtolower(trim((string) ($_SESSION["role_name"] ?? "")));

  switch ($role) {
    case "administrator":
      header("Location: /DriveEase/frontend/workspace.html");
      break;
    case "staff":
      header("Location: /DriveEase/frontend/workspace.html");
      break;
    case "customer":
      header("Location: /DriveEase/frontend/workspace.html");
      break;
    default:
      $_SESSION = [];
      if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
          session_name(),
          "",
          time() - 42000,
          $params["path"],
          $params["domain"],
          $params["secure"],
          $params["httponly"],
        );
      }
      session_destroy();
      header("Location: /DriveEase/frontend/login.html?error=invalid-role");
      break;
  }

  exit();
}
