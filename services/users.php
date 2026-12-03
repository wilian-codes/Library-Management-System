<?php
// User management rules (admin). Functions that change something return errors by field ('' = general), empty when done.

require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/rules.php';

const STAFF_ROLES = ['SHELF_ASSISTANT', 'LIBRARIAN', 'ADMIN'];
const ALL_ROLES = ['MEMBER', ...STAFF_ROLES];
const MEMBER_TYPES = ['EMPLOYEE', 'OUTSIDER'];
const USER_STATUSES = ['ACTIVE', 'PENDING', 'INACTIVE'];

const USER_GONE = ['' => 'This account no longer exists.'];
const OWN_ACCOUNT = ['' => 'This is your own account. Another admin must change it.'];
const NOT_ADMIN_NOW = ['' => 'You are no longer an admin.'];

// ---------------------------------------------------------------------------
// Reading
// ---------------------------------------------------------------------------

/** $isArchived lists the archived (soft deleted) accounts instead of the open ones. */
function list_users(string $search, string $role, string $status, int $page, bool $isArchived = false): array
{
    $where = $isArchived ? 'u.deleted_at IS NOT NULL' : 'u.deleted_at IS NULL';
    $params = [];

    if ($search !== '') {
        $where .= " AND (u.first_name + ' ' + u.last_name LIKE ? ESCAPE '\\' OR u.email LIKE ? ESCAPE '\\' OR e.employee_no LIKE ? ESCAPE '\\')";
        array_push($params, like_text($search), like_text($search), like_text($search));
    }
    if (in_array($role, ALL_ROLES, true)) {
        $where .= ' AND r.name = ?';
        $params[] = $role;
    }
    if (in_array($status, USER_STATUSES, true)) {
        $where .= ' AND u.status = ?';
        $params[] = $status;
    }

    return page_of(
        'u.user_id, u.public_id, u.first_name, u.last_name, u.email, u.phone, u.status, u.email_verified_at, u.last_login_at, u.created_at,
         u.deleted_at, u.anonymized_at, r.name AS role, t.name AS member_type, e.employee_no',
        "dbo.libsys_users AS u
         JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id
         JOIN dbo.libsys_member_types AS t ON t.member_type_id = u.member_type_id
         LEFT JOIN dbo.libsys_employees AS e ON e.employee_id = u.employee_id
         WHERE $where",
        sort_order(['name' => 'u.last_name, u.first_name', 'email' => 'u.email', 'role' => 'r.name', 'type' => 't.name', 'status' => 'u.status', 'archived' => 'u.deleted_at', 'login' => 'u.last_login_at'], $isArchived ? 'u.deleted_at DESC, u.user_id DESC' : 'u.last_name, u.first_name, u.user_id', 'u.user_id'),
        $params,
        $page
    );
}

/** $lock keeps the row locked until the transaction ends. */
function find_user(string $publicId, bool $lock = false): ?array
{
    // SQL Server fails on text that isn't a GUID, so check it first.
    if (!preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $publicId)) {
        return null;
    }

    $hint = $lock ? 'WITH (UPDLOCK, HOLDLOCK)' : '';

    return row_of(
        "SELECT u.user_id, u.public_id, u.first_name, u.last_name, u.email, u.phone, u.status, u.employee_id,
                u.email_verified_at, u.identity_verified_at, u.last_login_at, u.created_at,
                r.name AS role, t.name AS member_type, e.employee_no, d.name AS department
         FROM dbo.libsys_users AS u $hint
         JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id
         JOIN dbo.libsys_member_types AS t ON t.member_type_id = u.member_type_id
         LEFT JOIN dbo.libsys_employees AS e ON e.employee_id = u.employee_id
         LEFT JOIN dbo.libsys_departments AS d ON d.department_id = e.department_id
         WHERE u.public_id = ? AND u.deleted_at IS NULL",
        [$publicId]
    );
}

function user_loans(int $userId): array
{
    return rows_of(
        "SELECT TOP 50 b.title, c.call_no, l.status, l.created_at, l.borrowed_at, l.returned_at, l.return_condition, s.due_at,
                i.first_name AS issued_by, v.first_name AS received_by
         FROM dbo.libsys_borrow_sessions AS s
         JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         LEFT JOIN dbo.libsys_users AS i ON i.user_id = l.issued_by
         LEFT JOIN dbo.libsys_users AS v ON v.user_id = l.received_by
         WHERE s.user_id = ?
         ORDER BY l.created_at DESC, l.loan_id DESC",
        [$userId]
    );
}

