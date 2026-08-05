-- ============================================================
-- 006 — Item moderation + return recipient tracking
--
-- is_hidden:  admin moderation flag. Hidden items are excluded
--             from every public surface (browse, home, detail
--             for non-owners, stats, match scans) but remain
--             visible to admins and the reporter.
-- returned_to: name of the person who physically collected an
--             item at resolution. Required when an item is
--             resolved WITHOUT an approved claim (e.g. a found
--             item held in security custody with no claimant),
--             so every resolution records who received it.
-- ============================================================
ALTER TABLE `items`
  ADD COLUMN `is_hidden` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN `returned_to` VARCHAR(120) DEFAULT NULL AFTER `returned_at`;
