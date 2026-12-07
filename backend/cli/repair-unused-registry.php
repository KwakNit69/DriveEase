<?php

declare(strict_types=1);
/** One-time, narrowly scoped recovery. Never used by HTTP or scheduled jobs. */
if (PHP_SAPI !== "cli" || !in_array("--repair-unused-registry", $argv, true)) {
  exit("Explicit --repair-unused-registry flag required.\n");
}
require_once __DIR__ . "/../includes/connection.php";
require_once __DIR__ . "/../includes/storage.php";
$pdo = de_db();
$versioned = $pdo
  ->query(
    "SELECT TABLE_SCHEMA,TABLE_NAME FROM information_schema.TABLES WHERE TABLE_TYPE='SYSTEM VERSIONED' OR CREATE_OPTIONS LIKE '%version%'",
  )
  ->fetchAll();
if (
  $versioned ||
  $pdo->query("SHOW SLAVE STATUS")->fetch() ||
  (int) $pdo->query("SELECT @@global.log_bin")->fetchColumn() !== 0
) {
  throw new RuntimeException(
    "Versioning or replication dependencies need DBA review; no changes made",
  );
}
$check = $pdo->query("CHECK TABLE mysql.transaction_registry")->fetchAll();
if (count($check) === 1 && strtoupper((string) $check[0]["Msg_text"]) === "OK") {
  exit("Registry already healthy; no changes made.\n");
}
$definition = file_get_contents("C:/xampp/mysql/share/mysql_system_tables.sql");
if (!preg_match('~SET @create_transaction_registry="(.*?)";~s', $definition, $match)) {
  throw new RuntimeException("Bundled registry definition not found");
}
$sql = str_replace(
  "CREATE TABLE IF NOT EXISTS transaction_registry",
  "CREATE TABLE mysql.transaction_registry",
  $match[1],
);
if (!str_starts_with($sql, "CREATE TABLE mysql.transaction_registry (")) {
  throw new RuntimeException("Unexpected registry definition");
}
$evidence = de_storage_root() . "/backups/registry-evidence-" . date("Ymd-His");
if (!mkdir($evidence, 0700, true)) {
  throw new RuntimeException("Evidence directory unavailable");
}
foreach (["frm", "ibd"] as $extension) {
  $source = "C:/xampp/mysql/data/mysql/transaction_registry." . $extension;
  if (is_file($source) && !copy($source, $evidence . "/transaction_registry." . $extension)) {
    throw new RuntimeException("Unable to preserve registry file");
  }
}
file_put_contents(
  $evidence . "/README.txt",
  "Forensic copies of already unreadable system-table files while the server was running. Not a consistent database backup. No dependent system-versioned tables or replication were reported.\n",
);
file_put_contents($evidence . "/definition.sql", $sql . ";\n");
$mode = $pdo->query("SELECT @@SESSION.sql_mode")->fetchColumn();
try {
  $pdo->exec("SET SESSION sql_mode=''");
  $pdo->exec("DROP TABLE IF EXISTS mysql.transaction_registry");
  $pdo->exec($sql);
  $rows = $pdo->query("CHECK TABLE mysql.transaction_registry")->fetchAll();
  foreach ($rows as $row) {
    if ($row["Msg_type"] === "error" || $row["Msg_text"] !== "OK") {
      throw new RuntimeException("Registry did not pass integrity check");
    }
  }
  $pdo->query("SELECT COUNT(*) FROM mysql.transaction_registry")->fetchColumn();
  echo "Unused registry rebuilt from the bundled definition; integrity/read checks pass. MySQL was not stopped.\n";
} finally {
  $pdo->exec("SET SESSION sql_mode=" . $pdo->quote((string) $mode));
}
