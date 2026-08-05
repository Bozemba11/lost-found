-- ============================================================
-- 006_add_search_perf.sql
-- Search / browse performance indexes.
--
-- 1. FULLTEXT on items(title, description) so the browse query can
--    use MATCH ... AGAINST instead of a 4-way %LIKE% full scan.
--    The boolean-mode parser is fine with the >=4 char keywords the
--    rest of the app already assumes (see helpers::match_keywords).
-- 2. Composite covering indexes for the most common browse filters:
--      type + status            (the default "open" filter)
--      status + created_at      (recent-items strips + count query)
--
-- Idempotent: each ALTER is guarded via information_schema so the
-- migration can be re-run (--redo) without erroring.
-- ============================================================

SET @has_ft = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'items' AND INDEX_NAME = 'ft_items_search'
);
SET @sql = IF(@has_ft = 0,
  'ALTER TABLE `items` ADD FULLTEXT KEY `ft_items_search` (`title`,`description`)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_ts = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'items' AND INDEX_NAME = 'idx_items_type_status'
);
SET @sql = IF(@has_ts = 0,
  'ALTER TABLE `items` ADD KEY `idx_items_type_status` (`type`,`status`)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_sc = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'items' AND INDEX_NAME = 'idx_items_status_created'
);
SET @sql = IF(@has_sc = 0,
  'ALTER TABLE `items` ADD KEY `idx_items_status_created` (`status`,`created_at`)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
