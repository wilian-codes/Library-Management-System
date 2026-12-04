<?php
// The librarian's view of members: who they are, their membership, what they have out, how much they borrow,
// and whether anything stops them. Freeing someone means waiving a penalty with a reason.

require_once __DIR__ . '/penalties.php';
require_once __DIR__ . '/users.php';

/** Filters of the Members page: name => [label, SQL]. The SQL is our own. */
const MEMBER_FILTERS = [
    '' => ['Everyone', '1 = 1'],
    'employees' => ['Employees', "x.member_type = 'EMPLOYEE'"],
    'outsiders' => ['Outsiders', "x.member_type = 'OUTSIDER'"],
    'borrowing' => ['Borrowing now', 'x.books_out + x.books_waiting > 0'],
    'attention' => ['Needs attention', 'x.is_overdue = 1 OR x.active_penalties > 0'],
];

/** One page of accounts with their penalty counts. */
function list_members(string $search, string $show, int $page): array
{
    [$from, $params] = members_source($search, MEMBER_FILTERS[$show][1]);

    return page_of(
        'x.*',
        $from,
        sort_order(['name' => 'x.last_name, x.first_name', 'type' => 'x.member_type, x.role', 'membership' => 'x.membership_until', 'out' => 'x.books_out',
            'borrowed' => 'x.times_borrowed', 'last' => 'x.last_borrowed_at', 'since' => 'x.created_at'],
            'x.last_name, x.first_name', 'x.user_id'),
        $params,
        $page
    );
}

/** How many accounts each tab of the Members page holds, for the same search: filter name => count. */
function member_filter_counts(string $search): array
{
    [$from, $params] = members_source($search, '1 = 1');
    $sums = implode(', ', array_map(
        fn(string $name, array $filter): string => "SUM(CASE WHEN {$filter[1]} THEN 1 ELSE 0 END) AS [f_$name]",
        array_keys(MEMBER_FILTERS),
        MEMBER_FILTERS
    ));
    $row = row_of("SELECT $sums FROM $from", $params);

    return array_combine(array_keys(MEMBER_FILTERS), array_map(fn(string $name): int => (int) ($row["f_$name"] ?? 0), array_keys(MEMBER_FILTERS)));
}

/** The books each of these accounts has out or waiting, as user id => rows (title, call number, status, due date). */
function open_loans_of(array $userIds): array
{
    if (!$userIds) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($userIds), '?'));
    $byUser = [];
    foreach (rows_of(
        "SELECT s.user_id, l.status, c.call_no, b.title, s.due_at, l.pickup_by,
                CASE WHEN l.status = 'BORROWED' AND s.due_at < GETDATE() THEN 1 ELSE 0 END AS is_late
         FROM dbo.libsys_borrow_sessions AS s
         JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status IN ('REQUESTED','ON_HOLD','BORROWED')
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE s.status = 'OPEN' AND s.user_id IN ($marks)
         ORDER BY l.status, c.call_no",
        $userIds
    ) as $row) {
        $byUser[$row['user_id']][] = $row;
    }

    return $byUser;
}

