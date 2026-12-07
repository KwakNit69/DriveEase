-- Add expires_at column to reservations table for booking expiration
ALTER TABLE `reservations`
ADD COLUMN `expires_at` datetime DEFAULT NULL AFTER `dropoff_location`;
