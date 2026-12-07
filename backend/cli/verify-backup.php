<?php

declare(strict_types=1);
if (PHP_SAPI !== "cli") {
  exit(1);
}
require_once __DIR__ . "/../includes/connection.php";
require_once __DIR__ . "/../includes/storage.php";
require_once __DIR__ . "/../includes/bounded-process.php";
$root = realpath(de_storage_root() . "/backups/automated");
$meta = $root ? json_decode((string) file_get_contents($root . "/latest.json"), true) : null;
if (!$meta || empty($meta["file"]) || basename($meta["file"]) !== $meta["file"]) {
  throw new RuntimeException("No valid automated backup");
}
$verifyLock = fopen($root . "/backup.lock", "c");
if (!$verifyLock || !flock($verifyLock, LOCK_EX | LOCK_NB)) {
  throw new RuntimeException("Another backup or verification is running");
}
$file = $root . "/" . $meta["file"];
if (!is_file($file) || !hash_equals($meta["sha256"], hash_file("sha256", $file))) {
  throw new RuntimeException("Backup checksum does not match");
}
$pdo = de_db();
$restore = "driveease_restorecheck_" . date("YmdHis") . "_" . bin2hex(random_bytes(4));
if (!preg_match('/^driveease_restorecheck_[0-9]{14}_[a-f0-9]{8}$/D', $restore)) {
  throw new RuntimeException("Unsafe recovery database name");
}
$old = getenv("MYSQL_PWD");
putenv("MYSQL_PWD=" . (getenv("DRIVEEASE_DB_PASSWORD") ?: ""));
$created = false;
try {
  $pdo->exec("CREATE DATABASE `" . $restore . "` CHARACTER SET utf8mb4");
  $created = true;
  $command = [
    getenv("DRIVEEASE_MYSQL") ?: "C:/xampp/mysql/bin/mysql.exe",
    "--host=" . (getenv("DRIVEEASE_DB_HOST") ?: "127.0.0.1"),
    "--port=" . (getenv("DRIVEEASE_DB_PORT") ?: "3306"),
    "--user=" . (getenv("DRIVEEASE_DB_USER") ?: "root"),
    $restore,
  ];
  $result = de_bounded_process($command, 120, 65536, $file);
  if ($result["reason"] !== null || $result["exit_code"] !== 0) {
    throw new RuntimeException("Backup restore failed");
  }
  foreach (
    [
      "users",
      "vehicles",
      "reservations",
      "payments",
      "maintenance",
      "security_deposit_entries",
      "rental_extensions",
    ]
    as $table
  ) {
    $pdo->query("SELECT COUNT(*) FROM `" . $restore . "`.`" . $table . "`")->fetchColumn();
  }
  $tables = $pdo->query("SHOW TABLES FROM `" . $restore . "`")->fetchAll(PDO::FETCH_COLUMN);
  foreach ($tables as $table) {
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $table)) {
      throw new RuntimeException("Unexpected table name");
    }
    $check = $pdo->query("CHECK TABLE `" . $restore . "`.`" . $table . "`")->fetchAll();
    foreach ($check as $row) {
      if ($row["Msg_type"] === "error") {
        throw new RuntimeException("Restored table failed integrity check");
      }
    }
  }
  $meta["restore_verified"] = true;
  $meta["verified_at"] = date(DATE_ATOM);
  $meta["verified_table_count"] = count($tables);
  file_put_contents($file . ".json", json_encode($meta, JSON_PRETTY_PRINT), LOCK_EX);
  file_put_contents($root . "/latest.json", json_encode($meta, JSON_PRETTY_PRINT), LOCK_EX);
  echo "Backup restored and checked in isolated database; production data untouched." . PHP_EOL;
} finally {
  putenv($old === false ? "MYSQL_PWD" : "MYSQL_PWD=" . $old);
  if ($created) {
    $pdo->exec("DROP DATABASE `" . $restore . "`");
  }
  flock($verifyLock, LOCK_UN);
  fclose($verifyLock);
}
