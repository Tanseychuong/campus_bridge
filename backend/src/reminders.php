<?php
/**
 * Deadline reminder emails: the logic.
 *
 * A student gets at most TWO reminders per saved opportunity:
 *   'three-days' - when the deadline is 2 or 3 calendar days away
 *   'one-day'    - when it is today or tomorrow
 * Several reminders for one student go into ONE email, so nobody gets five messages in a morning.
 *
 * "Which stage is this?" depends only on how many days are left, and reminder_log remembers what
 * was already sent. So the job can run once a day, several times a day, or be skipped for a day
 * (the computer was off): the next run still sends what is due, and never sends the same one twice.
 *
 * Run it with:  php bin/reminder-worker.php --once   (see that file)
 */

/** Which reminder applies when $daysLeft calendar days remain (0 = closes today). */
function reminder_stage(int $daysLeft): string
{
    return $daysLeft <= 1 ? 'one-day' : 'three-days';
}

/**
 * Emails every reminder that is due and not yet sent.
 * Returns ['emails' => emails sent, 'reminders' => opportunities covered, 'failed' => emails that could not be sent].
 */
function send_due_reminders(?DateTimeImmutable $now = null): array
{
    $now ??= now_on_campus();

    // 1. Group what is due by student.
    $byStudent = [];
    foreach (get_reminder_candidates() as $row) {
        $daysLeft = days_until($row['deadline'], $now);
        if ($daysLeft < 0 || $daysLeft > 3) {
            continue; // not due yet (or the 4-day SQL window caught an extra day)
        }
        $stage = reminder_stage($daysLeft);
        if (reminder_already_sent((int) $row['user_id'], (int) $row['opportunity_id'], $stage)) {
            continue;
        }
        $byStudent[(int) $row['user_id']]['user'] = ['name' => $row['name'], 'email' => $row['email']];
        $byStudent[(int) $row['user_id']]['items'][] = $row + ['stage' => $stage];
    }

    // 2. One email per student. Record the reminders only AFTER the email was accepted,
    //    so a failed send is simply tried again on the next run.
    $result = ['emails' => 0, 'reminders' => 0, 'failed' => 0];
    foreach ($byStudent as $userId => $student) {
        [$subject, $body] = deadline_reminder_email($student['user'], $student['items'], $now);
        if (!send_mail($student['user']['email'], $subject, $body)) {
            $result['failed']++;
            continue;
        }
        foreach ($student['items'] as $item) {
            record_reminder($userId, (int) $item['opportunity_id'], $item['stage']);
        }
        $result['emails']++;
        $result['reminders'] += count($student['items']);
    }
    return $result;
}
