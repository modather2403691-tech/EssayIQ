-- Add Google identity linking for Google OAuth login and signup.
-- Apply once after migrations/003_admin_two_factor.sql.

USE `essayiq`;

ALTER TABLE `users`
    ADD COLUMN `google_sub` VARCHAR(255) DEFAULT NULL,
    ADD UNIQUE KEY `uq_users_google_sub` (`google_sub`);