/** The accounts with their counts, as SQL to select from (alias x), and its parameters. $filter is our own SQL. */
function members_source(string $search, string $filter): array
{
    $where = "x.deleted_at IS NULL AND x.status <> 'PENDING' AND $filter";
    $params = [setting_int('strike_window_days'), setting_int('strike_window_days')];
    if ($search !== '') {
        $where .= " AND (x.first_name + ' ' + x.last_name LIKE ? ESCAPE '\\' OR x.employee_no LIKE ? ESCAPE '\\')";
        array_push($params, like_text($search), like_text($search));
    }

    // The counts are worked out in one inner query, so the filters and the sorting can use them.
    $from = "(SELECT u.user_id, u.public_id, u.first_name, u.last_name, u.status, u.deleted_at, u.created_at, t.name AS member_type, t.needs_membership,
                 r.name AS role, e.employee_no,
                 (SELECT MAX(m.ends_at) FROM dbo.libsys_memberships AS m WHERE m.user_id = u.user_id AND m.status = 'ACTIVE' AND m.ends_at > GETDATE()) AS membership_until,
                 (SELECT MAX(s.due_at) FROM dbo.libsys_borrow_sessions AS s WHERE s.user_id = u.user_id AND s.status = 'OPEN') AS due_at,
                 (SELECT COUNT(*) FROM dbo.libsys_borrow_sessions AS s JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status IN ('REQUESTED','ON_HOLD')
                     WHERE s.user_id = u.user_id AND s.status = 'OPEN') AS books_waiting,
                 (SELECT COUNT(*) FROM dbo.libsys_borrow_sessions AS s JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.borrowed_at IS NOT NULL
                     WHERE s.user_id = u.user_id) AS times_borrowed,
                 (SELECT MAX(l.borrowed_at) FROM dbo.libsys_borrow_sessions AS s JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id
                     WHERE s.user_id = u.user_id) AS last_borrowed_at,
                 (SELECT COUNT(*) FROM dbo.libsys_penalties AS p WHERE p.user_id = u.user_id AND p.status = 'ACTIVE'
                     AND (p.type NOT IN ('SUSPENSION','REQUEST_PAUSE') OR p.ends_at > GETDATE())
                     AND (p.type <> 'STRIKE' OR p.created_at >= DATEADD(DAY, -CAST(? AS INT), GETDATE()))) AS active_penalties,
                 (SELECT MAX(p.ends_at) FROM dbo.libsys_penalties AS p WHERE p.user_id = u.user_id AND p.type = 'SUSPENSION' AND p.status = 'ACTIVE' AND p.ends_at > GETDATE()) AS suspended_until,
                 (SELECT COUNT(*) FROM dbo.libsys_penalties AS p WHERE p.user_id = u.user_id AND p.type = 'STRIKE' AND p.status = 'ACTIVE'
                     AND p.created_at >= DATEADD(DAY, -CAST(? AS INT), GETDATE())) AS strikes,
                 (SELECT COUNT(*) FROM dbo.libsys_borrow_sessions AS s JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status = 'BORROWED'
                     WHERE s.user_id = u.user_id AND s.status = 'OPEN') AS books_out,
                 CASE WHEN EXISTS (SELECT 1 FROM dbo.libsys_borrow_sessions AS s JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status = 'BORROWED'
                     WHERE s.user_id = u.user_id AND s.status = 'OPEN' AND s.due_at < GETDATE()) THEN 1 ELSE 0 END AS is_overdue
              FROM dbo.libsys_users AS u
              JOIN dbo.libsys_member_types AS t ON t.member_type_id = u.member_type_id
              JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id
              LEFT JOIN dbo.libsys_employees AS e ON e.employee_id = u.employee_id) AS x
             WHERE $where";

    return [$from, $params];
}

/** Every penalty of these accounts, active ones first, newest first, as user id => rows. */
function penalties_of(array $userIds): array
{
    if (!$userIds) {
        return [];
    }

    $marks = implode(',', array_fill(0, count($userIds), '?'));
    $rows = rows_of(
        "SELECT p.penalty_id, p.user_id, p.type, p.status, p.reason, p.starts_at, p.ends_at, p.resolution_note, p.created_at, p.session_id, l.status AS loan_status, b.title, c.call_no,
                CASE WHEN p.status = 'ACTIVE' AND (p.type NOT IN ('SUSPENSION','REQUEST_PAUSE') OR p.ends_at > GETDATE())
                          AND (p.type <> 'STRIKE' OR p.created_at >= DATEADD(DAY, -CAST(? AS INT), GETDATE())) THEN 1 ELSE 0 END AS is_running
         FROM dbo.libsys_penalties AS p
         LEFT JOIN dbo.libsys_loans AS l ON l.loan_id = p.loan_id
         LEFT JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         LEFT JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE p.user_id IN ($marks)
         ORDER BY CASE WHEN p.status = 'ACTIVE' THEN 0 ELSE 1 END, p.created_at DESC",
        [setting_int('strike_window_days'), ...$userIds]
    );

    $byUser = [];
    foreach ($rows as $row) {
        $byUser[$row['user_id']][] = $row;
    }

    return $byUser;
}

/** One member with the same counts as the Members list, or null (archived and unverified accounts have no member page). */
function find_member(string $publicId): ?array
{
    $user = find_user($publicId);
    if ($user === null) {
        return null;
    }
    [$from, $params] = members_source('', 'x.user_id = ' . (int) $user['user_id']);
    $member = row_of("SELECT x.* FROM $from", $params);

    return $member === null ? null : $member + ['email' => $user['email'], 'phone' => $user['phone'], 'department' => $user['department'],
        'identity_verified_at' => $user['identity_verified_at'], 'last_login_at' => $user['last_login_at']];
}

// ---------------------------------------------------------------------------
// Words for the Members list and the member page
// ---------------------------------------------------------------------------

/** Badge colour of a running penalty. */
const PENALTY_BADGES = ['SUSPENSION' => 'bad', 'STRIKE' => 'bad', 'REQUEST_PAUSE' => 'wait', 'REPLACEMENT' => 'bad', 'HR_REFERRAL' => 'bad', 'MEMBERSHIP_CANCELLED' => 'bad'];

