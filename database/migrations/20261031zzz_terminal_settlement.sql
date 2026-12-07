CREATE TABLE IF NOT EXISTS rental_terminal_settlements (
  settlement_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT UNSIGNED NOT NULL UNIQUE,
  rental_charge DECIMAL(12, 2) NOT NULL,
  original_rental_amount DECIMAL(12, 2) NOT NULL,
  reason VARCHAR(1000) NOT NULL,
  decided_by INT UNSIGNED NOT NULL,
  decided_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reservation_id) REFERENCES reservations (reservation_id)
) ENGINE = InnoDB;
