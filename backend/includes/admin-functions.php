<?php

/**
 * Shared administrator helpers.
 */

if (PHP_SAPI !== "cli" && session_status() === PHP_SESSION_NONE) {
  session_start();
}

function admin_h($value): string
{
  return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function admin_redirect(string $url): never
{
  header("Location: " . $url);
  exit();
}

function admin_flash(string $type, string $message): void
{
  $_SESSION["admin_flash"] = [
    "type" => $type,
    "message" => $message,
  ];
}

function admin_get_flash(): ?array
{
  $flash = $_SESSION["admin_flash"] ?? null;
  unset($_SESSION["admin_flash"]);
  return $flash;
}

function admin_csrf_token(): string
{
  if (empty($_SESSION["admin_csrf"])) {
    $_SESSION["admin_csrf"] = bin2hex(random_bytes(32));
  }
  return $_SESSION["admin_csrf"];
}

function admin_verify_csrf(?string $token): bool
{
  return is_string($token) &&
    isset($_SESSION["admin_csrf"]) &&
    hash_equals($_SESSION["admin_csrf"], $token);
}

function admin_current_user_id(): int
{
  return (int) ($_SESSION["user_id"] ?? 0);
}

function admin_full_name(array $user = []): string
{
  $name = trim(($user["first_name"] ?? "") . " " . ($user["last_name"] ?? ""));
  return $name !== "" ? $name : "Administrator";
}

function admin_status_class(string $status): string
{
  return "status-" . strtolower(preg_replace("/[^a-z0-9]+/i", "-", trim($status)));
}

function admin_money($amount): string
{
  return "₱" . number_format((float) $amount, 2);
}

function admin_date(?string $value, string $format = "M d, Y"): string
{
  if (!$value) {
    return "—";
  }
  $time = strtotime($value);
  return $time ? date($format, $time) : "—";
}

function admin_days(string $from, string $to): int
{
  $start = strtotime($from);
  $end = strtotime($to);
  if (!$start || !$end || $end <= $start) {
    return 0;
  }
  return max(1, (int) ceil(($end - $start) / 86400));
}

/**
 * Check whether a table contains a column. Used to keep the admin module
 * compatible with existing DriveEase databases that predate optional audit
 * columns such as created_by/uploaded_by.
 */
function admin_has_column(PDO $pdo, string $table, string $column): bool
{
  static $cache = [];
  $key = strtolower($table . "." . $column);
  if (array_key_exists($key, $cache)) {
    return $cache[$key];
  }

  if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
    return $cache[$key] = false;
  }

  try {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$table}` LIKE ?");
    $stmt->execute([$column]);
    return $cache[$key] = (bool) $stmt->fetch(PDO::FETCH_ASSOC);
  } catch (Throwable $e) {
    return $cache[$key] = false;
  }
}

/** Check whether a database table exists. */
function admin_table_exists(PDO $pdo, string $table): bool
{
  static $cache = [];
  $key = strtolower($table);
  if (array_key_exists($key, $cache)) {
    return $cache[$key];
  }
  if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
    return $cache[$key] = false;
  }
  try {
    $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
    $stmt->execute([$table]);
    return $cache[$key] = (bool) $stmt->fetchColumn();
  } catch (Throwable $e) {
    return $cache[$key] = false;
  }
}

/**
 * Ensure the Staff profile table is available on existing DriveEase databases.
 * This is non-destructive and intentionally avoids a foreign-key constraint so
 * older installations with different users.user_id definitions remain usable.
 */
function admin_ensure_staff_table(PDO $pdo): bool
{
  static $ready = null;
  if ($ready !== null) {
    return $ready;
  }

  try {
    if (!admin_table_exists($pdo, "staff")) {
      $pdo->exec("CREATE TABLE staff (
                staff_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                employee_id VARCHAR(50) NOT NULL,
                position VARCHAR(100) NOT NULL,
                department VARCHAR(100) NOT NULL,
                status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_staff_user_id (user_id),
                UNIQUE KEY uq_staff_employee_id (employee_id),
                INDEX idx_staff_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } else {
      // Repair only missing columns on older Staff tables.
      if (!admin_has_column($pdo, "staff", "user_id")) {
        $pdo->exec("ALTER TABLE staff ADD COLUMN user_id INT UNSIGNED NOT NULL AFTER staff_id");
      }
      if (!admin_has_column($pdo, "staff", "employee_id")) {
        $pdo->exec("ALTER TABLE staff ADD COLUMN employee_id VARCHAR(50) NULL AFTER user_id");
      }
      if (!admin_has_column($pdo, "staff", "position")) {
        $pdo->exec("ALTER TABLE staff ADD COLUMN position VARCHAR(100) NULL AFTER employee_id");
      }
      if (!admin_has_column($pdo, "staff", "department")) {
        $pdo->exec("ALTER TABLE staff ADD COLUMN department VARCHAR(100) NULL AFTER position");
      }
      if (!admin_has_column($pdo, "staff", "status")) {
        $pdo->exec(
          "ALTER TABLE staff ADD COLUMN status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active' AFTER department",
        );
      }
      if (!admin_has_column($pdo, "staff", "created_at")) {
        $pdo->exec(
          "ALTER TABLE staff ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP",
        );
      }
      if (!admin_has_column($pdo, "staff", "updated_at")) {
        $pdo->exec(
          "ALTER TABLE staff ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
        );
      }
    }
    $ready =
      admin_table_exists($pdo, "staff") &&
      admin_has_column($pdo, "staff", "user_id") &&
      admin_has_column($pdo, "staff", "employee_id") &&
      admin_has_column($pdo, "staff", "position") &&
      admin_has_column($pdo, "staff", "department") &&
      admin_has_column($pdo, "staff", "status");
  } catch (Throwable $e) {
    $ready = false;
  }
  return $ready;
}

/**
 * Make the optional admin features usable with older DriveEase databases.
 * This is intentionally non-destructive: it only creates a missing
 * maintenance table and optional user audit columns.
 */
function admin_ensure_compatibility(PDO $pdo): array
{
  static $result = null;
  if ($result !== null) {
    return $result;
  }

  $result = [
    "maintenance" => false,
    "last_login" => false,
    "updated_at" => false,
    "errors" => [],
  ];

  try {
    if (admin_table_exists($pdo, "users")) {
      if (!admin_has_column($pdo, "users", "last_login")) {
        $pdo->exec("ALTER TABLE users ADD COLUMN last_login DATETIME NULL AFTER created_at");
      }
      if (!admin_has_column($pdo, "users", "updated_at")) {
        $pdo->exec(
          "ALTER TABLE users ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
        );
      }
    }
  } catch (Throwable $e) {
    $result["errors"][] = "users:" . $e->getMessage();
  }

  try {
    if (!admin_table_exists($pdo, "maintenance") && admin_table_exists($pdo, "vehicles")) {
      $pdo->exec("CREATE TABLE maintenance (
                maintenance_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                vehicle_id INT UNSIGNED NOT NULL,
                service_type VARCHAR(150) NOT NULL,
                description TEXT NULL,
                schedule_date DATE NULL,
                completed_date DATE NULL,
                status ENUM('Pending','In Progress','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
                cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                created_by INT UNSIGNED NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_maintenance_vehicle (vehicle_id),
                INDEX idx_maintenance_status (status),
                INDEX idx_maintenance_schedule (schedule_date),
                INDEX idx_maintenance_created_by (created_by)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
  } catch (Throwable $e) {
    $result["errors"][] = "maintenance:" . $e->getMessage();
  }

  $result["maintenance"] = admin_table_exists($pdo, "maintenance");
  $result["last_login"] = admin_has_column($pdo, "users", "last_login");
  $result["updated_at"] = admin_has_column($pdo, "users", "updated_at");
  return $result;
}
