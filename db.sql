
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
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`)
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
