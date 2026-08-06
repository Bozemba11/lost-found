-- ============================================================
-- 010_login_rate_limit.sql
-- Brute-force protection for the login form: tracks failed
-- attempts per (email, IP) and blocks further sign-ins once a
-- rolling window fills. Idempotent for fresh and upgraded DBs.
-- ============================================================

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`       VARCHAR(190) NOT NULL,
  `ip`          VARCHAR(45)  NOT NULL,
  `attempted_at` TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_attempts_lookup` (`email`, `ip`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
