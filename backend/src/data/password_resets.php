<?php
/**
 * Password reset links (table password_resets). All SQL for them lives here.
 * Only the SHA-256 HASH of a token is ever stored; see routes/password.php for why.
 */

/** How long a reset link works. */
const PASSWORD_RESET_MINUTES = 60;

/** Stores a new link for a user. Older links of that user stop working: only the newest email counts. */
function create_password_reset(int $userId, string $tokenHash): void
{
    execute('DELETE FROM password_resets WHERE user_id = ?', [$userId]);
    execute(
        'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL ? MINUTE)',
        [$userId, $tokenHash, PASSWORD_RESET_MINUTES]
    );
}

/** True if we already emailed this user a link in the last $seconds seconds (stops people flooding an inbox). */
function password_reset_sent_recently(int $userId, int $seconds): bool
{
    return fetch_one(
        'SELECT 1 AS found FROM password_resets WHERE user_id = ? AND created_at > UTC_TIMESTAMP() - INTERVAL ? SECOND',
        [$userId, $seconds]
    ) !== null;
}

/** The reset row for this token hash if it is unused, not expired and its account is active. Otherwise null. */
function find_valid_password_reset(string $tokenHash): ?array
{
    return fetch_one(
        "SELECT password_resets.id, password_resets.user_id
           FROM password_resets
           JOIN users ON users.id = password_resets.user_id
          WHERE password_resets.token_hash = ?
            AND password_resets.used_at IS NULL
            AND password_resets.expires_at > UTC_TIMESTAMP()
            AND users.status = 'active'",
        [$tokenHash]
    );
}

/**
 * Marks a link as used. Returns false if somebody else used it a split second earlier:
 * "WHERE used_at IS NULL" lets only one of two simultaneous requests win.
 */
function use_password_reset(int $resetId): bool
{
    return execute('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE id = ? AND used_at IS NULL', [$resetId]) === 1;
}

/** Deletes every link of a user (after a successful reset). */
function delete_password_resets(int $userId): void
{
    execute('DELETE FROM password_resets WHERE user_id = ?', [$userId]);
}
