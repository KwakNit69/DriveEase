<?php
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
require_once __DIR__ . "/../includes/auth.php";
if (!isLoggedIn()) {
  http_response_code(401);
  echo json_encode(["authenticated" => false]);
  exit();
}
if (empty($_SESSION["booking_csrf"])) {
  $_SESSION["booking_csrf"] = bin2hex(random_bytes(32));
}
echo json_encode([
  "authenticated" => true,
  "csrf_token" => $_SESSION["booking_csrf"],
  "user" => [
    "first_name" => (string) ($_SESSION["first_name"] ?? ""),
    "role" => (string) ($_SESSION["role_name"] ?? ""),
  ],
]);
