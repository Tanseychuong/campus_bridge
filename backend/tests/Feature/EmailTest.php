<?php

/** Password reset by email and deadline reminder emails. Emails are read from the test mail log instead of being sent. */
final class EmailTest extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        @unlink(self::mailLogPath()); // every test starts with no emails
    }

    /** A direct connection to the test database, for setting up situations the API cannot create. */
    private function pdo(): PDO
    {
        return new PDO(
            'mysql:host=' . getenv('TEST_DB_HOST') . ';port=' . getenv('TEST_DB_PORT') . ';dbname=' . getenv('TEST_DB_NAME'),
            getenv('TEST_DB_USER'), getenv('TEST_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }

    private function mailLog(): string
    {
        return is_file(self::mailLogPath()) ? (string) file_get_contents(self::mailLogPath()) : '';
    }

    /** The secret token inside the newest reset link in the mail log. */
    private function tokenFromMail(): string
    {
        $this->assertSame(1, preg_match_all('/reset-password\?token=([0-9a-f]{64})/', $this->mailLog(), $matches), 'Expected exactly one reset link in the email log');
        return $matches[1][0];
    }

    /** Runs bin/reminder-worker.php once against the test database and returns what it printed. */
    private function runReminderWorker(): string
    {
        $environment = array_merge(getenv(), [
            'DB_HOST' => getenv('TEST_DB_HOST'), 'DB_PORT' => getenv('TEST_DB_PORT'), 'DB_NAME' => getenv('TEST_DB_NAME'),
            'DB_USER' => getenv('TEST_DB_USER'), 'DB_PASSWORD' => getenv('TEST_DB_PASSWORD'),
            'MAIL_LOG_FILE' => self::mailLogPath(),
        ]);
        $command = [PHP_BINARY, realpath(__DIR__ . '/../../bin/reminder-worker.php'), '--once'];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $this->assertSame(0, proc_close($process), "Reminder worker failed:\n$output");
        return $output;
    }

    public function test_forgot_password_gives_the_same_answer_for_every_email_and_emails_only_real_accounts(): void
    {
        $known = $this->post('api/password/forgot', ['email' => 'student@example.org']);
        $unknown = $this->post('api/password/forgot', ['email' => 'nobody-' . uniqid() . '@example.org']);
        $pending = $this->post('api/password/forgot', ['email' => 'pending@example.org']); // cannot sign in yet, so nothing to reset

        $this->assertSame(200, $known['status']);
        $this->assertSame($known['json'], $unknown['json']); // an attacker cannot tell which emails have accounts
        $this->assertSame($known['json'], $pending['json']);
        $this->assertSame(1, substr_count($this->mailLog(), 'To: '), 'Only the real, active account should get an email');
        $this->assertStringContainsString('To: student@example.org', $this->mailLog());

        // Asking again straight away does not send a second email.
        $this->post('api/password/forgot', ['email' => 'student@example.org']);
        $this->assertSame(1, substr_count($this->mailLog(), 'To: '));

        $this->assertSame(422, $this->post('api/password/forgot', ['email' => 'not-an-email'])['status']);
    }

    public function test_a_reset_link_changes_the_password_once_and_the_token_is_not_stored(): void
    {
        $this->post('api/password/forgot', ['email' => 'riverside@example.org']);
        $token = $this->tokenFromMail();

        // The database holds only a hash of the token.
        $statement = $this->pdo()->prepare('SELECT token_hash FROM password_resets WHERE user_id = ?');
        $statement->execute([$this->idOf('users', 'riverside@example.org')]);
        $stored = $statement->fetchColumn();
        $this->assertSame(hash('sha256', $token), $stored);
        $this->assertNotSame($token, $stored);

        // A weak password is refused and does NOT use up the link.
        $weak = $this->post('api/password/reset', ['token' => $token, 'password' => 'short', 'password_confirm' => 'short']);
        $this->assertSame(422, $weak['status']);
        $this->assertArrayHasKey('password', $weak['json']['errors']);

        $ok = $this->post('api/password/reset', ['token' => $token, 'password' => 'a-brand-new-password', 'password_confirm' => 'a-brand-new-password']);
        $this->assertSame(200, $ok['status']);

        // Old password no longer works, the new one does, and the link cannot be used again.
        $this->assertSame(422, $this->signIn('riverside@example.org')['status']);
        $this->assertSame(200, $this->signIn('riverside@example.org', 'a-brand-new-password')['status']);
        $this->signOut();
        $again = $this->post('api/password/reset', ['token' => $token, 'password' => 'another-new-password', 'password_confirm' => 'another-new-password']);
        $this->assertSame(422, $again['status']);
        $this->assertSeeText('invalid, has expired or was already used', $again);
    }

    public function test_expired_and_made_up_reset_links_are_refused(): void
    {
        $this->post('api/password/forgot', ['email' => 'rep@example.org']);
        $token = $this->tokenFromMail();
        $this->pdo()->exec('UPDATE password_resets SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE user_id = ' . $this->idOf('users', 'rep@example.org'));

        $body = ['password' => 'a-brand-new-password', 'password_confirm' => 'a-brand-new-password'];
        $this->assertSame(422, $this->post('api/password/reset', ['token' => $token] + $body)['status']);
        $this->assertSame(422, $this->post('api/password/reset', ['token' => str_repeat('a', 64)] + $body)['status']);
        $this->assertSame(422, $this->post('api/password/reset', ['token' => 'abc'] + $body)['status']);
        $this->assertSame(200, $this->signIn('rep@example.org')['status']); // the password did not change
        $this->signOut();
    }

    public function test_deadline_reminders_are_grouped_per_student_and_never_sent_twice(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM saved_opportunities');
        $pdo->exec('DELETE FROM reminder_log');
        [$tomorrow, $inThreeDays, $inFiveDays, $closed] = $pdo->query("SELECT id FROM opportunities WHERE status = 'published' ORDER BY id LIMIT 4")->fetchAll(PDO::FETCH_COLUMN);
        $pdo->exec("UPDATE opportunities SET deadline = CURDATE() + INTERVAL 1 DAY + INTERVAL '12:00' HOUR_MINUTE WHERE id = $tomorrow");
        $pdo->exec("UPDATE opportunities SET deadline = CURDATE() + INTERVAL 3 DAY + INTERVAL '10:00' HOUR_MINUTE WHERE id = $inThreeDays");
        $pdo->exec("UPDATE opportunities SET deadline = CURDATE() + INTERVAL 5 DAY + INTERVAL '10:00' HOUR_MINUTE WHERE id = $inFiveDays");
        $pdo->exec("UPDATE opportunities SET deadline = UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE id = $closed");

        $student = $this->idOf('users', 'student@example.org');
        $pendingUser = $this->idOf('users', 'pending@example.org');
        foreach ([$tomorrow, $inThreeDays, $inFiveDays, $closed] as $id) {
            $pdo->exec("INSERT INTO saved_opportunities (user_id, opportunity_id) VALUES ($student, $id)");
        }
        $pdo->exec("INSERT INTO saved_opportunities (user_id, opportunity_id) VALUES ($pendingUser, $tomorrow)"); // not approved: no email

        $this->assertStringContainsString('1 email(s) sent covering 2 reminder(s)', $this->runReminderWorker());
        $log = $this->mailLog();
        $this->assertSame(1, substr_count($log, 'To: '));
        $this->assertStringContainsString('To: student@example.org', $log);
        $this->assertStringContainsString("/opportunities/$tomorrow", $log);
        $this->assertStringContainsString("/opportunities/$inThreeDays", $log);
        $this->assertStringNotContainsString("/opportunities/$inFiveDays", $log); // too early
        $this->assertStringNotContainsString("/opportunities/$closed", $log);     // already closed

        // Running the worker again sends nothing: the reminders were remembered.
        @unlink(self::mailLogPath());
        $this->assertStringContainsString('0 email(s) sent', $this->runReminderWorker());
        $this->assertSame('', $this->mailLog());
    }
}
