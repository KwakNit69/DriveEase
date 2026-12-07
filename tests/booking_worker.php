<?php
if (
  PHP_SAPI !== "cli" ||
  !str_starts_with((string) getenv("DRIVEEASE_DB_NAME"), "driveease_test_")
) {
  exit(1);
}
require_once __DIR__ . "/../backend/includes/connection.php";
require_once __DIR__ . "/../backend/includes/reservation-functions.php";
$args = json_decode($argv[1], true);
$gate = (float) $args["gate"];
while (microtime(true) < $gate) {
  usleep(10000);
}
try {
  if (in_array($args["kind"] ?? "", ["extension_approve", "deposit_refund"], true)) {
    require_once __DIR__ . "/../backend/includes/rental-tools.php";
    $pdo = de_db();
    $pdo->beginTransaction();
    de_rental_tool_action(
      $pdo,
      (int) $args["reservation_id"],
      (int) $args["actor_id"],
      $args + ["action" => $args["kind"]],
    );
    $pdo->commit();
    $id = $args["reservation_id"];
  } elseif (($args["kind"] ?? "") === "maintenance") {
    require_once __DIR__ . "/../backend/includes/maintenance-conflicts.php";
    $pdo = de_db();
    $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT vehicle_id FROM vehicles WHERE vehicle_id=? FOR UPDATE");
    $q->execute([$args["vehicle_id"]]);
    $date = date("Y-m-d", time() + 86400);
    de_assert_maintenance_slot($pdo, (int) $args["vehicle_id"], 0, $date, "Pending");
    $pdo
      ->prepare(
        "INSERT INTO maintenance(vehicle_id,service_type,schedule_date,status) VALUES(?,'Concurrency fixture',?,'Pending')",
      )
      ->execute([$args["vehicle_id"], $date]);
    $id = (int) $pdo->lastInsertId();
    de_reconcile_vehicle($pdo, (int) $args["vehicle_id"]);
    $pdo->commit();
  } else {
    $id = driveease_save_reservation(de_db(), $args);
  }
  echo json_encode(["ok" => true, "id" => $id]);
} catch (Throwable $e) {
  echo json_encode(["ok" => false, "error" => $e->getMessage()]);
}
