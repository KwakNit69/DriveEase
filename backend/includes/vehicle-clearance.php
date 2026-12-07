<?php
declare(strict_types=1);
require_once __DIR__ . "/lifecycle-service.php";
/** Called while the vehicle row is locked in the update transaction. */
function de_assert_vehicle_clearance(
  PDO $pdo,
  int $vehicleId,
  int $actorId,
  int $maintenanceId,
  string $note,
  bool $confirmed,
): void {
  if (strtolower(de_actor($pdo, $actorId)["role_name"]) !== "administrator") {
    throw new DomainException("Only administrators may clear a vehicle safety hold");
  }
  if (!$confirmed || strlen(trim($note)) < 10 || strlen($note) > 500) {
    throw new DomainException(
      "Confirm roadworthiness and enter a review note of 10–500 characters",
    );
  }
  $q = $pdo->prepare(
    "SELECT reservation_id FROM reservations WHERE vehicle_id=? AND status IN ('Active','Returned') LIMIT 1",
  );
  $q->execute([$vehicleId]);
  if ($q->fetchColumn()) {
    throw new DomainException("Resolve the active rental or returned-rental hold first");
  }
  $q = $pdo->prepare(
    "SELECT maintenance_id FROM maintenance WHERE vehicle_id=? AND (status='In Progress' OR (status='Pending' AND (schedule_date IS NULL OR schedule_date<=CURDATE()))) LIMIT 1 FOR UPDATE",
  );
  $q->execute([$vehicleId]);
  if ($q->fetchColumn()) {
    throw new DomainException("Finish or cancel current maintenance before clearing the hold");
  }
  $q = $pdo->prepare(
    "SELECT completed_date,COALESCE(updated_at,created_at) AS recorded_at FROM maintenance WHERE maintenance_id=? AND vehicle_id=? AND status='Completed' FOR UPDATE",
  );
  $q->execute([$maintenanceId, $vehicleId]);
  $repair = $q->fetch();
  if (!$repair || !$repair["completed_date"] || $repair["completed_date"] > date("Y-m-d")) {
    throw new DomainException(
      "Select completed maintenance for this car with a valid completion date",
    );
  }
  $q = $pdo->prepare(
    "SELECT MAX(created_at) FROM rental_inspections WHERE vehicle_id=? AND inspection_type='Return' AND (has_damage=1 OR condition_rating='Damaged')",
  );
  $q->execute([$vehicleId]);
  $damage = $q->fetchColumn();
  if (
    $damage &&
    ($repair["completed_date"] < substr($damage, 0, 10) || $repair["recorded_at"] < $damage)
  ) {
    throw new DomainException(
      "The maintenance evidence must be recorded after the damage inspection",
    );
  }
}
