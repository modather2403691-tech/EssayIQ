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
