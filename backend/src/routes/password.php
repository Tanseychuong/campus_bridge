<?php
/**
 * Password reset by email, in two steps:
 *
 *   1. POST /api/password/forgot  {"email"}                       "I forgot my password": we email a link.
 *   2. POST /api/password/reset   {"token", "password", "password_confirm"}   the page opened from that link.
 *
 * Why a "token"? The link must prove that whoever uses it can read that inbox. So it holds a long
 * random secret (32 random bytes = 64 hex characters), impossible to guess. We email the secret
 * but store only its SHA-256 hash, the same idea as storing password hashes: someone who reads
 * the database cannot rebuild a working link.
 */

/**
 * POST /api/password/forgot
 * The answer is ALWAYS the same message, whether or not the email has an account. Otherwise
 * attackers could use this page to find out which emails are registered (the sign-in page
 * has the same rule, see routes/account.php).
 */
route('POST', '/api/password/forgot', function (): array {
    $email = input_text('email');
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        abort_with_form_errors(['email' => 'Enter a valid email address.']);
    }

    $sameAnswer = ['message' => 'If an account exists for that email, we have sent a link to reset the password. It works for ' . PASSWORD_RESET_MINUTES . ' minutes.'];

    $user = find_user_by_email($email);
    // Only active accounts can sign in, so only they can reset. Asking again within a minute sends nothing new.
    if ($user === null || $user['status'] !== 'active' || password_reset_sent_recently((int) $user['id'], 60)) {
        return $sameAnswer;
    }

    $token = bin2hex(random_bytes(32));
    create_password_reset((int) $user['id'], hash('sha256', $token));
    [$subject, $body] = password_reset_email($user, $token);
    send_mail($user['email'], $subject, $body); // if sending fails we still give $sameAnswer: a different answer would reveal that the account exists

    return $sameAnswer;
});

/** POST /api/password/reset */
route('POST', '/api/password/reset', function (): array {
    $token = input_raw('token');
    $password = input_raw('password');

    // Check the new password first, so a typo does not use up the link.
    $errors = new_password_errors($password, input_raw('password_confirm'));
    if ($errors !== []) {
        abort_with_form_errors($errors);
    }

    // Look the link up by the hash of the token the browser sent.
    $reset = preg_match('/^[0-9a-f]{64}$/', $token) === 1 ? find_valid_password_reset(hash('sha256', $token)) : null;
    if ($reset === null || !use_password_reset((int) $reset['id'])) {
        abort(422, 'This reset link is invalid, has expired or was already used. Please ask for a new one.');
    }

    update_user_password((int) $reset['user_id'], $password);
    delete_password_resets((int) $reset['user_id']);

    return ['message' => 'Your password has been changed. You can sign in with it now.'];
});