/** Whether they can borrow now, as [text, badge colour]: the most serious reason first. Strikes alone don't stop borrowing. */
function member_standing(array $row): array
{
    return match (true) {
        $row['status'] === 'INACTIVE' => ['Account closed', ''],
        (bool) $row['is_overdue'] => ['Overdue book', 'bad'],
        $row['suspended_until'] !== null => ['Suspended until ' . date('M j', strtotime($row['suspended_until'])), 'bad'],
        $row['active_penalties'] - $row['strikes'] > 0 => ['Has a penalty', 'bad'],
        $row['needs_membership'] && $row['membership_until'] === null => ['No membership', 'wait'],
        $row['strikes'] > 0 => ['Can borrow, ' . $row['strikes'] . ($row['strikes'] == 1 ? ' strike' : ' strikes'), 'wait'],
        default => ['Can borrow', 'ok'],
    };
}

/** The membership, as [text, badge colour or null for plain text]. Employees never need one. */
function member_membership(array $row): array
{
    $reminderDays = setting_int('membership_reminder_days');

    return match (true) {
        !$row['needs_membership'] => ['Free, as an employee', null],
        $row['membership_until'] === null => ['None', ''],
        strtotime($row['membership_until']) < strtotime("+$reminderDays days") => ['Ends ' . format_date($row['membership_until']), 'wait'],
        default => ['Until ' . format_date($row['membership_until']), 'ok'],
    };
}

/** What they have now: [main line, smaller line]. */
function member_borrowing_now(array $row): array
{
    $waiting = $row['books_waiting'] > 0 ? $row['books_waiting'] . ' waiting for pickup or approval' : '';
    if ($row['books_out'] == 0) {
        return [$waiting === '' ? 'Nothing out' : 'Nothing out yet', $waiting];
    }
    $books = $row['books_out'] . ($row['books_out'] == 1 ? ' book' : ' books');

    return [$books, ($row['is_overdue'] ? 'Overdue since ' : 'Due ') . format_date($row['due_at']) . ($waiting === '' ? '' : ", $waiting")];
}

/** A book out or waiting, as [text, badge colour]. */
function open_loan_text(array $loan): array
{
    return match ($loan['status']) {
        'BORROWED' => [($loan['is_late'] ? 'Overdue since ' : 'Due ') . format_date($loan['due_at']), $loan['is_late'] ? 'bad' : 'ok'],
        'ON_HOLD' => ['On the hold shelf until ' . format_date($loan['pickup_by']), 'wait'],
        default => ['Requested, not approved yet', 'wait'],
    };
}

/** How an earlier penalty ended, as [text, badge colour]. */
function penalty_ending(array $penalty): array
{
    return match (true) {
        $penalty['status'] === 'WAIVED' => ['Waived', 'wait'],
        $penalty['status'] === 'RESOLVED' => ['Ended', 'ok'],
        $penalty['type'] === 'STRIKE' => ['No longer counts', ''],
        default => ['Over', 'ok'],
    };
}

/** Until when a running penalty stops them, in words. */
function penalty_until(array $penalty): string
{
    return match (true) {
        $penalty['type'] === 'REPLACEMENT' => 'Until it is replaced, deadline ' . format_date($penalty['ends_at']),
        $penalty['type'] === 'STRIKE' => 'Counts for ' . setting_int('strike_window_days') . ' days',
        $penalty['ends_at'] !== null => 'Until ' . format_date($penalty['ends_at']),
        default => 'Until it is settled',
    };
}

/** What a kind of penalty does, in plain words, with the policy numbers from the settings. */
function penalty_meaning(string $type): string
{
    $strikeLimit = setting_int('strike_limit');

    return match ($type) {
        'SUSPENSION' => "Can't borrow, request or add books until it ends. Renewing books already out still works.",
        'STRIKE' => 'A mark for a borrowing that came back late, or with a Lost book. It counts for ' . setting_int('strike_window_days') . " days and doesn't stop borrowing by itself. $strikeLimit strikes become a " . setting_int('strike_suspension_days') . '-day suspension.',
        'REQUEST_PAUSE' => "Can't request books online until it ends, after " . setting_int('missed_pickup_limit') . ' missed pickups. Borrowing at the desk still works.',
        'REPLACEMENT' => 'Must bring the same book, or a newer edition, by the deadline' . (setting('allow_lost_book_payment') === '1' ? ' (outsiders may pay the listed price instead)' : '') . '. Blocks borrowing until it is settled at the Desk.',
        'HR_REFERRAL' => 'The book was not replaced in time, so HR was told. It closes when the replacement is settled.',
        'MEMBERSHIP_CANCELLED' => 'The book was not replaced in time, so the membership was cancelled. A new one can be bought once the replacement is settled.',
        default => '',
    };
}

