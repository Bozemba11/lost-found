-- ============================================================
-- 001_match_log_status.sql
-- Adds status tracking to match_log.
-- (Previously shipped as database/migration_match_status.sql.)
--
-- Idempotent: ADD COLUMN IF NOT EXISTS + a guarded FK so it is
-- safe to run against a database that already has these columns
-- (e.g. a fresh install from schema.sql, or a --redo re-run).
-- ============================================================

ALTER TABLE `match_log`
  ADD COLUMN IF NOT EXISTS `status`       ENUM('pending','confirmed','ignored') NOT NULL DEFAULT 'pending' AFTER `found_item_id`,
  ADD COLUMN IF NOT EXISTS `confirmed_at` DATETIME DEFAULT NULL AFTER `status`,
  ADD COLUMN IF NOT EXISTS `confirmed_by` INT UNSIGNED DEFAULT NULL AFTER `confirmed_at`;

SET @fk_exists = (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND CONSTRAINT_NAME = 'fk_match_log_confirmed'
);
SET @sql = IF(@fk_exists = 0,
  'ALTER TABLE `match_log`
     ADD CONSTRAINT `fk_match_log_confirmed`
     FOREIGN KEY (`confirmed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;