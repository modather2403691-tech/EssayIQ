-- EssayIQ Phase 2 foundation for Admin and AI features.
-- Import once after db.sql using phpMyAdmin or the MySQL client.

USE `essayiq`;

ALTER TABLE `users`
    ADD COLUMN `account_status` ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    ADD COLUMN `profile_image` VARCHAR(255) DEFAULT NULL,
    ADD COLUMN `department` VARCHAR(120) DEFAULT NULL,
    ADD COLUMN `last_login_at` DATETIME DEFAULT NULL,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

CREATE TABLE `admin_activity_logs` (
    `id` BIGINT NOT NULL AUTO_INCREMENT,
    `admin_id` INT DEFAULT NULL,
    `admin_name` VARCHAR(100) NOT NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(60) DEFAULT NULL,
    `entity_id` BIGINT DEFAULT NULL,
    `summary` TEXT NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `metadata` JSON DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_admin_activity_created_at` (`created_at`),
    KEY `idx_admin_activity_admin_id` (`admin_id`),
    KEY `idx_admin_activity_entity` (`entity_type`, `entity_id`),
    CONSTRAINT `fk_admin_activity_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `grading_runs` (
    `id` BIGINT NOT NULL AUTO_INCREMENT,
    `submission_id` INT NOT NULL,
    `graded_by` INT DEFAULT NULL,
    `status` ENUM('pending', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    `model_provider` VARCHAR(80) DEFAULT NULL,
    `model_name` VARCHAR(120) DEFAULT NULL,
    `overall_score` DECIMAL(6,2) DEFAULT NULL,
    `max_score` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
    `confidence_percent` DECIMAL(5,2) DEFAULT NULL,
    `overall_explanation` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_grading_runs_submission` (`submission_id`, `created_at`),
    KEY `idx_grading_runs_status` (`status`),
    CONSTRAINT `fk_grading_runs_submission`
        FOREIGN KEY (`submission_id`) REFERENCES `submissions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_grading_runs_grader`
        FOREIGN KEY (`graded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `grading_criterion_scores` (
    `id` BIGINT NOT NULL AUTO_INCREMENT,
    `grading_run_id` BIGINT NOT NULL,
    `criterion_key` VARCHAR(80) NOT NULL,
    `criterion_name` VARCHAR(120) NOT NULL,
    `weight_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `score` DECIMAL(6,2) NOT NULL,
    `max_score` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
    `explanation` TEXT NOT NULL,
    `evidence` TEXT DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_grading_run_criterion` (`grading_run_id`, `criterion_key`),
    CONSTRAINT `fk_criterion_scores_run`
        FOREIGN KEY (`grading_run_id`) REFERENCES `grading_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `essay_feedback_items` (
    `id` BIGINT NOT NULL AUTO_INCREMENT,
    `grading_run_id` BIGINT NOT NULL,
    `category` VARCHAR(80) NOT NULL,
    `severity` ENUM('info', 'suggestion', 'issue') NOT NULL DEFAULT 'suggestion',
    `start_offset` INT DEFAULT NULL,
    `end_offset` INT DEFAULT NULL,
    `excerpt` TEXT DEFAULT NULL,
    `explanation` TEXT NOT NULL,
    `suggestion` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_feedback_items_run` (`grading_run_id`),
    CONSTRAINT `fk_feedback_items_run`
        FOREIGN KEY (`grading_run_id`) REFERENCES `grading_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `essay_revisions` (
    `id` BIGINT NOT NULL AUTO_INCREMENT,
    `submission_id` INT NOT NULL,
    `created_by` INT DEFAULT NULL,
    `original_text` LONGTEXT NOT NULL,
    `revised_text` LONGTEXT NOT NULL,
    `change_summary` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_essay_revisions_submission` (`submission_id`, `created_at`),
    CONSTRAINT `fk_essay_revisions_submission`
        FOREIGN KEY (`submission_id`) REFERENCES `submissions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_essay_revisions_author`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `grading_runs`
    ADD COLUMN `essay_revision_id` BIGINT DEFAULT NULL,
    ADD CONSTRAINT `fk_grading_runs_revision`
        FOREIGN KEY (`essay_revision_id`) REFERENCES `essay_revisions` (`id`) ON DELETE CASCADE;

CREATE TABLE `similarity_reports` (
    `id` BIGINT NOT NULL AUTO_INCREMENT,
    `submission_id` INT NOT NULL,
    `status` ENUM('pending', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    `overall_similarity_percent` DECIMAL(5,2) DEFAULT NULL,
    `provider` VARCHAR(100) DEFAULT NULL,
    `checked_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_similarity_reports_submission` (`submission_id`, `created_at`),
    CONSTRAINT `fk_similarity_reports_submission`
        FOREIGN KEY (`submission_id`) REFERENCES `submissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `similarity_matches` (
    `id` BIGINT NOT NULL AUTO_INCREMENT,
    `similarity_report_id` BIGINT NOT NULL,
    `source_title` VARCHAR(255) NOT NULL,
    `source_url` VARCHAR(2048) DEFAULT NULL,
    `similarity_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `matched_text` MEDIUMTEXT DEFAULT NULL,
    `source_excerpt` MEDIUMTEXT DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_similarity_matches_report` (`similarity_report_id`),
    CONSTRAINT `fk_similarity_matches_report`
        FOREIGN KEY (`similarity_report_id`) REFERENCES `similarity_reports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
