-- ============================================================
-- 007_saved_searches.sql
-- Adds saved-search subscriptions so users can be notified when a
-- new item matches a search they care about ("notify me about X").
--
-- Each row stores the search criteria a user wants to watch. The
-- match worker (api/process_matches.php) compares newly reported
-- items against active saved searches and creates an in-app
-- notification for each matching subscriber.
-- ============================================================

CREATE TABLE IF NOT EXISTS `saved_searches` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `label`      VARCHAR(190) DEFAULT NULL,
  `q`          VARCHAR(190) DEFAULT NULL,
  `type`       ENUM('lost','found') DEFAULT NULL,
  `category_id` INT UNSIGNED DEFAULT NULL,
  `location_id` INT UNSIGNED DEFAULT NULL,
  `active`     TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_saved_searches_user` (`user_id`),
  CONSTRAINT `fk_saved_searches_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;