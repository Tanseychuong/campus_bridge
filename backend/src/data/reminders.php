<?php
/**
 * Deadline reminders: which saved opportunities are about to close, and which
 * reminders were already emailed (table reminder_log). All SQL for them lives here.
 */

/**
 * Every (student, saved opportunity) pair whose deadline is still ahead but less than 4 days away.
 * 4 days is a safe superset: send_due_reminders() then keeps only the ones 0 to 3 CALENDAR days away.
 * Only active students and published opportunities count.
 */
function get_reminder_candidates(): array
{
    return fetch_all(
        "SELECT users.id AS user_id, users.name, users.email,
                opportunities.id AS opportunity_id, opportunities.title, opportunities.provider, opportunities.deadline
           FROM saved_opportunities
           JOIN users         ON users.id = saved_opportunities.user_id
           JOIN opportunities ON opportunities.id = saved_opportunities.opportunity_id
          WHERE users.status = 'active'
            AND opportunities.status = 'published'
            AND opportunities.deadline > UTC_TIMESTAMP()
            AND opportunities.deadline <= UTC_TIMESTAMP() + INTERVAL 4 DAY
          ORDER BY users.id, opportunities.deadline"
    );
}

function reminder_already_sent(int $userId, int $opportunityId, string $stage): bool
{
    return fetch_one(
        'SELECT 1 AS found FROM reminder_log WHERE user_id = ? AND opportunity_id = ? AND stage = ?',
        [$userId, $opportunityId, $stage]
    ) !== null;
}

/** Remembers that a reminder was emailed. INSERT IGNORE: recording the same one twice is harmless. */
function record_reminder(int $userId, int $opportunityId, string $stage): void
{
    execute('INSERT IGNORE INTO reminder_log (user_id, opportunity_id, stage) VALUES (?, ?, ?)', [$userId, $opportunityId, $stage]);
}
