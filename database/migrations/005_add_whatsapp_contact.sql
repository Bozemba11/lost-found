-- ============================================================
-- 005_add_whatsapp_contact.sql
-- Adds 'whatsapp' to items.contact_preference.
--
-- The lost/found report forms offer a "WhatsApp" contact option,
-- but the column only allowed 'phone'/'email' — so choosing WhatsApp
-- was silently stored as 'phone' and later displayed as "Phone", and
-- the value was still validated as a phone number.
--
-- Extend the ENUM so the user's stated preference is preserved.
-- Idempotent: only alters when 'whatsapp' is not already a value.
-- ============================================================

SET @has_whatsapp = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'items'
    AND COLUMN_NAME = 'contact_preference'
    AND COLUMN_TYPE LIKE '%whatsapp%'
);
SET @sql = IF(@has_whatsapp = 0,
  'ALTER TABLE `items`
     MODIFY `contact_preference`
       ENUM(''phone'',''email'',''whatsapp'') NOT NULL DEFAULT ''phone''',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;