ALTER TABLE user_roles ADD COLUMN IF NOT EXISTS account_code VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NULL, ADD UNIQUE INDEX IF NOT EXISTS uq_user_roles_account_code (account_code);
