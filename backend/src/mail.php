<?php
/**
 * Sending email.
 *
 * Everything else in the project calls ONE function:
 *
 *     send_mail('student@example.org', 'Subject', "Plain text body");   // true or false
 *
 * Which way the email really leaves is a setting ('mail' => 'driver' in config.php):
 *
 *   'log'  - writes the email into storage/mail.log instead of sending it. This is the
 *            default, so development and the tests never email real people.
 *   'smtp' - talks to a real mail server (Gmail, Mailtrap, your university's server...).
 *
 * SMTP ("Simple Mail Transfer Protocol") is a short text conversation over a network socket:
 *     server: 220 ready                 us: EHLO localhost
 *     us: MAIL FROM:<a@x>               us: RCPT TO:<b@y>          us: DATA   ...message...
 * We write that conversation ourselves (about 60 lines) so the project needs no extra packages.
 */

/**
 * Sends one plain-text email. Never throws: a mail server that is down must not break
 * the page that asked for the email. Returns false (and writes the reason to the PHP
 * error log) when the email could not be sent.
 */
function send_mail(string $to, string $subject, string $body): bool
{
    $settings = app_config()['mail'];
    try {
        if ($settings['driver'] === 'smtp') {
            smtp_deliver($settings, $to, build_mail_message($settings, $to, $subject, $body));
        } else {
            log_mail($settings, $to, $subject, $body);
        }
        return true;
    } catch (Throwable $error) {
        error_log('CampusBridge could not send an email: ' . $error->getMessage());
        return false;
    }
}

/** Removes line breaks from a header value. Without this, a "subject" containing a line break could add fake headers (header injection). */
function mail_header_text(string $text): string
{
    return trim(str_replace(["\r", "\n"], ' ', $text));
}

/** Header text with accents or emoji must be wrapped as =?UTF-8?B?...?= ; plain ASCII is left alone. */
function mail_encode_header(string $text): string
{
    $text = mail_header_text($text);
    return preg_match('/^[\x20-\x7E]*$/', $text) === 1 ? $text : '=?UTF-8?B?' . base64_encode($text) . '?=';
}

/** The complete email as the mail server expects it: headers, a blank line, then the body. */
function build_mail_message(array $settings, string $to, string $subject, string $body): string
{
    $domain = substr((string) strrchr($settings['from_email'], '@'), 1);
    $headers = [
        'Date: ' . date('r'),
        'From: ' . mail_encode_header($settings['from_name']) . ' <' . mail_header_text($settings['from_email']) . '>',
        'To: <' . mail_header_text($to) . '>',
        'Subject: ' . mail_encode_header($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        // base64 keeps accents safe and guarantees no line is too long or starts with a "." (which would end the message early).
        'Content-Transfer-Encoding: base64',
    ];
    return implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
}

/** The 'log' driver: append the email to a file so a developer can read it. */
function log_mail(array $settings, string $to, string $subject, string $body): void
{
    $entry = '=== ' . gmdate('Y-m-d H:i:s') . " UTC ===\nTo: $to\nSubject: $subject\n\n$body\n\n";
    if (file_put_contents($settings['log_file'], $entry, FILE_APPEND | LOCK_EX) === false) {
        throw new RuntimeException('cannot write to ' . $settings['log_file']);
    }
}

/** Reads one reply from the mail server and checks its 3-digit code. Multi-line replies look like "250-..." then "250 ...". */
function smtp_expect($socket, array $okCodes): string
{
    $reply = '';
    while (($line = fgets($socket, 515)) !== false) {
        $reply .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') {
            break; // the last line of a reply has a space after the code
        }
    }
    if (!in_array((int) substr($reply, 0, 3), $okCodes, true)) {
        throw new RuntimeException('mail server answered: ' . trim($reply === '' ? 'nothing (timed out)' : $reply));
    }
    return $reply;
}

/** Sends one line to the mail server and checks the answer. */
function smtp_say($socket, string $line, array $okCodes): string
{
    fwrite($socket, $line . "\r\n");
    return smtp_expect($socket, $okCodes);
}

/** The SMTP conversation. $message comes from build_mail_message(). */
function smtp_deliver(array $settings, string $to, string $message): void
{
    if ($settings['host'] === '') {
        throw new RuntimeException("mail driver is 'smtp' but no mail host is set (see config.local.php)");
    }

    // 'ssl' = encrypted from the first byte (port 465). 'tls' = start plain, then upgrade with STARTTLS (port 587). 'none' = no encryption (local testing only).
    $scheme = $settings['encryption'] === 'ssl' ? 'ssl' : 'tcp';
    $socket = @stream_socket_client("$scheme://{$settings['host']}:" . (int) $settings['port'], $errorCode, $errorText, 15);
    if ($socket === false) {
        throw new RuntimeException("cannot connect to {$settings['host']}:{$settings['port']} ($errorText)");
    }
    stream_set_timeout($socket, 15);

    try {
        smtp_expect($socket, [220]);
        smtp_say($socket, 'EHLO localhost', [250]);

        if ($settings['encryption'] === 'tls') {
            smtp_say($socket, 'STARTTLS', [220]);
            if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new RuntimeException('could not start an encrypted connection (TLS)');
            }
            smtp_say($socket, 'EHLO localhost', [250]); // after STARTTLS we must greet again
        }

        if ($settings['username'] !== '') {
            smtp_say($socket, 'AUTH LOGIN', [334]);
            smtp_say($socket, base64_encode($settings['username']), [334]);
            smtp_say($socket, base64_encode($settings['password']), [235]);
        }

        smtp_say($socket, 'MAIL FROM:<' . mail_header_text($settings['from_email']) . '>', [250]);
        smtp_say($socket, 'RCPT TO:<' . mail_header_text($to) . '>', [250, 251]);
        smtp_say($socket, 'DATA', [354]);
        smtp_say($socket, $message . "\r\n.", [250]); // a line holding only "." ends the message

        // The email is accepted. Saying goodbye is just good manners: if it fails, the email was still sent.
        try {
            smtp_say($socket, 'QUIT', [221]);
        } catch (RuntimeException) {
        }
    } finally {
        fclose($socket);
    }
}
