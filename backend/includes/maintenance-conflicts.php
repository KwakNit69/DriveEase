<?php

declare(strict_types=1);
/** Half-open rental times versus inclusive whole-day maintenance dates. */
function de_maintenance_overlap_sql(string $alias = "m"): string
{
  if (!preg_match('/^[a-z]+$/', $alias)) {
    throw new InvalidArgumentException("Invalid alias");
  }
  return "($alias.schedule_date IS NULL OR $alias.schedule_date < ?) AND ($alias.planned_end_date IS NULL OR $alias.status='In Progress' OR $alias.planned_end_date<CURDATE() OR DATE_ADD($alias.planned_end_date,INTERVAL 1 DAY)>?)";
}
function de_vehicle_maintenance_overlap(PDO $pdo, int $vehicleId, string $start, string $end): bool
{
  $q = $pdo->prepare(
    "SELECT maintenance_id FROM maintenance m WHERE m.vehicle_id=? AND m.status IN ('Pending','In Progress') AND " .
      de_maintenance_overlap_sql() .
      " LIMIT 1 FOR UPDATE",
  );
  $q->execute([$vehicleId, $end, $start]);
  return (bool) $q->fetchColumn();
}
/** Caller holds the vehicle row lock. Legacy missing end dates remain open-ended. */
function de_assert_maintenance_slot(
  PDO $pdo,
  int $vehicleId,
  int $excludeId,
  string $date,
  string $status,
  ?string $end = null,
): void {
  if ($status === "Cancelled") {
    return;
  }
  foreach ([$date, $end ?? $date] as $day) {
    $parsed = DateTimeImmutable::createFromFormat("!Y-m-d", $day);
    if (!$parsed || $parsed->format("Y-m-d") !== $day) {
      throw new DomainException("Choose valid maintenance start and end dates");
    }
  }
  if ($end !== null && $end < $date) {
    throw new DomainException("Maintenance end must be on or after the start");
  }
  $start = $date . " 00:00:00";
  $stop =
    $end === null
      ? "9999-12-31 00:00:00"
      : (new DateTimeImmutable($end))->modify("+1 day")->format("Y-m-d H:i:s");
  $q = $pdo->prepare(
    "SELECT maintenance_id FROM maintenance m WHERE vehicle_id=? AND maintenance_id<>? AND status<>'Cancelled' AND (schedule_date IS NULL OR schedule_date<?) AND ((status<>'Completed' AND planned_end_date IS NULL) OR DATE_ADD(COALESCE(planned_end_date,completed_date,schedule_date),INTERVAL 1 DAY)>?) LIMIT 1 FOR UPDATE",
  );
  $q->execute([$vehicleId, $excludeId, $stop, $start]);
  if ($q->fetchColumn()) {
    throw new DomainException(
      "This car already has maintenance during the selected dates. Edit that record instead.",
    );
  }
  if (!in_array($status, ["Pending", "In Progress"], true)) {
    return;
  }
  $q = $pdo->prepare(
    "SELECT reservation_id FROM reservations WHERE vehicle_id=? AND ((status IN ('Pending','Confirmed','For Release','Active') AND pickup_date<? AND dropoff_date>?) OR (status='Active' AND (dropoff_date<=NOW() OR ?='In Progress'))) LIMIT 1 FOR UPDATE",
  );
  $q->execute([$vehicleId, $stop, $start, $status]);
  if ($q->fetchColumn()) {
    throw new DomainException(
      "Maintenance conflicts with an existing rental. Resolve or reassign that booking first.",
    );
  }
  if ($status === "In Progress" && $date > date("Y-m-d")) {
    throw new DomainException("Maintenance cannot start before its scheduled day");
  }
}
