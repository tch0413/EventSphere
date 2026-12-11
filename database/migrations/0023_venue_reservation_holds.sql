CREATE TABLE IF NOT EXISTS venue_reservation_holds (
 application_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 venue_id BIGINT UNSIGNED NOT NULL, start_at DATETIME NOT NULL, end_at DATETIME NOT NULL,
 expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(application_id) REFERENCES event_applications(id), FOREIGN KEY(venue_id) REFERENCES venues(id),
 INDEX es_hold_overlap(venue_id,start_at,end_at,expires_at), INDEX es_hold_expiry(expires_at), CHECK(end_at>start_at)
) ENGINE=InnoDB;
