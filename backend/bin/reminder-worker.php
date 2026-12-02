<?php
/**
 * The deadline reminder worker: emails students whose saved opportunities are about to close.
 *
 * Run it from the backend folder:
 *     php bin/reminder-worker.php --once    check now, send what is due, then stop
 *     php bin/reminder-worker.php           keep running, check once an hour
 *
 * With Docker it runs automatically as the "reminders" service (docker-compose.yml).
 * On AMPPS/Windows, run the --once command by hand, or once a day with Windows Task Scheduler.
 *
 * Why not send reminders inside the website? A web page must answer in a moment, and nobody visits
 * "at 8 o'clock every morning". A separate worker runs on its own schedule. Running it often is
 * safe: reminder_log makes sure each reminder is emailed only once.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php'; // on the command line this only loads our functions

$once = in_array('--once', $argv, true);
$pauseSeconds = 3600;

$log = function (string $message): void {
    fwrite(STDOUT, '[' . gmdate('Y-m-d H:i:s') . "] $message\n");
};

$log($once ? 'Checking deadline reminders once.' : 'Reminder worker started. Checking every hour.');

while (true) {
    try {
        $result = send_due_reminders();
        $log("{$result['emails']} email(s) sent covering {$result['reminders']} reminder(s), {$result['failed']} failed.");
    } catch (PDOException $error) {
        // The database may still be starting (Docker) or briefly unavailable.
        $log('Database not reachable: ' . $error->getMessage());
        if ($once) {
            exit(1);
        }
    }

    if ($once) {
        break;
    }
    sleep($pauseSeconds);
}
