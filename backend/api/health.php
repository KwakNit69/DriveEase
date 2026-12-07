<?php

/** Minimal health check: confirms PHP server and database; no secrets returned. */
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
  header("Allow: GET");
  http_response_code(405);
  echo json_encode(["ok" => false, "message" => "Method not allowed"]);
  exit();
}
try {
  require_once __DIR__ . "/../config/database.php";
  $pdo->query("SELECT 1");
  echo json_encode(["ok" => true, "php" => true, "database" => true]);
} catch (Throwable $e) {
  error_log("DriveEase health check: " . $e->getMessage());
  http_response_code(503);
  echo json_encode(["ok" => false, "php" => true, "database" => false]);
}
