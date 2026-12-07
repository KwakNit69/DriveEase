-- Run ONCE in phpMyAdmin, after backing up driveease_db.
-- Logs manually initiated refunds; no payment gateway is called.
CREATE TABLE IF NOT EXISTS payment_refunds (
  refund_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  payment_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12, 2) NOT NULL,
  reason VARCHAR(500) NOT NULL,
  status ENUM('Pending', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending',
  reference_no VARCHAR(100) NULL,
  created_by INT UNSIGNED NOT NULL,
  completed_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  INDEX idx_refund_payment (payment_id),
  INDEX idx_refund_status (status),
  CONSTRAINT fk_de_refund_payment FOREIGN KEY (payment_id) REFERENCES payments (payment_id),
  CONSTRAINT chk_de_refund_amount CHECK (amount > 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
