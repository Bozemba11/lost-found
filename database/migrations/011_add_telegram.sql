-- ============================================================
-- 011_add_telegram.sql
-- Server-side Telegram bot alerts.
--
--   * users.telegram_chat_id         — the user's Telegram chat id,
--                                      set when they link their account
--                                      via the bot pairing flow.
--   * notification_preferences.telegram — opt-in channel toggle
--   * telegram_pair_codes            — single-use, expiring codes that
--                                      prove a Telegram chat belongs to
--                                      an account ("/start CODE" flow).
-- ============================================================

ALTER TABLE `users`
  ADD COLUMN `telegram_chat_id` VARCHAR(64) DEFAULT NULL AFTER `wa_api_key`;

ALTER TABLE `notification_preferences`
  ADD COLUMN `telegram` TINYINT(1) NOT NULL DEFAULT 0 AFTER `whatsapp`;

CREATE TABLE IF NOT EXISTS `telegram_pair_codes` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `code`       VARCHAR(32) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used`       TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tpc_code` (`code`),
  KEY `idx_tpc_user` (`user_id`),
  CONSTRAINT `fk_tpc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
