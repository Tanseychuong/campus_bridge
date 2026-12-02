<?php
/**
 * The WORDING of every email CampusBridge sends. Sending itself is in mail.php.
 * Each function returns plain text, so it is easy to read in the log and in any mail app.
 */

/** The address of the React app, without a trailing slash, for links inside emails. */
function app_url(): string
{
    return rtrim(app_config()['app_url'], '/');
}

/** "Ama Mensah" -> "Ama" */
function first_name(string $fullName): string
{
    return explode(' ', trim($fullName))[0];
}

/** The link in the "forgot password" email. The token is the secret that proves the person can read this inbox. */
function password_reset_link(string $token): string
{
    return app_url() . '/reset-password?token=' . $token;
}

function password_reset_email(array $user, string $token): array
{
    $body = 'Hello ' . first_name($user['name']) . ",\n\n"
        . "We received a request to reset your CampusBridge password.\n"
        . 'Open this link within ' . PASSWORD_RESET_MINUTES . " minutes to choose a new one:\n\n"
        . password_reset_link($token) . "\n\n"
        . "If you did not ask for this, ignore this email. Your password stays the same.\n\n"
        . "CampusBridge\n";
    return ['Reset your CampusBridge password', $body];
}

/**
 * One email listing every saved opportunity of one student that is closing soon.
 * $items: rows from get_reminder_candidates() (title, provider, deadline, opportunity_id).
 */
function deadline_reminder_email(array $user, array $items, DateTimeImmutable $now): array
{
    $subject = count($items) === 1
        ? 'Reminder: "' . $items[0]['title'] . '" - ' . deadline_label($items[0]['deadline'], $now)
        : 'Reminder: ' . count($items) . ' saved opportunities are closing soon';

    $body = 'Hello ' . first_name($user['name']) . ",\n\nThese opportunities you saved on CampusBridge are closing soon:\n\n";
    foreach ($items as $item) {
        $body .= '- ' . $item['title'] . ' (' . $item['provider'] . ")\n"
            . '  ' . deadline_label($item['deadline'], $now) . ' - ' . format_date($item['deadline']) . ', ' . format_time($item['deadline']) . "\n"
            . '  ' . app_url() . '/opportunities/' . $item['opportunity_id'] . "\n\n";
    }
    $body .= "Good luck with your applications!\n\nCampusBridge\n";
    return [$subject, $body];
}