function user_penalties(int $userId): array
{
    return rows_of(
        'SELECT TOP 50 penalty_id, type, status, reason, starts_at, ends_at, resolution_note
         FROM dbo.libsys_penalties WHERE user_id = ? ORDER BY starts_at DESC, penalty_id DESC',
        [$userId]
    );
}

function user_payments(int $userId): array
{
    return rows_of(
        'SELECT TOP 50 type, amount, method, status, created_at, void_reason
         FROM dbo.libsys_transactions WHERE user_id = ? ORDER BY created_at DESC, transaction_id DESC',
        [$userId]
    );
}

// ---------------------------------------------------------------------------
// Changing
// ---------------------------------------------------------------------------

/**
 * Locks the admins and checks that this one still is an admin. Every admin change runs this first,
 * so two admins who demote each other at the same moment can't leave the library without an admin.
 */
function lock_admins(int $actorId): bool
{
    $admins = rows_of(
        "SELECT u.user_id FROM dbo.libsys_users AS u WITH (UPDLOCK, HOLDLOCK)
         JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id
         WHERE r.name = 'ADMIN' AND u.status = 'ACTIVE' AND u.deleted_at IS NULL"
    );

    return in_array($actorId, array_column($admins, 'user_id'), true);
}

/** Runs $change on a locked user, after the checks every change needs. */
function change_user(array $actor, string $publicId, callable $change): array
{
    try {
        return in_transaction(function () use ($actor, $publicId, $change): array {
            if (!lock_admins($actor['user_id'])) {
                return NOT_ADMIN_NOW;
            }

            $user = find_user($publicId, lock: true);

            return match (true) {
                $user === null => USER_GONE,
                is_own_account($actor, $user['user_id']) => OWN_ACCOUNT,
                default => $change($user),
            };
        });
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {   // a unique index refused it
            return ['' => 'Another account already uses this email or phone number.'];
        }
        throw $error;
    }
}

