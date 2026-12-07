-- Import once into driveease_db using phpMyAdmin. No customer ID images, passwords, or full profile data are stored here.
CREATE TABLE IF NOT EXISTS audit_events (
  audit_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_user_id INT NOT NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(50) NOT NULL,
  entity_id INT NOT NULL,
  description VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_recent (created_at, audit_id),
  KEY idx_audit_entity (entity_type, entity_id),
  KEY idx_audit_actor (actor_user_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
