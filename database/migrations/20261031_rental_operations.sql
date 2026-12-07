ALTER TABLE maintenance
ADD COLUMN planned_end_date DATE NULL AFTER schedule_date;

CREATE TABLE IF NOT EXISTS rental_extensions (
  extension_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT UNSIGNED NOT NULL,
  original_dropoff DATETIME NOT NULL,
  requested_dropoff DATETIME NOT NULL,
  quoted_total DECIMAL(12, 2) NOT NULL,
  status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
  requested_by INT UNSIGNED NOT NULL,
  decided_by INT UNSIGNED NULL,
  decision_note VARCHAR(500) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  decided_at DATETIME NULL,
  KEY idx_extension_reservation (reservation_id, status),
  FOREIGN KEY (reservation_id) REFERENCES reservations (reservation_id)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS security_deposit_entries (
  entry_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT UNSIGNED NOT NULL,
  entry_type ENUM('Collected', 'Refunded') NOT NULL,
  amount DECIMAL(12, 2) NOT NULL,
  reference VARCHAR(150) NOT NULL,
  request_key VARCHAR(80) NOT NULL UNIQUE,
  recorded_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_deposit_reservation (reservation_id),
  FOREIGN KEY (reservation_id) REFERENCES reservations (reservation_id)
) ENGINE = InnoDB;

UPDATE vehicles v
SET
  status = 'Available'
WHERE
  v.status = 'Maintenance'
  AND EXISTS (
    SELECT
      1
    FROM
      maintenance m
    WHERE
      m.vehicle_id = v.vehicle_id
      AND m.status = 'Pending'
  )
  AND NOT EXISTS (
    SELECT
      1
    FROM
      maintenance m
    WHERE
      m.vehicle_id = v.vehicle_id
      AND m.status = 'In Progress'
  )
  AND NOT EXISTS (
    SELECT
      1
    FROM
      reservations r
    WHERE
      r.vehicle_id = v.vehicle_id
      AND r.status IN ('Active', 'Returned')
  );
