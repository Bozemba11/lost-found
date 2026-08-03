-- ============================================================
-- 004_add_in_custody_status.sql
-- Adds 'in_custody' to items.status so custody intake (security
-- office receives a found item) is distinguishable from a claim
-- approved and awaiting pickup ('claimed').
--
-- Idempotent: MODIFY has no `IF NOT EXISTS`, so the ALTER is only
-- run when the enum does not already contain 'in_custody'.
-- ============================================================

SET @has_in_custody = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'items'
    AND COLUMN_NAME = 'status'
    AND COLUMN_TYPE LIKE '%in_custody%'
);
SET @sql = IF(@has_in_custody = 0,
  'ALTER TABLE `items`
     MODIFY `status` ENUM(''open'',''in_custody'',''claimed'',''resolved'',''archived'')
       NOT NULL DEFAULT ''open''',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;