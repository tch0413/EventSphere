-- PROPOSAL ONLY: do not execute or place in database/migrations before approval.
-- Adds campaign metadata/rules and creator attribution while preserving existing promotion and booking rows.
-- Existing promotions receive category=other, minimum_spend=0 and manual application.
-- Creator identity is campaign metadata only; this does not add creator accounts or commissions.
--
-- Review existing percentage campaigns above 10% before approving the new checkout
-- validation; do not silently rewrite campaign values:
-- SELECT id,label,value,active FROM promotions WHERE type='percentage' AND value>10;

ALTER TABLE promotions
 ADD COLUMN description TEXT NULL AFTER label,
 ADD COLUMN campaign_category ENUM('seasonal','special_campaign','creator','welcome','anniversary','event_specific','other') NOT NULL DEFAULT 'other' AFTER description,
 ADD COLUMN creator_name VARCHAR(120) NULL AFTER campaign_category,
 ADD COLUMN creator_platform ENUM('instagram','tiktok','youtube','facebook','x','other') NULL AFTER creator_name,
 ADD COLUMN minimum_spend DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER value,
 ADD COLUMN maximum_discount DECIMAL(12,2) NULL AFTER minimum_spend,
 ADD COLUMN per_user_limit INT UNSIGNED NULL AFTER max_uses,
 ADD COLUMN application_mode ENUM('manual','automatic') NOT NULL DEFAULT 'manual' AFTER per_user_limit,
 ADD COLUMN event_category_id BIGINT UNSIGNED NULL AFTER event_id,
 ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER active,
 ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 ADD INDEX idx_promotions_category_dates(event_category_id,active,starts_at,ends_at),
 ADD INDEX idx_promotions_creator(campaign_category,creator_name),
 ADD CONSTRAINT fk_promotions_event_category FOREIGN KEY(event_category_id) REFERENCES event_categories(id),
 ADD CONSTRAINT fk_promotions_created_by FOREIGN KEY(created_by) REFERENCES users(id);

ALTER TABLE promo_redemptions
 ADD INDEX idx_promo_redemptions_user(promotion_id,user_id);
