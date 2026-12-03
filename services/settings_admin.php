<?php
// Changing settings and borrowing limits (admin). Returns errors by field, empty when done.

require_once __DIR__ . '/users.php';
require_once __DIR__ . '/books.php';

// Settings with line breaks and long text.
const LONG_SETTINGS = ['library_rules', 'privacy_notice'];

// Limits per member type: [label, smallest, largest]
const TYPE_LIMITS = [
    'max_books' => ['Books at a time', 1, 50],
    'loan_days' => ['Days to borrow', 1, 365],
    'max_renewals' => ['Renewals', 0, 10],
    'renewal_days' => ['Days one renewal adds', 1, 365],
];

/** What each tab of the Policies page is about: group => [icon, short text]. Borrowing is the member types. */
const SETTING_GROUPS = [
    'Borrowing' => ['book', 'How many books, for how long, and renewals'],
    'General' => ['building', 'The library\'s name, hours, contacts and rules'],
    'Requests' => ['cart', 'Online requests, pickups and missed pickups'],
    'Reminders' => ['clock', 'When due-soon and membership reminders go out'],
    'Penalties' => ['alert', 'Grace days, suspensions and strikes'],
    'Lost books' => ['find', 'When a book counts as lost, and replacing it'],
    'Floor work' => ['shelf', 'Reshelving alerts and skipped books'],
    'Payments' => ['money', 'Online payments and renewing early'],
    'Security' => ['user', 'Logins, passwords, sessions and links'],
    'Privacy' => ['card', 'The privacy notice and keeping data'],
    'System' => ['gear', 'Set by the system, read-only'],
];

/** The id of a group's tab, also used after a save to open the same tab again: "Lost books" => "lost-books". */
function setting_group_slug(string $group): string
{
    return strtolower(str_replace(' ', '-', $group));
}

/** All settings by group, in a fixed order. */
function settings_by_group(): array
{
    $groups = array_fill_keys(['General', 'Requests', 'Reminders', 'Penalties', 'Lost books', 'Floor work', 'Payments', 'Security', 'Privacy', 'System'], []);

    foreach (rows_of('SELECT setting_key, group_name, label, description, value_type, min_value, max_value, setting_value, is_editable FROM dbo.libsys_settings ORDER BY setting_key') as $row) {
        $groups[$row['group_name']][] = $row;
    }

    return array_filter($groups);
}

/** Returns [clean value, error or null]. */
function check_setting(array $row, mixed $value): array
{
    $isLong = in_array($row['setting_key'], LONG_SETTINGS, true);
    $text = $isLong ? clean_lines($value ?? '') : clean_text($value ?? '');

    switch ($row['value_type']) {
        case 'NUMBER':
            $number = optional_number($value, $row['min_value'], $row['max_value']);
            return is_int($number) ? [(string) $number, null] : [$text, "Enter a number from {$row['min_value']} to {$row['max_value']}."];
        case 'BOOL':
            return [$text === '1' ? '1' : '0', null];   // an unticked box is not sent
        case 'EMAIL':
            return [$text, filter_var($text, FILTER_VALIDATE_EMAIL) === false ? 'Enter a valid email.' : null];
        case 'TEXT':
            $max = $isLong ? 5000 : 200;
            return [$text, $text === '' || mb_strlen($text) > $max ? "Enter 1 to $max characters." : null];
        default:
            return [$text, 'This setting cannot be changed here.'];
    }
}

/** Saves one group. Only editable rows of that group are touched, whatever else is sent. */
function save_settings(array $actor, string $group, array $input): array
{
    return in_transaction(function () use ($actor, $group, $input): array {
        if (!lock_admins($actor['user_id'])) {
            return NOT_ADMIN_NOW;
        }

        $rows = rows_of(
            'SELECT setting_key, value_type, min_value, max_value, setting_value FROM dbo.libsys_settings WITH (UPDLOCK, HOLDLOCK)
             WHERE group_name = ? AND is_editable = 1',
            [$group]
        );
        if (!$rows) {
            return ['' => 'There is nothing to change in this group.'];
        }

        $changed = $errors = [];
        foreach ($rows as $row) {
            [$value, $error] = check_setting($row, $input[$row['setting_key']] ?? null);
            if ($error !== null) {
                $errors[$row['setting_key']] = $error;
            } elseif ($value !== $row['setting_value']) {
                $changed[$row['setting_key']] = [$row['setting_value'], $value];
            }
        }

        // A new notice needs a new version, or nobody would be asked to accept it.
        if (!$errors && isset($changed['privacy_notice']) && !isset($changed['privacy_notice_version'])) {
            $errors['privacy_notice_version'] = 'The notice changed, so give it a new version.';
        }
        if ($errors) {
            return $errors;
        }

        foreach ($changed as $key => [$old, $new]) {
            db()->prepare('UPDATE dbo.libsys_settings SET setting_value = ?, updated_by = ?, updated_at = GETDATE() WHERE setting_key = ?')
                ->execute([$new, $actor['user_id'], $key]);
            audit_log($actor['user_id'], 'UPDATE', 'settings', $key, ['value' => $old], ['value' => $new]);
        }

        return [];
    });
}

function member_types(): array
{
    return rows_of('SELECT member_type_id, name, max_books, loan_days, max_renewals, renewal_days, needs_membership FROM dbo.libsys_member_types ORDER BY name');
}

/** Fields are named EMPLOYEE_max_books, OUTSIDER_loan_days and so on. */
function save_member_types(array $actor, array $input): array
{
    return in_transaction(function () use ($actor, $input): array {
        if (!lock_admins($actor['user_id'])) {
            return NOT_ADMIN_NOW;
        }

        $errors = $updates = [];
        foreach (member_types() as $row) {
            $clean = [];
            foreach (TYPE_LIMITS as $column => [$label, $min, $max]) {
                $name = "{$row['name']}_$column";
                $clean[$column] = optional_number($input[$name] ?? null, $min, $max);
                if (!is_int($clean[$column])) {
                    $errors[$name] = "Enter a number from $min to $max.";
                }
            }
            // Borrowing is always free for employees (CLAUDE.md 5), so only outsiders have this choice.
            $clean['needs_membership'] = $row['name'] === 'OUTSIDER' && ($input['OUTSIDER_needs_membership'] ?? '') === '1' ? 1 : 0;
            $updates[] = [$row, $clean];
        }
        if ($errors) {
            return $errors;
        }

        foreach ($updates as [$row, $clean]) {
            $changed = array_filter($clean, fn($value, $column) => $value !== $row[$column], ARRAY_FILTER_USE_BOTH);
            if ($changed) {
                db()->prepare('UPDATE dbo.libsys_member_types SET max_books = ?, loan_days = ?, max_renewals = ?, renewal_days = ?, needs_membership = ? WHERE member_type_id = ?')
                    ->execute([...array_values($clean), $row['member_type_id']]);
                audit_log($actor['user_id'], 'UPDATE', 'member_types', $row['member_type_id'], array_intersect_key($row, $changed), $changed);
            }
        }

        return [];
    });
}
