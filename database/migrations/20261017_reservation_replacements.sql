-- Import once if the reservation_replacements table does not already exist.
CREATE TABLE IF NOT EXISTS reservation_replacements (
  replacement_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  original_vehicle_id INT NOT NULL,
  proposed_vehicle_id INT NOT NULL,
  proposed_by INT NOT NULL,
  reason VARCHAR(500) NOT NULL,
  status ENUM('Proposed', 'Accepted', 'Rejected') NOT NULL DEFAULT 'Proposed',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  responded_at DATETIME NULL,
  INDEX idx_replacement_reservation (reservation_id, status),
  CONSTRAINT fk_de_replacement_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (reservation_id),
  CONSTRAINT fk_de_replacement_original FOREIGN KEY (original_vehicle_id) REFERENCES vehicles (vehicle_id),
  CONSTRAINT fk_de_replacement_proposed FOREIGN KEY (proposed_vehicle_id) REFERENCES vehicles (vehicle_id),
  CONSTRAINT fk_de_replacement_staff FOREIGN KEY (proposed_by) REFERENCES users (user_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
