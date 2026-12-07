ALTER TABLE security_deposit_entries
MODIFY entry_type ENUM('Collected', 'Refunded', 'Applied') NOT NULL;

ALTER TABLE security_deposit_entries
ADD COLUMN reason VARCHAR(500) NULL;
