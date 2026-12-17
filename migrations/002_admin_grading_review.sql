-- Add an auditable human review state for saved AI grading runs.
-- Apply once after migrations/001_admin_ai_foundation.sql.

USE `essayiq`;

ALTER TABLE `grading_runs`
    ADD COLUMN `review_status` ENUM('pending_review', 'approved', 'changes_requested')
        NOT NULL DEFAULT 'pending_review' AFTER `status`,
    ADD COLUMN `reviewed_by` INT DEFAULT NULL AFTER `review_status`,
    ADD COLUMN `reviewed_at` DATETIME DEFAULT NULL AFTER `reviewed_by`,
    ADD COLUMN `review_note` TEXT DEFAULT NULL AFTER `reviewed_at`,
    ADD KEY `idx_grading_runs_review_status` (`review_status`),
    ADD CONSTRAINT `fk_grading_runs_reviewed_by`
        FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
