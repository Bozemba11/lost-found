-- ============================================================
-- 008 — Structured ownership verification + claim lifecycle
--
-- Weaknesses fixed by this migration:
--   1. Verification is only free-text comparison
--      → items.verification_questions (Q&A pairs set by the finder,
--        JSON) + claims.verification_answers (claimant's answers,
--        JSON) + claims.confidence_score (0–100 overlap score).
--   2. Finder removed from the process
--      → claims.finder_opinion (confirm/object/no_opinion),
--        finder_opinion_at, finder_opinion_note.
--   3. Admin can mark lost items as claimed / invalid transitions
--      → enforced server-side in helpers.review_claim(). (No schema.)
--   4. No appeal or escalation; claims can sit unreviewed
--      → claims.status gains 'appealed', plus appeal_reason /
--        appeal_decision / appeal_decision_by / appeal_decision_at,
--        and decision_due_at so cron can expire stale claims.
--   5. Admin can approve their own claim
--      → enforced server-side in review_claim(); audit trail.
-- ============================================================

-- Items: structured verification questions (JSON Q&A list) and a
-- high-value flag so the review workflow can require ownership proof.
ALTER TABLE `items`
  ADD COLUMN `verification_questions` TEXT DEFAULT NULL AFTER `ownership_verification`,
  ADD COLUMN `is_high_value` TINYINT(1) NOT NULL DEFAULT 0 AFTER `custody`;

-- Claims: structured answers, confidence score, finder opinion,
-- appeal fields, decision deadline and a new lifecycle status.
ALTER TABLE `claims`
  ADD COLUMN `verification_answers` TEXT DEFAULT NULL AFTER `proof_image`,
  ADD COLUMN `confidence_score` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `verification_answers`,
  ADD COLUMN `finder_opinion` ENUM('pending','confirm','object','no_opinion') NOT NULL DEFAULT 'pending' AFTER `confidence_score`,
  ADD COLUMN `finder_opinion_at` DATETIME DEFAULT NULL AFTER `finder_opinion`,
  ADD COLUMN `finder_opinion_note` TEXT DEFAULT NULL AFTER `finder_opinion_at`,
  ADD COLUMN `appeal_reason` TEXT DEFAULT NULL AFTER `reject_reason`,
  ADD COLUMN `appeal_decision` ENUM('none','upheld','dismissed') NOT NULL DEFAULT 'none' AFTER `appeal_reason`,
  ADD COLUMN `appeal_decision_by` INT UNSIGNED DEFAULT NULL AFTER `appeal_decision`,
  ADD COLUMN `appeal_decision_at` DATETIME DEFAULT NULL AFTER `appeal_decision_by`,
  ADD COLUMN `decision_due_at` DATETIME DEFAULT NULL AFTER `reviewed_at`,
  MODIFY COLUMN `status` ENUM('pending','approved','rejected','appealed') NOT NULL DEFAULT 'pending';