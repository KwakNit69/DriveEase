ALTER TABLE reservations
ADD COLUMN required_deposit DECIMAL(12, 2) NOT NULL DEFAULT 0.00;

ALTER TABLE reservations
ADD COLUMN policy_snapshot TEXT NULL;
