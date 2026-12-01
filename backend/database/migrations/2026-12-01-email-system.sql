-- ---------------------------------------------------------------------
-- Upgrade an EXISTING CampusBridge database for the email system
-- (password reset by email + deadline reminder emails).
-- New databases do not need this: the same tables are in schema.sql.
--
-- Docker:  docker compose exec -T db mysql -uroot -pcampusbridge-dev campus_bridge < backend/database/migrations/2026-12-01-email-system.sql
-- AMPPS:   phpMyAdmin > campus_bridge > Import this file.
-- ---------------------------------------------------------------------

-- One row per "forgot password" link we emailed. We store only a SHA-256 hash of the secret
-- token, never the token itself, so a leaked database cannot be used to reset anyone's password.
CREATE TABLE password_resets (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    token_hash CHAR(64)     NOT NULL UNIQUE,
    expires_at DATETIME     NOT NULL,
    used_at    DATETIME     NULL COMMENT 'Set when the link is used, so it works only once',
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    INDEX idx_password_resets_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Remembers which deadline reminders were already emailed, so nobody gets the same one twice.
CREATE TABLE reminder_log (
    user_id        INT UNSIGNED NOT NULL,
    opportunity_id INT UNSIGNED NOT NULL,
    stage          ENUM('three-days','one-day') NOT NULL,
    sent_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, opportunity_id, stage),
    FOREIGN KEY (user_id)        REFERENCES users (id)         ON DELETE CASCADE,
    FOREIGN KEY (opportunity_id) REFERENCES opportunities (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
