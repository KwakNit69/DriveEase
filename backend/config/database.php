<?php
require_once __DIR__ . "/../includes/connection.php";
try {
  $pdo = de_db();
} catch (PDOException $e) {
  error_log("DriveEase database connection failure: " . $e->getMessage());
  if (PHP_SAPI === "cli") {
    throw $e;
  }
  http_response_code(503);
  header("Content-Type: application/json; charset=utf-8");
  exit(json_encode(["message" => "Database unavailable. Please try again later."]));
}
// Opening the database never advances the rental state.
require_once __DIR__ . "/../includes/rental-lifecycle.php";
