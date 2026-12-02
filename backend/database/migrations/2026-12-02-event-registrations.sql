-- Adds event RSVP registrations (PR #4) to a database created before 2 Dec 2026.
-- Without this table every signed-in page fails, because the profile lookup
-- (get_student_profile in data/users.php) reads registered events.
-- Run once, e.g. in phpMyAdmin (SQL tab) or:
--   docker compose exec -T db mysql -uroot -pcampusbridge-dev campus_bridge < backend/database/migrations/2026-12-02-event-registrations.sql
-- Safe to run twice: it does nothing if the table already exists.
SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- One row per student registered for an RSVP event. The event's capacity
-- limits how many rows it can have (checked in register_for_event).
CREATE TABLE IF NOT EXISTS event_registrations (
    event_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (event_id, user_id),

    CONSTRAINT fk_event_registrations_event
        FOREIGN KEY (event_id) REFERENCES events(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_event_registrations_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,

    INDEX idx_event_registrations_user (user_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
