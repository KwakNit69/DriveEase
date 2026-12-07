-- Step 4.6: import once after the rental_inspections migration.
CREATE TABLE IF NOT EXISTS rental_return_assessments (
  assessment_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  checkout_mileage_km INT UNSIGNED NOT NULL,
  return_mileage_km INT UNSIGNED NOT NULL,
  distance_km INT UNSIGNED NOT NULL,
  checkout_fuel VARCHAR(10) NOT NULL,
  return_fuel VARCHAR(10) NOT NULL,
  mileage_charge DECIMAL(12, 2) NOT NULL DEFAULT 0,
  fuel_charge DECIMAL(12, 2) NOT NULL DEFAULT 0,
  damage_charge DECIMAL(12, 2) NOT NULL DEFAULT 0,
  total_charge DECIMAL(12, 2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  status ENUM('Proposed', 'Approved', 'Rejected') NOT NULL DEFAULT 'Proposed',
  proposed_by INT NOT NULL,
  proposed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decision_note VARCHAR(1000) NULL,
  decided_by INT NULL,
  decided_at DATETIME NULL,
  UNIQUE KEY uq_ra_reservation (reservation_id),
  KEY idx_ra_status (status),
  CONSTRAINT fk_ra_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (reservation_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
