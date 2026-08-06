-- ============================================================
-- ARU Lost & Found — Database Schema
-- Database: aru_lost_found
--
-- Reconciles the schema with the application code:
--   items.contact_preference  (ENUM phone/email)
--   items.contact_value
--   items.ownership_verification
--   items.verification_questions     (structured finder Q&A, JSON — 008)
--   items.custody
--   items.is_high_value              (requires stricter claim verification — 008)
--   table notification_preferences
--   table password_resets
--
-- Admin panel additions:
--   users.is_active                  (toggle-active; code uses is_active, not active)
--   users.phone / notify_email / notify_whatsapp / wa_api_key  (whatsapp.php + notifier)
--   users.role 'staff'
--   items.returned_image_path       (returned-item photo proof)
--   items.returned_note / returned_at
--   items.returned_to               (who physically collected the item)
--   items.is_hidden                 (admin moderation flag — hidden from public)
--   items.status 'in_custody'       (distinct from 'claimed' — see below)
--   table settings                  (key/value admin settings, see migrations/007)
--   match_log.status / confirmed_at / confirmed_by  (migrations/001)
--   match_log.score                (weighted similarity, set by the worker)
--   table match_queue              (async match-check jobs for the cron worker)
--   claims.admin_note / reject_reason / reviewed_by / reviewed_at
--   claims.verification_answers / confidence_score   (008)
--   claims.finder_opinion(_at/_note)                 (008)
--   claims.status 'appealed' + appeal_* / decision_due_at  (008)
--   table audit_log                 (admin actions trail)
--
-- Item status semantics (one status per item, no collisions):
--   'open'       reported, awaiting action
--   'in_custody' physically received by the security office (intake),
--                NO approved claim involved
--   'claimed'    an approved claim awaits pickup/return
--   'resolved'   returned / finalized
--   'archived'   stale, auto-archived
--
-- NOTE: No user accounts are seeded here — credentials are generated
-- at install time by database/install.php (never hardcode hashes).
-- ============================================================

CREATE DATABASE IF NOT EXISTS `aru_lost_found`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_general_ci;
USE `aru_lost_found`;

SET FOREIGN_KEY_CHECKS = 0;
-- Legacy tables from an earlier schema revision (no longer used by the app)
DROP TABLE IF EXISTS `custody_log`;
DROP TABLE IF EXISTS `messages`;
DROP TABLE IF EXISTS `audit_log`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `notification_preferences`;
DROP TABLE IF EXISTS `claims`;
DROP TABLE IF EXISTS `match_log`;
DROP TABLE IF EXISTS `match_queue`;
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
  `role` ENUM('student','staff','security','admin') NOT NULL DEFAULT 'student',
  `student_id` VARCHAR(40) DEFAULT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `notify_email` TINYINT(1) NOT NULL DEFAULT 1,
  `notify_whatsapp` TINYINT(1) NOT NULL DEFAULT 0,
  `wa_api_key` VARCHAR(255) DEFAULT NULL,
  `telegram_chat_id` VARCHAR(64) DEFAULT NULL,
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
-- contact_preference now also allows 'whatsapp' (see 005 migration).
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
  `contact_preference` ENUM('phone','email','whatsapp') NOT NULL DEFAULT 'phone',
  `contact_value` VARCHAR(190) DEFAULT NULL,
  `ownership_verification` TEXT DEFAULT NULL,
  `verification_questions` TEXT DEFAULT NULL,
  `custody` ENUM('kept_by_me','security_office','department_office') DEFAULT NULL,
  `is_high_value` TINYINT(1) NOT NULL DEFAULT 0,
  `returned_image_path` VARCHAR(190) DEFAULT NULL,
  `returned_note` TEXT DEFAULT NULL,
  `returned_at` DATETIME DEFAULT NULL,
  `returned_to` VARCHAR(120) DEFAULT NULL,
  `status` ENUM('open','in_custody','claimed','resolved','archived') NOT NULL DEFAULT 'open',
  `is_hidden` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_items_user_id` (`user_id`),
  KEY `idx_items_category_id` (`category_id`),
  KEY `idx_items_location_id` (`location_id`),
  KEY `idx_items_status` (`status`),
  KEY `idx_items_type_status` (`type`,`status`),
  KEY `idx_items_status_created` (`status`,`created_at`),
  KEY `idx_items_status_type_created` (`status`,`type`,`created_at`),
  FULLTEXT KEY `ft_items_search` (`title`,`description`),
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
  `status` ENUM('pending','confirmed','ignored') NOT NULL DEFAULT 'pending',
  `score` INT NOT NULL DEFAULT 0,
  `confirmed_at` DATETIME DEFAULT NULL,
  `confirmed_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_match_log_pair` (`lost_item_id`,`found_item_id`),
  CONSTRAINT `fk_match_log_lost` FOREIGN KEY (`lost_item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_match_log_found` FOREIGN KEY (`found_item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_match_log_confirmed` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- match_queue — async match-check jobs. Reports enqueue the new
-- item; api/process_matches.php (cron) drains the queue in the
-- background so report submission never blocks on matching/email.
-- ------------------------------------------------------------
CREATE TABLE `match_queue` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id` INT UNSIGNED NOT NULL,
  `queued_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `processed_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_match_queue_item` (`item_id`),
  KEY `idx_match_queue_pending` (`processed_at`),
  CONSTRAINT `fk_match_queue_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE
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
  `verification_answers` TEXT DEFAULT NULL,
  `confidence_score` INT UNSIGNED NOT NULL DEFAULT 0,
  `finder_opinion` ENUM('pending','confirm','object','no_opinion') NOT NULL DEFAULT 'pending',
  `finder_opinion_at` DATETIME DEFAULT NULL,
  `finder_opinion_note` TEXT DEFAULT NULL,
  `status` ENUM('pending','approved','rejected','appealed') NOT NULL DEFAULT 'pending',
  `reference_code` VARCHAR(40) DEFAULT NULL,
  `admin_note` TEXT DEFAULT NULL,
  `reject_reason` VARCHAR(255) DEFAULT NULL,
  `appeal_reason` TEXT DEFAULT NULL,
  `appeal_decision` ENUM('none','upheld','dismissed') NOT NULL DEFAULT 'none',
  `appeal_decision_by` INT UNSIGNED DEFAULT NULL,
  `appeal_decision_at` DATETIME DEFAULT NULL,
  `reviewed_by` INT UNSIGNED DEFAULT NULL,
  `reviewed_at` DATETIME DEFAULT NULL,
  `decision_due_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_claims_item_id` (`item_id`),
  KEY `idx_claims_item_status` (`item_id`,`status`),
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
  `priority` ENUM('critical','high','medium','low') NOT NULL DEFAULT 'medium',
  `message` TEXT NOT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user` (`user_id`,`is_read`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- notification_preferences
-- Backed by pages/notification_settings.php + includes/helpers.php
-- (get_notification_prefs / save_notification_prefs).
-- community_broadcasts / priority_items / frequency were removed
-- as dead prefs (see 006 migration).
-- ------------------------------------------------------------
CREATE TABLE `notification_preferences` (
  `user_id` INT UNSIGNED NOT NULL,
  `in_app` TINYINT(1) NOT NULL DEFAULT 1,
  `email` TINYINT(1) NOT NULL DEFAULT 1,
  `whatsapp` TINYINT(1) NOT NULL DEFAULT 0,
  `telegram` TINYINT(1) NOT NULL DEFAULT 0,
  `potential_matches` TINYINT(1) NOT NULL DEFAULT 1,
  `claims_updates` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_notif_prefs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- password_resets
-- Backed by auth/forgot_password.php + auth/reset_password.php.
-- Evolved from a runtime-created table to part of the schema.
-- ------------------------------------------------------------
CREATE TABLE `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(190) NOT NULL,
  `token` VARCHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token`),
  KEY `idx_password_resets_email` (`email`),
  KEY `idx_password_resets_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- SEED DATA (import once after first schema load)
