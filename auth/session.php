<?php
// Session, logged-in user, role guard and CSRF. Login rules are in services/login.php.

function start_session(): void
{
    $lifetime = setting_int('session_timeout_minutes') * 60;

    session_name('libsys_session');
    session_start([
        'cookie_path' => base_path() . '/',
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'use_strict_mode' => true,
        // PHP's default (24 minutes) could remove a session before our own timeout.
        'gc_maxlifetime' => $lifetime,
    ]);

    // Log out a page that was left alone.
    if (isset($_SESSION['user_id']) && time() - $_SESSION['last_active'] > $lifetime) {
        end_session();
        redirect('auth/login.php?expired=1');
    }

    // Requests a page makes by itself define PASSIVE_REQUEST. They don't count as someone being there.
    if (isset($_SESSION['user_id']) && !defined('PASSIVE_REQUEST')) {
        $_SESSION['last_active'] = time();
    }
}

/** Starts the logged-in session. The new id stops session fixation. */
function log_in_session(int $userId): void
{
    $statement = db()->prepare('SELECT password_hash FROM dbo.libsys_users WHERE user_id = ?');
    $statement->execute([$userId]);

    session_regenerate_id(true);
    $_SESSION = ['user_id' => $userId, 'last_active' => time(), 'password_mark' => password_mark((string) $statement->fetchColumn())];
}

/** Changes when the password changes, so a password reset logs out every other session. */
function password_mark(#[SensitiveParameter] string $passwordHash): string
{
    return hash('sha256', $passwordHash);
}

function end_session(): void
{
    $cookie = session_get_cookie_params();
    $_SESSION = [];
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $cookie['path'], 'httponly' => true, 'samesite' => 'Lax', 'secure' => $cookie['secure'],
    ]);
    session_destroy();
}

/**
 * The logged-in user, or null. Read from the database on every request,
 * so a deactivated account or a changed role takes effect right away.
 */
function current_user(): ?array
{
    static $user = false;

    if ($user === false) {
        $user = null;

        if (isset($_SESSION['user_id'])) {
            $statement = db()->prepare(
                "SELECT u.user_id, u.first_name, u.last_name, u.password_hash, u.privacy_notice_version, r.name AS role,
                        t.name AS member_type, t.needs_membership
                 FROM dbo.libsys_users AS u
                 JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id
                 JOIN dbo.libsys_member_types AS t ON t.member_type_id = u.member_type_id
                 WHERE u.user_id = ? AND u.status = 'ACTIVE' AND u.deleted_at IS NULL"
            );
            $statement->execute([$_SESSION['user_id']]);
            $user = $statement->fetch() ?: null;

            if ($user !== null && !hash_equals(password_mark($user['password_hash']), $_SESSION['password_mark'] ?? '')) {
                $user = null;
            }
            unset($user['password_hash']);   // pages never need it
        }
    }

    return $user;
}

/** For pages and endpoints any logged-in person can use. */
function require_login(bool $allowOldNotice = false): array
{
    $user = current_user();

    if ($user === null) {
        is_api_request() ? fail(401, 'Please log in.') : redirect('auth/login.php');
    }

    // A changed privacy notice must be accepted before anything else.
    if (!$allowOldNotice && $user['privacy_notice_version'] !== setting('privacy_notice_version')) {
        is_api_request() ? fail(403, 'Please accept the new privacy notice.') : redirect('auth/privacy_notice.php');
    }

    return $user;
}

/** For pages and endpoints of certain roles. The admin can open all of them. */
function require_role(string ...$roles): array
{
    $user = require_login();

    if ($user['role'] !== 'ADMIN' && !in_array($user['role'], $roles, true)) {
        fail(403, 'You do not have access to this page.');
    }

    return $user;
}

function csrf_token(): string
{
    return $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}

/** Put this inside every POST form. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** True if the form was really sent from our page. api/ sends the token as the X-CSRF-Token header. */
function csrf_is_valid(): bool
{
    $sent = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    return is_string($sent) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $sent);
}

function require_csrf(): void
{
    if (!csrf_is_valid()) {
        fail(403, 'This page expired. Please go back and try again.');
    }
}

/** For endpoints that only accept POST. */
function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        fail(405, 'This action needs a form.');
    }
}
