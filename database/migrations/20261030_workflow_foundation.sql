-- Apply once through backend/cli/migrate.php after a full backup. DDL auto-commits.
ALTER TABLE reservations
MODIFY status ENUM(
  'Pending',
  'Confirmed',
  'For Release',
  'Active',
  'Returned',
  'Completed',
  'Cancelled',
  'Rejected',
  'No Show'
) NOT NULL DEFAULT 'Pending';

ALTER TABLE vehicles
MODIFY status ENUM(
  'Available',
  'Rented',
  'Maintenance',
  'Unavailable',
  'Retired'
) NOT NULL DEFAULT 'Available';

ALTER TABLE reservations
ADD COLUMN daily_rate_snapshot DECIMAL(12, 2) NULL;

ALTER TABLE reservations
ADD COLUMN checked_in_at DATETIME NULL;

ALTER TABLE reservations
ADD COLUMN checked_in_by INT UNSIGNED NULL;

ALTER TABLE reservations
ADD COLUMN agreement_accepted_at DATETIME NULL;

ALTER TABLE reservations
ADD COLUMN agreement_reference VARCHAR(200) NULL;

ALTER TABLE reservations
ADD COLUMN released_at DATETIME NULL;

ALTER TABLE reservations
ADD COLUMN released_by INT UNSIGNED NULL;

ALTER TABLE reservations
ADD COLUMN returned_at DATETIME NULL;

ALTER TABLE reservations
ADD COLUMN returned_by INT UNSIGNED NULL;

ALTER TABLE reservations
ADD COLUMN request_key VARCHAR(80) NULL;

ALTER TABLE reservations
ADD UNIQUE KEY uq_reservation_request (request_key);

ALTER TABLE reservations
ADD KEY idx_vehicle_booking_interval (vehicle_id, status, pickup_date, dropoff_date);

ALTER TABLE reservations
ADD KEY idx_customer_open_booking (customer_id, status);

ALTER TABLE payments
ADD COLUMN request_key VARCHAR(80) NULL;

ALTER TABLE payments
ADD UNIQUE KEY uq_payment_request (request_key);

ALTER TABLE notifications
ADD COLUMN event_key VARCHAR(160) NULL;

ALTER TABLE notifications
ADD UNIQUE KEY uq_notification_event (user_id, event_key);

CREATE TABLE IF NOT EXISTS auth_login_attempts (
  attempt_key CHAR(64) NOT NULL PRIMARY KEY,
  failures INT UNSIGNED NOT NULL DEFAULT 0,
  window_started DATETIME NOT NULL,
  blocked_until DATETIME NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
