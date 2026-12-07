<?php
require_once __DIR__ . "/maintenance-conflicts.php";
require_once __DIR__ . "/admin-functions.php";
require_once __DIR__ . "/driveease-enhancements.php";
require_once __DIR__ . "/money.php";
/**
 * Shared DriveEase reservation rules.
 * Keeps customer, staff and administrator booking logic consistent.
 */

if (!function_exists("driveease_reservation_blocking_statuses")) {
  function driveease_reservation_blocking_statuses(): array
  {
    return ["Pending", "Confirmed", "For Release", "Active"];
  }
}

function driveease_expire_pending_reservations(PDO $pdo): void
{
  /* Staff decisions only. */
}

if (!function_exists("driveease_parse_datetime_local")) {
  function driveease_parse_datetime_local(string $value): ?DateTimeImmutable
  {
    $value = trim($value);
    if ($value === "") {
      return null;
    }
    try {
      $dt = DateTimeImmutable::createFromFormat(
        "!Y-m-d\\TH:i",
        $value,
        new DateTimeZone("Asia/Manila"),
      );
      if (!$dt) {
        $dt = DateTimeImmutable::createFromFormat(
          "!Y-m-d H:i:s",
          $value,
          new DateTimeZone("Asia/Manila"),
        );
      }
      if (
        !$dt ||
        (!in_array($dt->format("Y-m-d\\TH:i"), [$value], true) &&
          $dt->format("Y-m-d H:i:s") !== $value)
      ) {
        return null;
      }
      return $dt;
    } catch (Throwable $e) {
      return null;
    }
  }
}

if (!function_exists("driveease_rental_days")) {
  function driveease_rental_days(DateTimeInterface $pickup, DateTimeInterface $dropoff): int
  {
    $seconds = $dropoff->getTimestamp() - $pickup->getTimestamp();
    return $seconds > 0 ? max(1, (int) ceil($seconds / 86400)) : 0;
  }
}

if (!function_exists("driveease_vehicle_has_overlap")) {
  function driveease_vehicle_has_overlap(
    PDO $pdo,
    int $vehicleId,
    string $pickup,
    string $dropoff,
    int $excludeReservationId = 0,
  ): bool {
    $sql = "SELECT reservation_id
                FROM reservations
                WHERE vehicle_id=?
                  AND status IN ('Pending','Confirmed','For Release','Active')
                  AND pickup_date < ?
                  AND dropoff_date > ?
                  AND NOT (status='Pending' AND expires_at IS NOT NULL AND expires_at <= CURRENT_TIMESTAMP)";
    $params = [$vehicleId, $dropoff, $pickup];
    // Skip expired Pending reservations (30-minute expiry from submission time)
    if ($excludeReservationId > 0) {
      $sql .= " AND reservation_id != ?";
      $params[] = $excludeReservationId;
    }
    $sql .= " LIMIT 1 FOR UPDATE";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn() !== false;
  }
}

if (!function_exists("driveease_get_available_vehicles")) {
  function driveease_get_available_vehicles(
    PDO $pdo,
    string $pickup = "",
    string $dropoff = "",
    int $excludeReservationId = 0,
  ): array {
    $sql = "SELECT v.vehicle_id,v.vehicle_name,v.plate_number,v.daily_rate,v.status,v.image_path,v.brand,v.model,v.year,v.seats,v.transmission,v.fuel_type,v.category_id,vc.category_name
                FROM vehicles v
                LEFT JOIN vehicle_categories vc ON v.category_id=vc.category_id
                WHERE v.status IN ('Available','Rented') AND NOT EXISTS (SELECT 1 FROM reservations overdue WHERE overdue.vehicle_id=v.vehicle_id AND overdue.status='Active' AND overdue.dropoff_date<=NOW())";
    $params = [];

    $pickupDt = driveease_parse_datetime_local($pickup);
    $dropoffDt = driveease_parse_datetime_local($dropoff);
    if ($pickupDt && $dropoffDt && $dropoffDt > $pickupDt) {
      $pickupSql = $pickupDt->format("Y-m-d H:i:s");
      $dropoffSql = $dropoffDt->format("Y-m-d H:i:s");
      $sql .=
        " AND NOT EXISTS(SELECT 1 FROM maintenance mm WHERE mm.vehicle_id=v.vehicle_id AND mm.status IN ('Pending','In Progress') AND " .
        de_maintenance_overlap_sql("mm") .
        ")";
      $params[] = $dropoffSql;
      $params[] = $pickupSql;
      $sql .= " AND NOT EXISTS (
                        SELECT 1 FROM reservations r
                        WHERE r.vehicle_id=v.vehicle_id
                          AND r.status IN ('Pending','Confirmed','For Release','Active')
                          AND r.pickup_date < ?
                          AND r.dropoff_date > ?
                          AND NOT (r.status='Pending' AND r.expires_at IS NOT NULL AND r.expires_at <= CURRENT_TIMESTAMP)";
      $params[] = $dropoffSql;
      $params[] = $pickupSql;
      // Skip expired Pending reservations (30-minute expiry from submission time)
      if ($excludeReservationId > 0) {
        $sql .= " AND r.reservation_id != ?";
        $params[] = $excludeReservationId;
      }
      $sql .= ")";
    }

    $sql .= " ORDER BY v.vehicle_name ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }
}

require_once __DIR__ . "/rental-lifecycle.php";
require_once __DIR__ . "/reservation-save.php";
function driveease_save_reservation(PDO $pdo, array $data): int
{
  return de_save_booking($pdo, $data);
}
