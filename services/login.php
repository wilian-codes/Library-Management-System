<?php
// Login rules: password check, login lock and account status.

const LOGIN_OK = 'OK';
const LOGIN_WRONG = 'WRONG';         // wrong, unknown or locked: always the same message
const LOGIN_PENDING = 'PENDING';     // right password, email not verified
const LOGIN_INACTIVE = 'INACTIVE';   // right password, account closed by staff

// The hash of a random value nobody knows. It belongs to no account.
const DUMMY_HASH = '$2y$10$.FnIhcjUHHAk1vXzZhffTuoqozdptf1BNtSiguGuWJ6jm1LFDOa1q';

/** Returns ['result' => one of the constants above, 'user_id' => int, or null when WRONG]. Only OK means logged in. */
function attempt_login(string $email, #[SensitiveParameter] string $password): array
{
    $statement = db()->prepare('SELECT user_id, password_hash, status FROM dbo.libsys_users WHERE email = ? AND deleted_at IS NULL');
    $statement->execute([$email]);
    $user = $statement->fetch();

    if (!$user) {
        // Do the same slow work, so the answer time doesn't show that the email is unknown.
        password_verify($password, DUMMY_HASH);
        audit_log(null, 'LOGIN_FAILED', 'auth', null, null, ['reason' => 'unknown email']);
        return ['result' => LOGIN_WRONG, 'user_id' => null];
    }

    $userId = $user['user_id'];

    if (!count_login_try($userId)) {
        password_verify($password, $user['password_hash']);
        audit_log($userId, 'LOGIN_FAILED', 'auth', $userId, null, ['reason' => 'locked']);
        return ['result' => LOGIN_WRONG, 'user_id' => null];
    }

    if (!password_verify($password, $user['password_hash'])) {
        audit_log($userId, 'LOGIN_FAILED', 'auth', $userId, null, ['reason' => 'wrong password']);
        return ['result' => LOGIN_WRONG, 'user_id' => null];
    }

    // The password is right: forget the failed tries.
    db()->prepare('UPDATE dbo.libsys_users SET failed_login_count = 0, locked_until = NULL WHERE user_id = ?')->execute([$userId]);

    if ($user['status'] !== 'ACTIVE') {
        audit_log($userId, 'LOGIN_FAILED', 'auth', $userId, null, ['reason' => 'account ' . strtolower($user['status'])]);
        return ['result' => $user['status'] === 'PENDING' ? LOGIN_PENDING : LOGIN_INACTIVE, 'user_id' => $userId];
    }

    db()->prepare('UPDATE dbo.libsys_users SET last_login_at = GETDATE() WHERE user_id = ?')->execute([$userId]);
    audit_log($userId, 'LOGIN', 'auth', $userId);

    return ['result' => LOGIN_OK, 'user_id' => $userId];
}

/**
 * Counts this try BEFORE the password is checked, in one UPDATE. Many tries sent at the same moment
 * then can't all slip past the limit. The last allowed try sets the lock, and a right password removes it.
 * Returns false if the account is locked.
 */
function count_login_try(int $userId): bool
{
    $max = setting_int('login_max_failures');
    $statement = db()->prepare(
        'UPDATE dbo.libsys_users
         SET locked_until = CASE WHEN failed_login_count + 1 >= CAST(? AS INT) THEN DATEADD(MINUTE, CAST(? AS INT), GETDATE()) ELSE locked_until END,
             failed_login_count = CASE WHEN failed_login_count + 1 >= CAST(? AS INT) THEN 0 ELSE failed_login_count + 1 END
         WHERE user_id = ? AND (locked_until IS NULL OR locked_until <= GETDATE())'
    );
    $statement->execute([$max, setting_int('login_lock_minutes'), $max, $userId]);

    return $statement->rowCount() === 1;
}

/** Saves that the user agreed to the current privacy notice. */
function accept_privacy_notice(int $userId, ?string $oldVersion): void
{
    $version = setting('privacy_notice_version');
    db()->prepare('UPDATE dbo.libsys_users SET privacy_consent_at = GETDATE(), privacy_notice_version = ?, updated_at = GETDATE() WHERE user_id = ?')
        ->execute([$version, $userId]);
    audit_log($userId, 'UPDATE', 'users', $userId, ['privacy_notice_version' => $oldVersion], ['privacy_notice_version' => $version]);
}
