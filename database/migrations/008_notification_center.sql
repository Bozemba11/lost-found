-- ============================================================
-- 008_notification_center.sql
-- Notification Center upgrade: adds a priority level and soft-delete
-- support to the notifications table.
--
--   priority   ENUM('critical','high','medium','low')  DEFAULT 'medium'
--              Drives the priority badge and (later) delivery routing.
--   deleted_at TIMESTAMP NULL                           Soft delete so a
--              user can remove a notification without losing audit history.
--
-- Idempotent — each column is only added when missing, so this is safe
-- to re-run (fresh install from schema.sql already includes both columns).
-- ============================================================

SET @has_priority = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'notifications'
    AND COLUMN_NAME = 'priority'
);
SET @has_deleted = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'notifications'
    AND COLUMN_NAME = 'deleted_at'
);

SET @sql1 = IF(@has_priority = 0,
  'ALTER TABLE `notifications`
     ADD COLUMN `priority` ENUM(''critical'',''high'',''medium'',''low'')
       NOT NULL DEFAULT ''medium'' AFTER `type`',
  'SELECT 1');
PREPARE s1 FROM @sql1; EXECUTE s1; DEALLOCATE PREPARE s1;

SET @sql2 = IF(@has_deleted = 0,
  'ALTER TABLE `notifications`
     ADD COLUMN `deleted_at` TIMESTAMP NULL DEFAULT NULL AFTER `is_read`',
  'SELECT 1');
PREPARE s2 FROM @sql2; EXECUTE s2; DEALLOCATE PREPARE s2;
