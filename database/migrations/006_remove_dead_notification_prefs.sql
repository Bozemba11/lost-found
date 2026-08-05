-- ============================================================
-- 006_remove_dead_notification_prefs.sql
-- Drops notification_preferences columns that no code uses:
--   community_broadcasts, priority_items, frequency
-- (the app never sends broadcast/priority emails, and all sends are
-- realtime — the frequency selector was wired to nothing).
-- ============================================================

SET @has_comm = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'notification_preferences'
    AND COLUMN_NAME = 'community_broadcasts'
);
SET @has_priority = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'notification_preferences'
    AND COLUMN_NAME = 'priority_items'
);
SET @has_frequency = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'notification_preferences'
    AND COLUMN_NAME = 'frequency'
);
SET @sql = IF(@has_comm + @has_priority + @has_frequency > 0,
  'ALTER TABLE `notification_preferences`
     DROP COLUMN IF EXISTS `community_broadcasts`,
     DROP COLUMN IF EXISTS `priority_items`,
     DROP COLUMN IF EXISTS `frequency`',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;