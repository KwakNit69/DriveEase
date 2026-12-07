<?php

declare(strict_types=1);
if (PHP_SAPI !== "cli") {
  exit(1);
}
require_once __DIR__ . "/../includes/connection.php";
require_once __DIR__ . "/../includes/storage.php";
require_once __DIR__ . "/../includes/bounded-process.php";
$pdo = de_db();
$name = getenv("DRIVEEASE_DB_NAME") ?: "driveease_db";
$root = de_storage_root() . "/backups/automated";
if (!is_dir($root) && !mkdir($root, 0700, true)) {
  throw new RuntimeException("Backup directory unavailable");
}
$lock = fopen($root . "/backup.lock", "c");
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
  exit("Backup already running\n");
}
$file = $root . "/" . $name . "-" . date("Ymd-His") . "-" . bin2hex(random_bytes(3)) . ".sql";
$partial = $file . ".partial";
$oldPassword = getenv("MYSQL_PWD");
putenv("MYSQL_PWD=" . (getenv("DRIVEEASE_DB_PASSWORD") ?: ""));
try {
  $binary = getenv("DRIVEEASE_MYSQLDUMP") ?: "C:/xampp/mysql/bin/mysqldump.exe";
  $result = de_bounded_process(
    [
      $binary,
      "--host=" . (getenv("DRIVEEASE_DB_HOST") ?: "127.0.0.1"),
      "--port=" . (getenv("DRIVEEASE_DB_PORT") ?: "3306"),
      "--user=" . (getenv("DRIVEEASE_DB_USER") ?: "root"),
      "--single-transaction",
      "--routines",
      "--triggers",
      "--events",
      "--hex-blob",
      "--result-file=" . $partial,
      $name,
    ],
    120,
    65536,
  );
  if (
    $result["reason"] !== null ||
    $result["exit_code"] !== 0 ||
    !is_file($partial) ||
    filesize($partial) < 100
  ) {
    throw new RuntimeException("Database backup failed");
  }
  if (!rename($partial, $file)) {
    throw new RuntimeException("Unable to finalize backup");
  }
  chmod($file, 0600);
  $status = [
    "ok" => true,
    "created_at" => date(DATE_ATOM),
    "file" => basename($file),
    "bytes" => filesize($file),
    "sha256" => hash_file("sha256", $file),
    "restore_verified" => false,
  ];
  file_put_contents($file . ".json", json_encode($status, JSON_PRETTY_PRINT), LOCK_EX);
  file_put_contents($root . "/latest.json", json_encode($status, JSON_PRETTY_PRINT), LOCK_EX);
  echo "Backup saved: " . basename($file) . "\n";
} catch (Throwable $e) {
  file_put_contents(
    $root . "/latest-failure.json",
    json_encode([
      "ok" => false,
      "at" => date(DATE_ATOM),
      "message" => "Backup failed; inspect scheduled job logs",
    ]),
    LOCK_EX,
  );
  throw $e;
} finally {
  putenv($oldPassword === false ? "MYSQL_PWD" : "MYSQL_PWD=" . $oldPassword);
  flock($lock, LOCK_UN);
  fclose($lock);
}

if (in_array("--verify", $argv, true)) {
  try {
    require __DIR__ . "/verify-backup.php";
  } catch (Throwable $e) {
    file_put_contents(
      $root . "/latest-failure.json",
      json_encode([
        "ok" => false,
        "at" => date(DATE_ATOM),
        "message" => "Backup restore verification failed",
      ]),
      LOCK_EX,
    );
    throw $e;
  }
}

if (in_array("--bundle", $argv, true)) {
  try {
    require __DIR__ . "/bundle-backup.php";
  } catch (Throwable $e) {
    file_put_contents(
      $root . "/latest-failure.json",
      json_encode([
        "ok" => false,
        "at" => date(DATE_ATOM),
        "message" => "Encrypted bundle or destination copy failed",
      ]),
      LOCK_EX,
    );
    throw $e;
  }
}
