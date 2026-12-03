<?php
// A person's own profile: their name and password. The email can't be changed here yet.
// Employees (staff too) keep the name on the employee list, so only outsiders change their name.

require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/login.php';

/** What the profile page shows. */
function my_profile(int $userId): ?array
{
    return row_of(
        "SELECT u.first_name, u.last_name, u.email, u.phone, u.created_at, u.last_login_at, u.identity_verified_at,
                r.name AS role, t.name AS member_type, t.needs_membership, e.employee_no, d.name AS department
         FROM dbo.libsys_users AS u
         JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id
         JOIN dbo.libsys_member_types AS t ON t.member_type_id = u.member_type_id
         LEFT JOIN dbo.libsys_employees AS e ON e.employee_id = u.employee_id
         LEFT JOIN dbo.libsys_departments AS d ON d.department_id = e.department_id
         WHERE u.user_id = ? AND u.deleted_at IS NULL",
        [$userId]
    );
}

/** Saves a new name. Returns errors by field, empty when saved. */
function change_my_name(array $user, array $input): array
{
    if ($user['member_type'] !== 'OUTSIDER') {
        return ['' => 'Your name comes from the employee list. Ask HR to change it.'];
    }

    $clean = [];
    $errors = [];
    foreach (['first_name' => 'first name', 'last_name' => 'last name'] as $field => $label) {
        $clean[$field] = clean_text($input[$field] ?? '');
        if ($clean[$field] === '' || mb_strlen($clean[$field]) > 100) {
            $errors[$field] = "Enter your $label.";
        }
    }
    if ($errors) {
        return $errors;
    }

    $old = row_of('SELECT first_name, last_name FROM dbo.libsys_users WHERE user_id = ?', [$user['user_id']]);
    if ($old === $clean) {
        return [];
    }

    db()->prepare('UPDATE dbo.libsys_users SET first_name = ?, last_name = ?, updated_at = GETDATE() WHERE user_id = ?')
        ->execute([$clean['first_name'], $clean['last_name'], $user['user_id']]);
    audit_log($user['user_id'], 'UPDATE', 'users', $user['user_id'], $old, $clean);

    return [];
}

/**
 * Changes the password after checking the current one. Wrong current passwords count like wrong logins,
 * so they can't be guessed here. Other sessions are logged out (their password mark no longer matches),
 * this one stays logged in. Returns errors by field, empty when changed.
 */
function change_my_password(int $userId, #[SensitiveParameter] mixed $current, #[SensitiveParameter] mixed $new, #[SensitiveParameter] mixed $repeat): array
{
    if (!is_string($current) || $current === '') {
        return ['current_password' => 'Enter your current password.'];
    }

    $hash = (string) row_of('SELECT password_hash FROM dbo.libsys_users WHERE user_id = ?', [$userId])['password_hash'];

    if (!count_login_try($userId)) {
        return ['current_password' => 'Too many wrong tries. Wait ' . setting_int('login_lock_minutes') . ' minutes.'];
    }
    if (!password_verify($current, $hash)) {
        audit_log($userId, 'LOGIN_FAILED', 'auth', $userId, null, ['reason' => 'wrong current password on the profile page']);
        return ['current_password' => 'This is not your current password.'];
    }
    db()->prepare('UPDATE dbo.libsys_users SET failed_login_count = 0, locked_until = NULL WHERE user_id = ?')->execute([$userId]);

    $problem = password_problem($new, $repeat);
    if ($problem !== null) {
        return ['new_password' => $problem];
    }
    if (password_verify($new, $hash)) {
        return ['new_password' => 'Choose a password you have not used just now.'];
    }

    $newHash = password_hash($new, PASSWORD_DEFAULT);
    db()->prepare('UPDATE dbo.libsys_users SET password_hash = ?, updated_at = GETDATE() WHERE user_id = ?')->execute([$newHash, $userId]);
    audit_log($userId, 'UPDATE', 'users', $userId, null, ['password' => 'changed by the owner']);
    $_SESSION['password_mark'] = password_mark($newHash);

    return [];
}
