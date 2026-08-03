-- ============================================================
-- 002_add_user_notification_fields.sql
-- Adds notification preference columns to users.
-- (Previously shipped as database/migration_user_notifications.sql.)
--
-- Idempotent: ADD COLUMN IF NOT EXISTS makes this safe to run
-- repeatedly (fresh install from schema.sql, or --redo re-runs).
-- ============================================================

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `notify_email`    TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_active`,
  ADD COLUMN IF NOT EXISTS `notify_whatsapp` TINYINT(1) NOT NULL DEFAULT 0 AFTER `notify_email`,
  ADD COLUMN IF NOT EXISTS `wa_api_key`      VARCHAR(255) DEFAULT NULL AFTER `phone`;