/**
 * A member's penalties grouped by what caused them, so one event reads as one story: a Lost book's replacement and
 * strike, or a late borrowing's suspension and strike. Penalties of one borrowing belong together; one without a
 * borrowing (a request pause) stands alone. Each case: title, when, a plain explanation, is_running and its penalties.
 * Cases with something running come first, then the newest.
 */
function penalty_cases(array $penalties): array
{
    $groups = [];
    foreach ($penalties as $penalty) {
        $groups[$penalty['session_id'] === null ? 'p' . $penalty['penalty_id'] : 's' . $penalty['session_id']][] = $penalty;
    }

    $order = array_flip(['REPLACEMENT', 'HR_REFERRAL', 'MEMBERSHIP_CANCELLED', 'SUSPENSION', 'STRIKE', 'REQUEST_PAUSE']);
    $cases = [];
    foreach ($groups as $group) {
        usort($group, fn(array $a, array $b): int => $order[$a['type']] <=> $order[$b['type']]);
        $types = array_column($group, 'type');
        $books = array_values(array_filter($group, fn(array $penalty): bool => $penalty['type'] === 'REPLACEMENT' && $penalty['call_no'] !== null));
        $lost = array_values(array_filter($books, fn(array $penalty): bool => $penalty['loan_status'] === 'LOST'));
        $names = implode(' and ', array_column($books, 'call_no'));
        $strikeLimit = setting_int('strike_limit');
        $lateReason = array_values(array_filter(array_column(array_filter($group, fn(array $penalty): bool => $penalty['type'] === 'SUSPENSION'), 'reason'), fn(string $reason): bool => str_starts_with($reason, 'Returned ')))[0] ?? null;

        [$title, $story] = match (true) {
            in_array('REQUEST_PAUSE', $types, true) => ['Missed pickups', setting_int('missed_pickup_limit') . ' requests were not picked up in time, so online requests are paused. Borrowing at the desk still works.'],
            $lost !== [] => [$names . (count($books) === 1 ? ' was lost' : ' were lost'), 'Not returned ' . setting_int('lost_after_overdue_days') . ' days after the due date, so it counts as Lost. They replace the book, and the strike records that the borrowing went wrong.'],
            $books !== [] => [$names . ' came back unusable', 'Damaged beyond repair, so they replace the book.' . (in_array('STRIKE', $types, true) ? ' It was also late, which gave the suspension and the strike.' : '')],
            default => ['Borrowing ' . lcfirst($lateReason ?? 'Returned late'), 'A suspension as long as the delay (at most ' . setting_int('max_suspension_days') . " days), and a strike. $strikeLimit strikes in " . setting_int('strike_window_days') . ' days give a ' . setting_int('strike_suspension_days') . '-day suspension.'],
        };
        $lateSuspension = array_filter($group, fn(array $penalty): bool => $penalty['type'] === 'SUSPENSION' && !str_contains($penalty['reason'], 'strikes'));
        if ($lost !== [] && $lateSuspension) {
            $story .= ' The suspension is for the days late: ' . lcfirst(array_values($lateSuspension)[0]['reason']) . '.';
        }
        if (count(array_filter($group, fn(array $penalty): bool => $penalty['type'] === 'SUSPENSION' && str_contains($penalty['reason'], 'strikes'))) > 0) {
            $story .= " This was strike $strikeLimit, so the suspension is " . setting_int('strike_suspension_days') . ' days.';
        }
        if (array_intersect(['HR_REFERRAL', 'MEMBERSHIP_CANCELLED'], $types)) {
            $story .= ' It was not replaced in time, so ' . (in_array('HR_REFERRAL', $types, true) ? 'HR was told.' : 'the membership was cancelled.');
        }

        $cases[] = [
            'title' => $title,
            'book' => count($books) === 1 ? $books[0]['title'] : null,
            'when' => min(array_map(fn(array $penalty): string => $penalty['starts_at'] ?? $penalty['created_at'], $group)),
            'story' => $story,
            'is_running' => in_array(1, array_map('intval', array_column($group, 'is_running')), true),
            'penalties' => $group,
        ];
    }

    usort($cases, fn(array $a, array $b): int => [$b['is_running'], $b['when']] <=> [$a['is_running'], $a['when']]);

    return $cases;
}

/** A penalty's state, as [text, badge colour]: running, or how it ended. */
function penalty_state(array $penalty): array
{
    return $penalty['is_running'] ? ['Running', 'bad'] : penalty_ending($penalty);
}
