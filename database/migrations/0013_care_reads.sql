CREATE TABLE IF NOT EXISTS care_reads (
 case_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 last_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(case_id,user_id), FOREIGN KEY(case_id) REFERENCES support_cases(id), FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
