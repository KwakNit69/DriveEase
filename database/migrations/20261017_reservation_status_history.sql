-- Import once using phpMyAdmin; existing reservations do not have backfilled history.
CREATE TABLE IF NOT EXISTS reservation_status_history (
  history_id INT AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  old_status VARCHAR(32) NOT NULL,
  new_status VARCHAR(32) NOT NULL,
  changed_by INT NULL,
  note VARCHAR(500) NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_reservation_status_history (reservation_id, history_id),
  KEY idx_rsh_actor (changed_by)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
