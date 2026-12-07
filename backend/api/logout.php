<?php
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  http_response_code(405);
  echo json_encode(["message" => "Method not allowed"]);
  exit();
}
require_once __DIR__ . "/../includes/auth.php";
$_SESSION = [];
if (ini_get("session.use_cookies")) {
  $p = session_get_cookie_params();
  setcookie(
    session_name(),
    "",
    time() - 42000,
    $p["path"],
    $p["domain"],
    $p["secure"],
    $p["httponly"],
  );
}
session_destroy();
echo json_encode(["ok" => true]);
