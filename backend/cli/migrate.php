<?php

/** CLI-only migrator, resumable by individual DDL statement. */
if (PHP_SAPI !== "cli") {
  http_response_code(404);
  exit();
}
require_once __DIR__ . "/../includes/connection.php";
$pdo = de_db();
$pdo->exec(
  "CREATE TABLE IF NOT EXISTS schema_migration_steps (migration VARCHAR(150) NOT NULL,step_no INT NOT NULL,checksum CHAR(64) NOT NULL,applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(migration,step_no)) ENGINE=InnoDB",
);
if ((int) $pdo->query("SELECT GET_LOCK('driveease_schema_migrations',10)")->fetchColumn() !== 1) {
  throw new RuntimeException("Another migration is running");
}
try {
  $paths = array_filter(
    glob(dirname(__DIR__, 2) . "/database/migrations/*.sql"),
    fn($file) => basename($file) >= "20261030_workflow_foundation.sql",
  );
  sort($paths);
  foreach ($paths as $path) {
    $sql = preg_replace('/^\s*--.*$/m', "", file_get_contents($path));
    foreach (array_filter(array_map("trim", explode(";", $sql))) as $step => $statement) {
      $hash = hash("sha256", $statement);
      $name = basename($path);
      $q = $pdo->prepare(
        "SELECT checksum FROM schema_migration_steps WHERE migration=? AND step_no=?",
      );
      $q->execute([$name, $step]);
      $applied = $q->fetchColumn();
      if ($applied !== false) {
        if (!hash_equals($hash, $applied)) {
          throw new RuntimeException("Applied migration changed");
        }
        continue;
      }
      try {
        $pdo->exec($statement);
      } catch (PDOException $e) {
        if (!in_array((int) ($e->errorInfo[1] ?? 0), [1060, 1061], true)) {
          throw $e;
        }
      }
      $pdo
        ->prepare("INSERT INTO schema_migration_steps(migration,step_no,checksum) VALUES(?,?,?)")
        ->execute([$name, $step, $hash]);
      echo "Applied " . $name . " step " . $step . PHP_EOL;
    }
  }
} finally {
  $pdo->query("SELECT RELEASE_LOCK('driveease_schema_migrations')");
}
echo "Migration complete.\n";
