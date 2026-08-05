-- ============================================================
-- 007 — Key/value settings table
--
-- Editable from admin/settings.php. Values are read with
-- get_setting($key, $default) and fall back to the environment
-- defaults (config/app.php) when unset, so a missing row is
-- never fatal.
-- ============================================================
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key`   VARCHAR(80) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
