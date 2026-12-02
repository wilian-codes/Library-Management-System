<?php
// The mock employee list (admin).

require_once __DIR__ . '/users.php';

function list_employees(string $search, int $page): array
{
    $where = 'e.deleted_at IS NULL';
    $params = [];

    if ($search !== '') {
        $where .= " AND (e.first_name + ' ' + e.last_name LIKE ? ESCAPE '\\' OR e.employee_no LIKE ? ESCAPE '\\')";
        array_push($params, like_text($search), like_text($search));
    }

    return page_of(
        'e.employee_no, e.first_name, e.last_name, e.is_active, d.name AS department, u.public_id',
        "dbo.libsys_employees AS e
         JOIN dbo.libsys_departments AS d ON d.department_id = e.department_id
         LEFT JOIN dbo.libsys_users AS u ON u.employee_id = e.employee_id AND u.deleted_at IS NULL
         WHERE $where",
        sort_order(['number' => 'e.employee_no', 'name' => 'e.last_name, e.first_name', 'department' => 'd.name', 'status' => 'e.is_active'], 'e.employee_no', 'e.employee_no'),
        $params,
        $page
    );
}

function find_employee(string $number, bool $lock = false): ?array
{
    $hint = $lock ? 'WITH (UPDLOCK, HOLDLOCK)' : '';

    return row_of(
        "SELECT employee_id, employee_no, first_name, last_name, department_id, is_active
         FROM dbo.libsys_employees $hint WHERE employee_no = ? AND deleted_at IS NULL",
        [$number]
    );
}

/** Departments for a dropdown: id => name. */
function department_options(): array
{
    return array_column(
        rows_of('SELECT department_id, name FROM dbo.libsys_departments WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name'),
        'name',
        'department_id'
    );
}

function check_employee_form(array $input): array
{
    $clean = $errors = [];

    foreach (['employee_no' => ['an employee number', 30], 'first_name' => ['a first name', 100], 'last_name' => ['a last name', 100]] as $field => [$label, $max]) {
        $clean[$field] = clean_text($input[$field] ?? '');
        if ($clean[$field] === '' || mb_strlen($clean[$field]) > $max) {
            $errors[$field] = "Enter $label.";
        }
    }

    $department = is_string($input['department_id'] ?? null) ? $input['department_id'] : '';
    $clean['department_id'] = (int) $department;
    if (!ctype_digit($department) || !array_key_exists($clean['department_id'], department_options())) {
        $errors['department_id'] = 'Choose a department.';
    }

    $clean['is_active'] = ($input['is_active'] ?? '') === '1' ? 1 : 0;

    return [$clean, $errors];
}

/** Adds an employee, or changes one when $currentNumber is given. */
function save_employee(array $actor, ?string $currentNumber, array $input): array
{
    [$clean, $errors] = check_employee_form($input);
    if ($errors) {
        return $errors;
    }

    try {
        return in_transaction(fn() => write_employee($actor, $currentNumber, $clean));
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {   // the unique employee number, deleted rows included
            return ['employee_no' => 'This employee number is already used.'];
        }
        throw $error;
    }
}

function write_employee(array $actor, ?string $currentNumber, array $clean): array
{
    if (!lock_admins($actor['user_id'])) {
        return NOT_ADMIN_NOW;
    }

    // Locked, so it can't be deleted or switched off before we are done.
    if (row_of('SELECT department_id FROM dbo.libsys_departments WITH (UPDLOCK, HOLDLOCK) WHERE department_id = ? AND is_active = 1 AND deleted_at IS NULL', [$clean['department_id']]) === null) {
        return ['department_id' => 'Choose a department.'];
    }

    $values = [$clean['employee_no'], $clean['first_name'], $clean['last_name'], $clean['department_id'], $clean['is_active']];

    if ($currentNumber === null) {
        $row = row_of(
            'INSERT INTO dbo.libsys_employees (employee_no, first_name, last_name, department_id, is_active)
             OUTPUT INSERTED.employee_id VALUES (?, ?, ?, ?, ?)',
            $values
        );
        audit_log($actor['user_id'], 'CREATE', 'employees', $row['employee_id'], null, $clean);

        return [];
    }

    $old = find_employee($currentNumber, lock: true);
    if ($old === null) {
        return ['' => 'This employee no longer exists.'];
    }

    $account = row_of('SELECT user_id FROM dbo.libsys_users WITH (UPDLOCK, HOLDLOCK) WHERE employee_id = ? AND deleted_at IS NULL', [$old['employee_id']]);
    if ($account !== null && is_own_account($actor, $account['user_id'])) {
        return OWN_ACCOUNT;
    }

    $changed = array_filter($clean, fn($value, $field) => $value !== $old[$field], ARRAY_FILTER_USE_BOTH);
    if (!$changed) {
        return [];
    }

    db()->prepare(
        'UPDATE dbo.libsys_employees SET employee_no = ?, first_name = ?, last_name = ?, department_id = ?, is_active = ?, updated_at = GETDATE()
         WHERE employee_id = ?'
    )->execute([...$values, $old['employee_id']]);

    // The account shows the name on the list.
    if ($account !== null && (isset($changed['first_name']) || isset($changed['last_name']))) {
        db()->prepare('UPDATE dbo.libsys_users SET first_name = ?, last_name = ?, updated_at = GETDATE() WHERE user_id = ?')
            ->execute([$clean['first_name'], $clean['last_name'], $account['user_id']]);
    }

    audit_log($actor['user_id'], 'UPDATE', 'employees', $old['employee_id'], array_intersect_key($old, $changed), $changed);

    return [];
}
