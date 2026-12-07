<?php
// CLI task: php cron/rental-lifecycle.php (run each minute from Windows Task Scheduler).
if (PHP_SAPI !== "cli") {
  http_response_code(403);
  exit("CLI only");
}
require_once __DIR__ . "/../config/database.php";
try {
  $pdo->beginTransaction();
  $cancelled = de_auto_cancel_missed_pickups($pdo);
  $count = de_sync_due_pickups($pdo);
  $pdo->commit();
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  throw $e;
}
echo "Automatically cancelled no-shows: $cancelled. Pickup reminders checked: $count.\n";