/** Email, name and phone as typed by an admin. */
function check_user_form(array $input, bool $isOutsider): array
{
    $clean = ['email' => mb_strtolower(clean_text($input['email'] ?? ''))];
    $errors = [];

    if (mb_strlen($clean['email']) > 254 || filter_var($clean['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email.';
    }

    if ($isOutsider) {
        foreach (['first_name' => 'first name', 'last_name' => 'last name'] as $field => $label) {
            $clean[$field] = clean_text($input[$field] ?? '');
            if ($clean[$field] === '' || mb_strlen($clean[$field]) > 100) {
                $errors[$field] = "Enter a $label.";
            }
        }
        $clean['phone'] = normal_phone(clean_text($input['phone'] ?? ''));
        if ($clean['phone'] === null) {
            $errors['phone'] = 'Enter a valid phone number.';
        }
    }

    return [$clean, $errors];
}

/** The admin never knows the password: the person gets a link to choose one, which also verifies the email. */
function create_user(array $actor, array $input): array
{
    $role = clean_text($input['role'] ?? '');
    $type = clean_text($input['member_type'] ?? '');

    if (!in_array($role, ALL_ROLES, true) || !in_array($type, MEMBER_TYPES, true)) {
        return ['' => 'Choose a role and a type.'];
    }
    if ($type === 'OUTSIDER' && $role !== 'MEMBER') {
        return ['role' => 'Staff must be LRN employees.'];
    }

    [$clean, $errors] = check_user_form($input, $type === 'OUTSIDER');
    if ($errors) {
        return $errors;
    }

    $hash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $userId = null;

    try {
        $errors = in_transaction(function () use ($actor, $input, $role, $type, $clean, $hash, &$userId): array {
            if (!lock_admins($actor['user_id'])) {
                return NOT_ADMIN_NOW;
            }

            $employee = null;
            if ($type === 'EMPLOYEE') {
                $employee = row_of(
                    'SELECT employee_id, first_name, last_name FROM dbo.libsys_employees WHERE employee_no = ? AND is_active = 1 AND deleted_at IS NULL',
                    [clean_text($input['employee_no'] ?? '')]
                );
                if ($employee === null) {
                    return ['employee_no' => 'No active employee has this number.'];
                }
            }

            free_expired_signups($clean['email'], $employee['employee_id'] ?? null, $clean['phone'] ?? null);

            if ($employee !== null && count_of('SELECT COUNT(*) FROM dbo.libsys_users WHERE employee_id = ? AND deleted_at IS NULL', [$employee['employee_id']]) > 0) {
                return ['employee_no' => 'This employee already has an account.'];
            }

            $isStaff = in_array($role, STAFF_ROLES, true);
            $row = row_of(
                "INSERT INTO dbo.libsys_users
                     (role_id, member_type_id, employee_id, first_name, last_name, email, phone, password_hash, status, identity_verified_at, identity_verified_by)
                 OUTPUT INSERTED.user_id
                 SELECT r.role_id, t.member_type_id, ?, ?, ?, ?, ?, ?, 'PENDING', CASE WHEN ? = '1' THEN GETDATE() END, ?
                 FROM dbo.libsys_roles AS r CROSS JOIN dbo.libsys_member_types AS t
                 WHERE r.name = ? AND t.name = ?",
                [
                    $employee['employee_id'] ?? null,
                    $employee['first_name'] ?? $clean['first_name'],
                    $employee['last_name'] ?? $clean['last_name'],
                    $clean['email'], $clean['phone'] ?? null, $hash,
                    $isStaff ? '1' : '0', $isStaff ? $actor['user_id'] : null,   // staff count as ID checked
                    $role, $type,
                ]
            );
            $userId = $row['user_id'];
            audit_log($actor['user_id'], 'CREATE', 'users', $userId, null, ['role' => $role, 'member_type' => $type, 'status' => 'PENDING']);

            return [];
        });
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            return ['' => 'Another account already uses this email or phone number.'];
        }
        throw $error;
    }

    if (!$errors) {
        send_reset($userId, $clean['email'], 'An account was made for you at ' . setting('library_name') . '.');
    }

    return $errors;
}

function update_user(array $actor, string $publicId, array $input): array
{
    $newEmail = null;

    $errors = change_user($actor, $publicId, function (array $user) use ($actor, $input, &$newEmail): array {
        $isOutsider = $user['member_type'] === 'OUTSIDER';
        [$clean, $errors] = check_user_form($input, $isOutsider);
        $role = clean_text($input['role'] ?? '');

        if (!in_array($role, ALL_ROLES, true)) {
            $errors['role'] = 'Choose a role.';
        } elseif ($isOutsider && $role !== 'MEMBER') {
            $errors['role'] = 'Staff must be LRN employees.';
        }
        if ($errors) {
            return $errors;
        }

        // Employees keep the name and phone they have. Their name comes from the employee list.
        $clean += ['first_name' => $user['first_name'], 'last_name' => $user['last_name'], 'phone' => $user['phone']];
        $clean['role'] = $role;
        $changed = array_filter($clean, fn($value, $field) => $value !== $user[$field], ARRAY_FILTER_USE_BOTH);

        if (!$changed) {
            return [];
        }

        db()->prepare(
            'UPDATE dbo.libsys_users
             SET first_name = ?, last_name = ?, email = ?, phone = ?, updated_at = GETDATE(),
                 role_id = (SELECT role_id FROM dbo.libsys_roles WHERE name = ?)
             WHERE user_id = ?'
        )->execute([$clean['first_name'], $clean['last_name'], $clean['email'], $clean['phone'], $role, $user['user_id']]);

        $note = [];
        if (isset($changed['email'])) {
            // A new email must be verified again. Links sent to the old one stop working.
            db()->prepare(
                "UPDATE dbo.libsys_users SET email_verified_at = NULL, status = CASE WHEN status = 'ACTIVE' THEN 'PENDING' ELSE status END WHERE user_id = ?"
            )->execute([$user['user_id']]);
            cancel_tokens($user['user_id'], TOKEN_VERIFY);
            cancel_tokens($user['user_id'], TOKEN_RESET);
            $newEmail = ['user_id' => $user['user_id'], 'email' => $clean['email'], 'send' => $user['status'] !== 'INACTIVE'];
            $note['email_changed'] = true;
        }
        if (isset($changed['phone'])) {
            $note['phone_changed'] = true;
        }

        audit_log($actor['user_id'], 'UPDATE', 'users', $user['user_id'], array_intersect_key($user, $changed), $changed + $note);

        return [];
    });

    if (!$errors && $newEmail !== null && $newEmail['send']) {
        send_verification($newEmail['user_id'], $newEmail['email']);
    }

    return $errors;
}

function set_user_active(array $actor, string $publicId, bool $active): array
{
    return change_user($actor, $publicId, function (array $user) use ($actor, $active): array {
        // Reactivating never skips the email check.
        $status = !$active ? 'INACTIVE' : ($user['email_verified_at'] === null ? 'PENDING' : 'ACTIVE');

        if ($active === ($user['status'] !== 'INACTIVE')) {
            return [];
        }

        db()->prepare('UPDATE dbo.libsys_users SET status = ?, updated_at = GETDATE() WHERE user_id = ?')->execute([$status, $user['user_id']]);
        audit_log($actor['user_id'], 'UPDATE', 'users', $user['user_id'], ['status' => $user['status']], ['status' => $status]);

        return [];
    });
}

/** Archives the account (soft delete): it can't log in, and its email, phone and employee number become free. */
function delete_user(array $actor, string $publicId): array
{
    return change_user($actor, $publicId, function (array $user) use ($actor): array {
        $problem = closing_problem($user['user_id']);
        if ($problem !== null) {
            return ['' => "$problem It can't be archived."];
        }

        db()->prepare("UPDATE dbo.libsys_users SET deleted_at = GETDATE(), status = 'INACTIVE', updated_at = GETDATE() WHERE user_id = ?")->execute([$user['user_id']]);
        cancel_tokens($user['user_id'], TOKEN_VERIFY);
        cancel_tokens($user['user_id'], TOKEN_RESET);
        audit_log($actor['user_id'], 'DELETE', 'users', $user['user_id'], ['role' => $user['role'], 'status' => $user['status']], null);

        return [];
    });
}

function send_user_reset(array $actor, string $publicId): array
{
    $target = null;

    $errors = change_user($actor, $publicId, function (array $user) use (&$target): array {
        if ($user['status'] === 'INACTIVE') {
            return ['' => 'Activate this account first.'];
        }
        $target = $user;

        return [];
    });

    if ($errors) {
        return $errors;
    }
    if (!send_reset($target['user_id'], $target['email'], 'Library staff sent you a password reset.')) {
        return ['' => 'A link was sent moments ago, or the email failed. Try again in a few minutes.'];
    }

    audit_log($actor['user_id'], 'UPDATE', 'users', $target['user_id'], null, ['reason' => 'password reset link sent']);

    return [];
}

/**
 * Brings an archived account back, deactivated, so the admin decides when it may log in again.
 * Refused once it was anonymized, or when its email, phone or employee number belongs to another account now.
 */
function restore_user(array $actor, string $publicId): array
{
    if (!preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $publicId)) {
        return USER_GONE;
    }

    try {
        return in_transaction(function () use ($actor, $publicId): array {
            if (!lock_admins($actor['user_id'])) {
                return NOT_ADMIN_NOW;
            }

            $user = row_of(
                'SELECT user_id, email, phone, employee_id, anonymized_at FROM dbo.libsys_users WITH (UPDLOCK, HOLDLOCK)
                 WHERE public_id = ? AND deleted_at IS NOT NULL',
                [$publicId]
            );
            if ($user === null) {
                return ['' => 'This account is not archived anymore.'];
            }
            if ($user['anonymized_at'] !== null) {
                return ['' => 'This account was anonymized, so it can\'t come back. Make a new one.'];
            }

            $taken = count_of(
                'SELECT COUNT(*) FROM dbo.libsys_users
                 WHERE deleted_at IS NULL AND user_id <> ?
                   AND (email = ? OR (phone IS NOT NULL AND phone = ?) OR (employee_id IS NOT NULL AND employee_id = ?))',
                [$user['user_id'], $user['email'], $user['phone'], $user['employee_id']]
            );
            if ($taken > 0) {
                return ['' => 'Another account uses this email, phone or employee number now, so this one can\'t come back.'];
            }

            db()->prepare("UPDATE dbo.libsys_users SET deleted_at = NULL, status = 'INACTIVE', updated_at = GETDATE() WHERE user_id = ?")
                ->execute([$user['user_id']]);
            audit_log($actor['user_id'], 'UPDATE', 'users', $user['user_id'], ['archived' => true], ['archived' => false, 'status' => 'INACTIVE']);

            return [];
        });
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            return ['' => 'Another account uses this email, phone or employee number now, so this one can\'t come back.'];
        }
        throw $error;
    }
}