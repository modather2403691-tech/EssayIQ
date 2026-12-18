-- EssayIQ: COMPLETE database setup in ONE file.
-- Contains the base schema + migrations 001, 002, 003 + demo accounts (004).
-- Import this single file in phpMyAdmin (Import tab, with no database selected).
--
-- WARNING: it DROPS and recreates the `essayiq` database, so any existing
-- local EssayIQ data is erased. That guarantees a clean, consistent schema.
--
-- Demo accounts (sign in with the email):
--   admin@essayiq.com       Admin@EssayIQ2026
--   instructor@essayiq.com  Instructor@EssayIQ2026
--   student@essayiq.com     Student@EssayIQ2026

DROP DATABASE IF EXISTS `essayiq`;

-- EssayIQ database schema for MySQL/MariaDB.
-- Import this file with phpMyAdmin or the mysql command-line client.
-- This creates an empty database schema; it does not copy local user data.

CREATE DATABASE IF NOT EXISTS `essayiq`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `essayiq`;

-- =========================================
-- 1. USERS
-- =========================================

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('student', 'instructor', 'admin') NOT NULL DEFAULT 'student',
    `google_sub` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    UNIQUE KEY `uq_users_google_sub` (`google_sub`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 2. COURSES
-- =========================================

CREATE TABLE IF NOT EXISTS `courses` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `instructor_id` INT NOT NULL,
    `course_name` VARCHAR(150) NOT NULL,
    `course_code` VARCHAR(50) DEFAULT NULL,
    `description` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_courses_instructor` (`instructor_id`),
    CONSTRAINT `fk_courses_instructor`
        FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 3. ASSIGNMENTS
-- =========================================

CREATE TABLE IF NOT EXISTS `assignments` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `instructor_id` INT NOT NULL,
    `course_id` INT DEFAULT NULL,
    `title` VARCHAR(200) NOT NULL,
    `description` TEXT NOT NULL,
    `instructions` TEXT DEFAULT NULL,
    `due_date` DATETIME DEFAULT NULL,
    `max_score` INT NOT NULL DEFAULT 100,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_assignments_instructor_id` (`instructor_id`),
    KEY `idx_assignments_course` (`course_id`),
    CONSTRAINT `fk_assignments_instructor`
        FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_assignments_course`
        FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 4. SUBMISSIONS
-- =========================================

CREATE TABLE IF NOT EXISTS `submissions` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `student_id` INT NOT NULL,
    `assignment_id` INT NOT NULL,
    `essay_text` LONGTEXT NOT NULL,
    `submitted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `status` VARCHAR(30) NOT NULL DEFAULT 'Pending',
    `grade` DECIMAL(5,2) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_submissions_student_id` (`student_id`),
    KEY `idx_submissions_assignment_id` (`assignment_id`),
    CONSTRAINT `fk_submissions_student`
        FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_submissions_assignment`
        FOREIGN KEY (`assignment_id`) REFERENCES `assignments` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 5. PASSWORD RESETS
-- =========================================

CREATE TABLE IF NOT EXISTS `password_resets` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `attempts` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_password_resets_token_hash` (`token_hash`),
    KEY `idx_password_resets_user_id` (`user_id`),
    CONSTRAINT `fk_password_resets_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 6. GRADING CRITERIA
-- =========================================

CREATE TABLE IF NOT EXISTS `grading_criteria` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `assignment_id` INT NOT NULL,
    `criterion_name` VARCHAR(100) NOT NULL,
    `weight` TINYINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_assignment_criterion` (`assignment_id`, `criterion_name`),
    CONSTRAINT `fk_grading_criteria_assignment`
        FOREIGN KEY (`assignment_id`) REFERENCES `assignments` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 7. SUBMISSION CRITERION SCORES
-- =========================================

CREATE TABLE IF NOT EXISTS `submission_criteria` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `submission_id` INT NOT NULL,
    `criterion_name` VARCHAR(100) NOT NULL,
    `score` DECIMAL(5,2) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_submission_criterion` (`submission_id`, `criterion_name`),
    CONSTRAINT `fk_submission_criteria_submission`
        FOREIGN KEY (`submission_id`) REFERENCES `submissions` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 8. FORUM POSTS
-- =========================================

CREATE TABLE IF NOT EXISTS `forum_posts` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `category` ENUM('question', 'discussion') NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `body` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_forum_posts_user` (`user_id`),
    KEY `idx_forum_posts_created` (`created_at`),
    CONSTRAINT `fk_forum_posts_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 9. FORUM REPLIES
-- =========================================

CREATE TABLE IF NOT EXISTS `forum_replies` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `post_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `body` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_forum_replies_post` (`post_id`),
    CONSTRAINT `fk_forum_replies_post`
        FOREIGN KEY (`post_id`) REFERENCES `forum_posts` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_forum_replies_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 10. FORUM POST LIKES
-- =========================================

CREATE TABLE IF NOT EXISTS `forum_post_likes` (
    `post_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`post_id`, `user_id`),
    CONSTRAINT `fk_forum_post_likes_post`
        FOREIGN KEY (`post_id`) REFERENCES `forum_posts` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_forum_post_likes_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 11. FORUM REPLY LIKES
-- =========================================

CREATE TABLE IF NOT EXISTS `forum_reply_likes` (
    `reply_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`reply_id`, `user_id`),
    CONSTRAINT `fk_forum_reply_likes_reply`
        FOREIGN KEY (`reply_id`) REFERENCES `forum_replies` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_forum_reply_likes_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================
-- 12. FORUM NOTIFICATIONS
-- =========================================

CREATE TABLE IF NOT EXISTS `forum_notifications` (
    `id` BIGINT NOT NULL AUTO_INCREMENT,
    `recipient_user_id` INT NOT NULL,
    `actor_user_id` INT NOT NULL,
    `post_id` INT NOT NULL,
    `reply_id` INT DEFAULT NULL,
    `type` ENUM('reply', 'post_like', 'reply_like') NOT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_forum_notifications_recipient` (`recipient_user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_forum_notifications_recipient`
        FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_forum_notifications_actor`
        FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_forum_notifications_post`
        FOREIGN KEY (`post_id`) REFERENCES `forum_posts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_forum_notifications_reply`
        FOREIGN KEY (`reply_id`) REFERENCES `forum_replies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- Migration 001_admin_ai_foundation
-- =====================================================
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


-- =====================================================
-- Migration 002_admin_grading_review
-- =====================================================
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


-- =====================================================
-- Migration 003_admin_two_factor
-- =====================================================
-- Add administrator authenticator-app two-factor storage.
-- Import once after migrations/001_admin_ai_foundation.sql.

USE `essayiq`;

ALTER TABLE `users`
    ADD COLUMN `two_factor_secret_encrypted` VARCHAR(255) DEFAULT NULL,
    ADD COLUMN `two_factor_enabled_at` DATETIME DEFAULT NULL;

CREATE TABLE `admin_two_factor_recovery_codes` (
    `id` BIGINT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `code_hash` CHAR(64) NOT NULL,
    `used_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_admin_2fa_recovery_user` (`user_id`, `used_at`),
    CONSTRAINT `fk_admin_2fa_recovery_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `admin_two_factor_attempts` (
    `user_id` INT NOT NULL,
    `purpose` ENUM('login', 'setup', 'disable') NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `window_started_at` DATETIME NOT NULL,
    `locked_until` DATETIME DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `purpose`),
    CONSTRAINT `fk_admin_2fa_attempt_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- Migration 004_seed_demo_accounts
-- =====================================================
-- EssayIQ demo accounts and starter content.
-- Import AFTER db.sql and migrations 001-003. Safe to run more than once.
--
-- Sign in with the EMAIL address (the login form uses email, not a username).
--
--   Role        Email                      Password
--   ----------  -------------------------  ----------------------
--   Admin       admin@essayiq.com          Admin@EssayIQ2026
--   Instructor  instructor@essayiq.com     Instructor@EssayIQ2026
--   Student     student@essayiq.com        Student@EssayIQ2026
--
-- These are DEMO credentials for a university project. Change them (or delete
-- these rows) before exposing the site to anyone else. Passwords are stored
-- only as bcrypt hashes generated with PHP password_hash().

USE `essayiq`;

INSERT INTO `users` (`name`, `email`, `password`, `role`, `account_status`, `department`) VALUES
    ('EssayIQ Administrator', 'admin@essayiq.com',
     '$2y$10$6MfEjKqy3j1TEU7ZRA3ha.quFCH.TzExMtJfuCTHiWOHYCdmKgeYm', 'admin', 'active', 'Administration'),
    ('Demo Instructor', 'instructor@essayiq.com',
     '$2y$10$SRzri4k7kZbO4FKWcSU.LuqD/psXgu10Z4ocqfzF9DUHatra4BPym', 'instructor', 'active', 'English & Academic Writing'),
    ('Demo Student', 'student@essayiq.com',
     '$2y$10$cgrcmxYTEUbNI9BCOd6nJOyj1aCvoOllNuoJw54tT.dTEC7zWfrW6', 'student', 'active', 'Academic Writing')
ON DUPLICATE KEY UPDATE
    `password` = VALUES(`password`),
    `role` = VALUES(`role`),
    `account_status` = 'active';

SET @instructor_id = (SELECT `id` FROM `users` WHERE `email` = 'instructor@essayiq.com');

-- Starter course
INSERT INTO `courses` (`instructor_id`, `course_name`, `course_code`, `description`)
SELECT @instructor_id, 'Academic Writing 101', 'AW101',
       'Foundations of clear, well-argued academic essays.'
WHERE NOT EXISTS (SELECT 1 FROM `courses` WHERE `course_code` = 'AW101');

SET @course_id = (SELECT `id` FROM `courses` WHERE `course_code` = 'AW101' LIMIT 1);

-- Starter assignments
INSERT INTO `assignments` (`instructor_id`, `course_id`, `title`, `description`, `instructions`, `due_date`, `max_score`)
SELECT @instructor_id, @course_id, 'Argumentative essay: remote learning',
       'Argue whether remote learning should replace in-person classes at university.',
       'Write 600-1000 words. State a clear thesis, give at least two supporting arguments with evidence, and address one counterargument.',
       DATE_ADD(NOW(), INTERVAL 14 DAY), 100
WHERE NOT EXISTS (SELECT 1 FROM `assignments` WHERE `title` = 'Argumentative essay: remote learning');

INSERT INTO `assignments` (`instructor_id`, `course_id`, `title`, `description`, `instructions`, `due_date`, `max_score`)
SELECT @instructor_id, @course_id, 'Personal narrative: a moment that changed how I study',
       'Write about a moment that changed how you study.',
       'Write 400-800 words with a clear opening, a turning point and a reflective ending.',
       DATE_ADD(NOW(), INTERVAL 21 DAY), 100
WHERE NOT EXISTS (SELECT 1 FROM `assignments` WHERE `title` = 'Personal narrative: a moment that changed how I study');

-- Grading criteria are intentionally not seeded: the instructor defines them per
-- assignment under Instructor > Grading Criteria.
