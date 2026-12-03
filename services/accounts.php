<?php
// Sign-up, email verification and password reset.

require_once __DIR__ . '/format.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/tokens.php';
require_once __DIR__ . '/login.php';

const ASK_AT_DESK = 'We could not create this account. Ask at the library desk.';

// ---------------------------------------------------------------------------
// Checking the form
// ---------------------------------------------------------------------------

/** Null if the password is fine, else what is wrong with it. */
function password_problem(#[SensitiveParameter] mixed $password, #[SensitiveParameter] mixed $repeat): ?string
{
    $min = setting_int('password_min_length');

    if (!is_string($password) || mb_strlen($password) < $min) {
        return "Use at least $min characters.";
    }
    // bcrypt ignores everything after 72 bytes and can't hold a zero byte.
    if (strlen($password) > 72 || str_contains($password, "\0")) {
        return 'This password is too long or has a character we cannot use.';
    }
    if ($password !== $repeat) {
        return 'The two passwords are not the same.';
    }

    return null;
}

/** One way to write each number, so the same phone can't be used twice. Null if it isn't a phone number. */
function normal_phone(string $phone): ?string
{
    $digits = preg_replace('/[\s().-]/', '', $phone);

    // Philippine mobile: +63 9xx or 09xx becomes 09xx-xxx-xxxx
    if (preg_match('/^(?:\+?63|0)(9\d{9})$/', $digits, $match)) {
        return '0' . substr($match[1], 0, 3) . '-' . substr($match[1], 3, 3) . '-' . substr($match[1], 6);
    }

    return preg_match('/^\+?\d{7,15}$/', $digits) ? $digits : null;
}

/** Returns [clean values, errors by field]. Passwords are checked but not returned. */
function check_signup(string $type, #[SensitiveParameter] array $input): array
{
    $clean = $errors = [];

    foreach (['first_name' => 'first name', 'last_name' => 'last name'] as $field => $label) {
        $clean[$field] = clean_text($input[$field] ?? '');
        if ($clean[$field] === '' || mb_strlen($clean[$field]) > 100) {
            $errors[$field] = "Enter your $label.";
        }
    }

    $clean['email'] = mb_strtolower(clean_text($input['email'] ?? ''));
    if (mb_strlen($clean['email']) > 254 || filter_var($clean['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email.';
    }

    if ($type === 'EMPLOYEE') {
        $clean['employee_no'] = clean_text($input['employee_no'] ?? '');
        if ($clean['employee_no'] === '' || mb_strlen($clean['employee_no']) > 30) {
            $errors['employee_no'] = 'Enter your employee number.';
        }
    } else {
        $clean['phone'] = clean_text($input['phone'] ?? '');
        if (normal_phone($clean['phone']) === null) {
            $errors['phone'] = 'Enter a valid phone number.';
        }
    }

    $problem = password_problem($input['password'] ?? null, $input['password_repeat'] ?? null);
    if ($problem !== null) {
        $errors['password'] = $problem;
    }
    if (($input['consent'] ?? '') !== '1') {
        $errors['consent'] = 'You need to agree to the privacy notice.';
    }

    return [$clean, $errors];
}

// ---------------------------------------------------------------------------
// Sign-up
// ---------------------------------------------------------------------------

/**
 * Creates the account. $clean comes from check_signup(). Returns an error, or null.
 * If the email already has an account we also return null: its owner gets an email instead,
 * so the page never shows which emails have accounts.
 */
function sign_up(string $type, array $clean, #[SensitiveParameter] string $password): ?string
{
    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $sendEmail = in_transaction(fn() => create_account($type, $clean, $hash));
    } catch (PDOException $error) {
        // 23000: a unique index refused it, because someone else signed up at the same moment.
        if ($error->getCode() === '23000') {
            return ASK_AT_DESK;
        }
        throw $error;
    }

    if ($sendEmail === null) {
        return ASK_AT_DESK;
    }

    // Sent after everything is saved, so slow email never holds database locks or shows who has an account.
    after_response($sendEmail);

    return null;
}

/** Returns the email to send afterward, or null if the account can't be created. */
function create_account(string $type, array $clean, #[SensitiveParameter] string $hash): ?Closure
{
    $employee = null;
    $phone = null;

    if ($type === 'EMPLOYEE') {
        $statement = db()->prepare(
            'SELECT employee_id, first_name, last_name FROM dbo.libsys_employees
             WHERE employee_no = ? AND last_name = ? AND is_active = 1 AND deleted_at IS NULL'
        );
        $statement->execute([$clean['employee_no'], $clean['last_name']]);
        $employee = $statement->fetch();

        if (!$employee) {
            return null;
        }
    } else {
        $phone = normal_phone($clean['phone']);
    }

    free_expired_signups($clean['email'], $employee['employee_id'] ?? null, $phone);

    $statement = db()->prepare('SELECT user_id, status FROM dbo.libsys_users WHERE email = ? AND deleted_at IS NULL');
    $statement->execute([$clean['email']]);
    $existing = $statement->fetch();

    if ($existing) {
        return match ($existing['status']) {
            'PENDING' => fn() => send_verification($existing['user_id'], $clean['email']),
            'ACTIVE' => fn() => send_reset($existing['user_id'], $clean['email'], 'Someone tried to sign up with your email, but you already have an account.'),
            default => function (): void {},
        };
    }

    $statement = db()->prepare('SELECT COUNT(*) FROM dbo.libsys_users WHERE deleted_at IS NULL AND (employee_id = ? OR phone = ?)');
    $statement->execute([$employee['employee_id'] ?? null, $phone]);
    if ((int) $statement->fetchColumn() > 0) {
        return null;
    }

    // Employees get the name on the employee list, because the desk compares it with the company ID.
    $statement = db()->prepare(
        "INSERT INTO dbo.libsys_users
             (role_id, member_type_id, employee_id, first_name, last_name, email, phone, password_hash, status, privacy_consent_at, privacy_notice_version)
         OUTPUT INSERTED.user_id
         SELECT r.role_id, t.member_type_id, ?, ?, ?, ?, ?, ?, 'PENDING', GETDATE(), ?
         FROM dbo.libsys_roles AS r CROSS JOIN dbo.libsys_member_types AS t
         WHERE r.name = 'MEMBER' AND t.name = ?"
    );
    $statement->execute([
        $employee['employee_id'] ?? null,
        $employee['first_name'] ?? $clean['first_name'],
        $employee['last_name'] ?? $clean['last_name'],
        $clean['email'], $phone, $hash, setting('privacy_notice_version'), $type,
    ]);
    $userId = (int) $statement->fetchColumn();
    $statement->closeCursor();

    audit_log($userId, 'CREATE', 'users', $userId, null, ['status' => 'PENDING', 'member_type' => $type]);

    return fn() => send_verification($userId, $clean['email']);
}

/**
 * A sign-up that was never verified must not block the real person forever.
 * Once its link expired, it is soft deleted, which frees its email, phone and employee number.
 * Accounts made by an admin (no consent yet) and accounts that were ever used are never freed.
 */
function free_expired_signups(string $email, ?int $employeeId, ?string $phone): void
{
    $statement = db()->prepare(
        "UPDATE u SET deleted_at = GETDATE(), updated_at = GETDATE()
         OUTPUT INSERTED.user_id
         FROM dbo.libsys_users AS u
         WHERE u.status = 'PENDING' AND u.email_verified_at IS NULL AND u.deleted_at IS NULL
           AND u.privacy_consent_at IS NOT NULL AND u.last_login_at IS NULL
           AND NOT EXISTS (SELECT 1 FROM dbo.libsys_borrow_sessions AS s WHERE s.user_id = u.user_id)
           AND (u.email = ? OR u.employee_id = ? OR u.phone = ?)
           AND u.created_at < DATEADD(HOUR, -CAST(? AS INT), GETDATE())
           AND NOT EXISTS (SELECT 1 FROM dbo.libsys_user_tokens AS t
                           WHERE t.user_id = u.user_id AND t.used_at IS NULL AND t.expires_at > GETDATE())"
    );
    $statement->execute([$email, $employeeId, $phone, setting_int('verify_link_hours')]);

    foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $userId) {
        audit_log(null, 'DELETE', 'users', $userId, null, ['reason' => 'sign-up was never verified']);
    }
}

// ---------------------------------------------------------------------------
// Email verification
// ---------------------------------------------------------------------------

/** Emails a 6-digit code. Nothing is sent if a code went out moments ago (TOKEN_WAIT_MINUTES). */
function send_verification(int $userId, string $email): void
{
    $code = create_token($userId, TOKEN_VERIFY);

    if ($code !== null) {
        send_mail(
            $email,
            'Your code for ' . setting('library_name'),
            "Your code to verify this email:\r\n\r\n$code\r\n\r\n"
            . 'Type it on the library website, on the page that asked for it. If you closed that page, log in and it opens again.'
            . "\r\n\r\nIt works for " . setting_int('verify_code_minutes') . ' minutes. Never share it: library staff will never ask for it.'
            . "\r\n\r\nIf you did not sign up, ignore this email. Nothing happens without the code.",
            'Welcome'
        );
    }
}

/** What the code page says for every wrong case, so it never shows whether an email has an account. */
const CODE_WRONG = 'That code is wrong or expired. Check the newest email, or send a new code.';

/**
 * Finishes signing up with the emailed code. No password is needed: only someone who can read the inbox
 * knows the code, so a stranger who typed someone else's email can't switch the account on.
 * Returns an error, or null when the account is active.
 */
function verify_email(string $email, mixed $typedCode): ?string
{
    $code = clean_code($typedCode);
    if ($code === null) {
        return 'Enter the 6 digits from the email.';
    }

    return in_transaction(function () use ($email, $code): ?string {
        // Lock the account first (the usual order: users, then their tokens).
        $statement = db()->prepare(
            "SELECT user_id FROM dbo.libsys_users WITH (UPDLOCK, HOLDLOCK) WHERE email = ? AND status = 'PENDING' AND deleted_at IS NULL"
        );
        $statement->execute([$email]);
        $userId = $statement->fetchColumn();
        $statement->closeCursor();

        if ($userId === false) {
            return CODE_WRONG;
        }
        $userId = (int) $userId;

        if (!use_code($userId, $code)) {
            audit_log($userId, 'LOGIN_FAILED', 'auth', $userId, null, ['reason' => 'wrong email code']);
            return CODE_WRONG;
        }

        db()->prepare(
            "UPDATE dbo.libsys_users SET status = 'ACTIVE', email_verified_at = GETDATE(), failed_login_count = 0, locked_until = NULL, updated_at = GETDATE()
             WHERE user_id = ? AND status = 'PENDING'"
        )->execute([$userId]);
        audit_log($userId, 'UPDATE', 'users', $userId, ['status' => 'PENDING'], ['status' => 'ACTIVE', 'reason' => 'email verified']);

        return null;
    });
}

// ---------------------------------------------------------------------------
// Password reset
// ---------------------------------------------------------------------------

/** Always looks the same to the visitor, whether or not the email has an account. */
function request_reset(string $email): void
{
    $statement = db()->prepare("SELECT user_id, email FROM dbo.libsys_users WHERE email = ? AND deleted_at IS NULL AND status <> 'INACTIVE'");
    $statement->execute([$email]);
    $user = $statement->fetch();

    if ($user) {
        // Send to the saved address, never to what was typed.
        send_reset($user['user_id'], $user['email'], 'Someone asked to reset your password.');
    }
}

/** Returns false if a link was sent moments ago, or the email failed. */
function send_reset(int $userId, string $email, string $reason): bool
{
    $token = create_token($userId, TOKEN_RESET);

    if ($token === null) {
        return false;
    }

    return send_mail(
        $email,
        'Choose a password for ' . setting('library_name'),
        "$reason\r\n\r\nTo choose a new password, open this link:\r\n\r\n" . mail_link("auth/reset_password.php?token=$token")
        . "\r\n\r\nIt works for " . setting_int('reset_link_minutes') . " minutes. If this was not you, ignore this email.",
        'Your account',
        ['Choose a password']
    );
}

/** $password was already checked with password_problem(). Returns an error, or null. */
function reset_password(string $token, #[SensitiveParameter] string $password): ?string
{
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $email = in_transaction(function () use ($token, $hash): ?string {
        $userId = token_user($token, TOKEN_RESET);

        if ($userId === null || !use_token($token, TOKEN_RESET)) {
            return null;
        }

        // Opening the link proves the email, so a waiting account becomes active too.
        $statement = db()->prepare(
            "UPDATE dbo.libsys_users
             SET password_hash = ?, failed_login_count = 0, locked_until = NULL, updated_at = GETDATE(),
                 email_verified_at = COALESCE(email_verified_at, GETDATE()), status = 'ACTIVE'
             OUTPUT INSERTED.email
             WHERE user_id = ? AND status IN ('PENDING','ACTIVE')"
        );
        $statement->execute([$hash, $userId]);
        $email = $statement->fetchColumn();
        $statement->closeCursor();

        if ($email === false) {
            return null;
        }

        cancel_tokens($userId, TOKEN_RESET);
        cancel_tokens($userId, TOKEN_VERIFY);
        audit_log($userId, 'UPDATE', 'users', $userId, null, ['reason' => 'password reset']);

        return $email;
    });

    if ($email === null) {
        return 'This link is wrong, used or expired. Ask for a new one.';
    }

    send_mail($email, 'Your password was changed', 'Your ' . setting('library_name') . ' password was changed. If this was not you, ask at the library desk.', 'Your account');

    return null;
}
