-- ============================================================
-- Migration: Add the items-table columns required by the report
-- pages (report_lost / report_found / edit_report).
--
-- Run this against an EXISTING aru_lost_found database that was
-- created before database/schema.sql was reconciled. Without it,
-- report submissions fail with SQLSTATE[42S22] "Unknown column".
--
--   mysql -u root -p aru_lost_found < database/migration_item_columns.sql
--
-- Fresh installs don't need this — schema.sql already defines them.
-- Uses ADD COLUMN IF NOT EXISTS so it is safe to run repeatedly.
-- ============================================================

ALTER TABLE `items`
  ADD COLUMN IF NOT EXISTS `contact_preference`    ENUM('phone','email') NOT NULL DEFAULT 'phone' AFTER `image_path`,
  ADD COLUMN IF NOT EXISTS `contact_value`         VARCHAR(190) DEFAULT NULL AFTER `contact_preference`,
  ADD COLUMN IF NOT EXISTS `ownership_verification` TEXT DEFAULT NULL AFTER `contact_value`,
  ADD COLUMN IF NOT EXISTS `custody`               ENUM('kept_by_me','security_office','department_office') DEFAULT NULL AFTER `ownership_verification`;
