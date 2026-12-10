CREATE TABLE IF NOT EXISTS external_login_identities (
 user_id BIGINT UNSIGNED NOT NULL,
 provider ENUM('google','microsoft','apple') NOT NULL,
 identity_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (user_id,provider),
 UNIQUE KEY uq_external_provider_identity (provider,identity_hash),
 CONSTRAINT fk_external_login_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
