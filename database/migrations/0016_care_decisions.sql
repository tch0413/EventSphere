CREATE TABLE IF NOT EXISTS care_decisions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, case_id BIGINT UNSIGNED NOT NULL,
 round_no TINYINT UNSIGNED NOT NULL, outcome VARCHAR(32) NOT NULL, explanation TEXT NOT NULL,
 proposed_by BIGINT UNSIGNED NOT NULL, reviewed_by BIGINT UNSIGNED NULL,
 state ENUM('pending_review','final','declined') NOT NULL,
 linked_refund_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 finalized_at DATETIME NULL, FOREIGN KEY(case_id) REFERENCES support_cases(id),
 FOREIGN KEY(proposed_by) REFERENCES users(id), FOREIGN KEY(reviewed_by) REFERENCES users(id),
 FOREIGN KEY(linked_refund_id) REFERENCES support_cases(id), INDEX(case_id,round_no,state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
