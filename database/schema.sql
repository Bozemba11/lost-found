-- ============================================================
-- ARU Lost & Found — Database Schema
-- Database: aru_lost_found
--
-- Reconciles the schema with the application code:
--   items.contact_preference  (ENUM phone/email)
--   items.contact_value
--   items.ownership_verification
--   items.custody
--   table notification_preferences
-- ============================================================

CREATE DATABASE IF NOT EXISTS `aru_lost_found`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_general_ci;
USE `aru_lost_found`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `notification_preferences`;
DROP TABLE IF EXISTS `claims`;
DROP TABLE IF EXISTS `match_log`;
DROP TABLE IF EXISTS `items`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `locations`;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- users
-- ------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('student','security','admin') NOT NULL DEFAULT 'student',
  `student_id` VARCHAR(40) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- categories
-- ------------------------------------------------------------
CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `icon` VARCHAR(120) NOT NULL DEFAULT 'ti-box',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- locations
-- ------------------------------------------------------------
CREATE TABLE `locations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_locations_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- items
-- NOTE: contact_preference, contact_value, ownership_verification
-- and custody were missing from the schema; the code (report_lost,
-- report_found, edit_report, my_reports, item_detail, admin) uses them.
-- ------------------------------------------------------------
CREATE TABLE `items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `type` ENUM('lost','found') NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `location_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(190) NOT NULL,
  `description` TEXT NOT NULL,
  `date_occurred` DATE NOT NULL,
  `image_path` VARCHAR(190) DEFAULT NULL,
  `contact_preference` ENUM('phone','email') NOT NULL DEFAULT 'phone',
  `contact_value` VARCHAR(190) DEFAULT NULL,
  `ownership_verification` TEXT DEFAULT NULL,
  `custody` ENUM('kept_by_me','security_office','department_office') DEFAULT NULL,
  `status` ENUM('open','claimed','resolved','archived') NOT NULL DEFAULT 'open',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_items_user_id` (`user_id`),
  KEY `idx_items_category_id` (`category_id`),
  KEY `idx_items_location_id` (`location_id`),
  KEY `idx_items_status` (`status`),
  CONSTRAINT `fk_items_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_items_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  CONSTRAINT `fk_items_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- match_log (dedup for auto match notifications)
-- ------------------------------------------------------------
CREATE TABLE `match_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `lost_item_id` INT UNSIGNED NOT NULL,
  `found_item_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_match_log_pair` (`lost_item_id`,`found_item_id`),
  CONSTRAINT `fk_match_log_lost` FOREIGN KEY (`lost_item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_match_log_found` FOREIGN KEY (`found_item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- claims
-- ------------------------------------------------------------
CREATE TABLE `claims` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id` INT UNSIGNED NOT NULL,
  `claimant_id` INT UNSIGNED NOT NULL,
  `proof_description` TEXT NOT NULL,
  `proof_image` VARCHAR(190) DEFAULT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reference_code` VARCHAR(40) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_claims_item_id` (`item_id`),
  KEY `idx_claims_claimant_id` (`claimant_id`),
  KEY `idx_claims_status` (`status`),
  CONSTRAINT `fk_claims_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_claims_claimant` FOREIGN KEY (`claimant_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- notifications
-- ------------------------------------------------------------
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `type` VARCHAR(40) NOT NULL DEFAULT 'general',
  `message` TEXT NOT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user` (`user_id`,`is_read`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- notification_preferences
-- Backed by pages/notification_settings.php + includes/helpers.php
-- (get_notification_prefs / save_notification_prefs).
-- ------------------------------------------------------------
CREATE TABLE `notification_preferences` (
  `user_id` INT UNSIGNED NOT NULL,
  `in_app` TINYINT(1) NOT NULL DEFAULT 1,
  `email` TINYINT(1) NOT NULL DEFAULT 1,
  `whatsapp` TINYINT(1) NOT NULL DEFAULT 0,
  `community_broadcasts` TINYINT(1) NOT NULL DEFAULT 1,
  `priority_items` TINYINT(1) NOT NULL DEFAULT 1,
  `potential_matches` TINYINT(1) NOT NULL DEFAULT 1,
  `claims_updates` TINYINT(1) NOT NULL DEFAULT 1,
  `frequency` ENUM('realtime','daily','weekly') NOT NULL DEFAULT 'realtime',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_notif_prefs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
