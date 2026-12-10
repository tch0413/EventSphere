CREATE TABLE IF NOT EXISTS event_application_images (
 application_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 image_mime VARCHAR(32) NOT NULL,
 image_data MEDIUMBLOB NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_event_application_image_application FOREIGN KEY (application_id) REFERENCES event_applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
