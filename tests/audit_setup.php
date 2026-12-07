<?php
/** Disposable full-browser audit installation. Never overwrites an existing DB. */
if (PHP_SAPI !== "cli") {
  exit(1);
}
$name = (string) getenv("DRIVEEASE_DB_NAME");
if (!preg_match('/^driveease_test_audit_[a-zA-Z0-9_]+$/D', $name)) {
  throw new RuntimeException("Audit database name required");
}
$pdo = new PDO("mysql:host=127.0.0.1;port=3306;charset=utf8mb4", "root", "", [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$q = $pdo->prepare("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME=?");
$q->execute([$name]);
if ($q->fetchColumn()) {
  throw new RuntimeException("Audit DB already exists; refusing to overwrite");
}
$pdo->exec("CREATE DATABASE `" . $name . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `" . $name . "`");
$pdo->exec(file_get_contents(__DIR__ . "/../database/schema.sql"));
$pdo->exec(file_get_contents(__DIR__ . "/../database/roles.sql"));
echo "Fresh schema installed into " . $name . PHP_EOL;