-- ============================================================

-- Categories (ids match the quick-category chips in report_lost/report_found)
INSERT INTO `categories` (`id`, `name`, `icon`) VALUES
  (1, 'Electronics',            'ti ti-device-mobile'),
  (2, 'ID & Documents',         'ti ti-id'),
  (3, 'Accessories & Jewelry',  'ti ti-crown'),
  (4, 'Keys',                   'ti ti-key'),
  (5, 'Bags & Backpacks',       'ti ti-backpack'),
  (6, 'Clothing',               'ti ti-shirt'),
  (7, 'Wallets & Purses',       'ti ti-wallet'),
  (8, 'Books & Stationery',     'ti ti-book'),
  (9, 'Other',                  'ti ti-box');

-- Campus locations
INSERT INTO `locations` (`id`, `name`) VALUES
  (1,  'Main Library'),
  (2,  'Main Cafeteria'),
  (3,  'Lecture Block A'),
  (4,  'Lecture Block B'),
  (5,  'Sports Ground'),
  (6,  'Hostel A'),
  (7,  'Hostel B'),
  (8,  'Campus Bus Stop'),
  (9,  'Admin Block'),
  (10, 'Science Laboratories'),
  (11, 'Computer Laboratory'),
  (12, 'University Clinic');

-- Admin & Security accounts are NOT seeded here.
-- Run: php database/install.php
-- It creates the admin + security users with password_hash() of the
-- passwords you provide (via ADMIN_PASSWORD / SECURITY_PASSWORD env or
-- an interactive prompt), so no usable credential ever ships in the repo.

-- ------------------------------------------------------------
-- settings
-- Key/value configuration editable from admin/settings.php.
-- Values fall back to the environment defaults when unset.
-- ------------------------------------------------------------
CREATE TABLE `settings` (
  `setting_key`   VARCHAR(80) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `telegram_pair_codes` (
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

-- ------------------------------------------------------------
-- audit_log
-- Trail of admin actions: claim reviews, item custody/return,
-- category/location changes, user role/active toggles, deletes.
-- ------------------------------------------------------------
CREATE TABLE `audit_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(60) NOT NULL,
  `entity_type` VARCHAR(40) NOT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `details` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
