-- Step 4.5. Import once after the reservation status history migration.
CREATE TABLE IF NOT EXISTS rental_inspections (
  inspection_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  vehicle_id INT NOT NULL,
  inspection_type ENUM('Checkout', 'Return') NOT NULL,
  mileage_km INT UNSIGNED NOT NULL,
  fuel_level ENUM('Empty', '1/4', '1/2', '3/4', 'Full') NOT NULL,
  condition_rating ENUM('Excellent', 'Good', 'Fair', 'Damaged') NOT NULL,
  has_damage TINYINT(1) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  photo_file VARCHAR(128) NULL,
  photo_mime VARCHAR(40) NULL,
  inspected_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rental_inspection_stage (reservation_id, inspection_type),
  KEY idx_inspections_vehicle (vehicle_id),
  KEY idx_inspections_actor (inspected_by),
  CONSTRAINT fk_ri_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (reservation_id),
  CONSTRAINT fk_ri_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (vehicle_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
