-- ============================================================
-- 003_create_password_resets.sql
-- Adds the password_resets table used by auth/forgot_password.php.
-- Previously created at runtime; now part of the schema.
-- (DROP first so it supersedes the old runtime-created shape.)
-- ============================================================

DROP TABLE IF EXISTS `password_resets`;

CREATE TABLE `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(190) NOT NULL,
  `token` VARCHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token`),
  KEY `idx_password_resets_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;