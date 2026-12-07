<?php

declare(strict_types=1);
require_once __DIR__ . "/deployment.php";
require_once __DIR__ . "/api-errors.php";
/** One connection per request; no business writes on connection. */
function de_db(): PDO
{
  static $connection;
  if ($connection instanceof PDO) {
    return $connection;
  }
  date_default_timezone_set("Asia/Manila");
  $name = getenv("DRIVEEASE_DB_NAME") ?: "driveease_db";
  if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
    throw new RuntimeException("Invalid database name");
  }
  $connection = new PDO(
    "mysql:host=" .
      (getenv("DRIVEEASE_DB_HOST") ?: "127.0.0.1") .
      ";port=" .
      (int) (getenv("DRIVEEASE_DB_PORT") ?: 3306) .
      ";dbname=" .
      $name .
      ";charset=utf8mb4",
    getenv("DRIVEEASE_DB_USER") ?: "root",
    getenv("DRIVEEASE_DB_PASSWORD") !== false ? getenv("DRIVEEASE_DB_PASSWORD") : "",
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,
      PDO::ATTR_TIMEOUT => 10,
    ],
  );
  $connection->exec("SET time_zone = '+08:00'");
  // Customer/vehicle/reservation row locks serialize business operations. Avoid
  // unrelated idempotency-key gap locks under InnoDB's default isolation.
  $connection->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
  return $connection;
}
