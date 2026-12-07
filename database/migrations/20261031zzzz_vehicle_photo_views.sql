ALTER TABLE vehicle_images
ADD COLUMN photo_view ENUM('Front', 'Side', 'Interior', 'Other') NOT NULL DEFAULT 'Other';
