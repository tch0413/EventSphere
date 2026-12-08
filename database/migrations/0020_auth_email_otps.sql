CREATE TABLE IF NOT EXISTS auth_email_otps (
 user_id BIGINT UNSIGNED NOT NULL,
 purpose ENUM('recovery','mfa_login','mfa_enable','mfa_disable') NOT NULL,
 flow_hash CHAR(64) NOT NULL,
 credential_hash CHAR(64) NOT NULL,
 otp_hash CHAR(64) NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 sent_at DATETIME NOT NULL,
 expires_at DATETIME NOT NULL,
 verified_at DATETIME NULL,
 used_at DATETIME NULL,
 PRIMARY KEY(user_id,purpose),
 FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB;
