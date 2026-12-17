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
