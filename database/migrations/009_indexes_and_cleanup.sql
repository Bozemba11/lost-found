-- ============================================================
-- 009_indexes_and_cleanup.sql
-- Closes the gaps flagged in the DB review:
--
-- 1. items: covering index for the hot browse filters
--    (status + optional type, ordered by created_at).
--    Default browse is `WHERE is_hidden=0 AND status='open'
--    ORDER BY created_at DESC`; the type filter adds `type=?`.
--    (status,type,created_at) serves both. FULLTEXT + the
--    (type,status)/(status,created_at) indexes already exist.
-- 2. claims: composite (item_id, status) for the item-centric
--    checks in item_detail.php (duplicate claim / approved claim)
--    and admin "claims for an item" queries.
-- 3. password_resets: index on expires_at so the nightly purge
--    (added to api/archive_stale.php) is a seek, not a scan.
--
-- Idempotent: each index is guarded via information_schema so the
-- migration can be re-run (--redo) without erroring.
-- ============================================================

SET @has_stc = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'items' AND INDEX_NAME = 'idx_items_status_type_created'
);
SET @sql = IF(@has_stc = 0,
  'ALTER TABLE `items` ADD KEY `idx_items_status_type_created` (`status`,`type`,`created_at`)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_ist = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'claims' AND INDEX_NAME = 'idx_claims_item_status'
);
SET @sql = IF(@has_ist = 0,
  'ALTER TABLE `claims` ADD KEY `idx_claims_item_status` (`item_id`,`status`)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_pre = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'password_resets' AND INDEX_NAME = 'idx_password_resets_expires'
);
SET @sql = IF(@has_pre = 0,
  'ALTER TABLE `password_resets` ADD KEY `idx_password_resets_expires` (`expires_at`)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
