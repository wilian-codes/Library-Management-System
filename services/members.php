<?php
// The librarian's view of members: who is blocked, and why. Freeing someone means waiving a penalty with a reason.

require_once __DIR__ . '/penalties.php';

/** Filters of the Members page: name => [label, SQL]. The SQL is our own. */
const MEMBER_FILTERS = [
    '' => ['Everyone', '1 = 1'],
    'blocked' => ['With an active penalty', 'x.active_penalties > 0'],
    'suspended' => ['Suspended', 'x.suspended_until IS NOT NULL'],
    'strikes' => ['With strikes', 'x.strikes > 0'],
    'overdue' => ['With an overdue book', 'x.is_overdue = 1'],
];

/** One page of accounts with their penalty counts. */
function list_members(string $search, string $show, int $page): array
{
    [$from, $params] = members_source($search, MEMBER_FILTERS[$show][1]);

    return page_of(
        'x.*',
        $from,
        sort_order(['name' => 'x.last_name, x.first_name', 'type' => 'x.member_type', 'penalties' => 'x.active_penalties', 'strikes' => 'x.strikes', 'out' => 'x.books_out'],
            'x.active_penalties DESC, x.last_name, x.first_name', 'x.user_id'),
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
    $from = "(SELECT u.user_id, u.public_id, u.first_name, u.last_name, u.status, u.deleted_at, t.name AS member_type, r.name AS role, e.employee_no,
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

/** Every penalty of these accounts in the last year, active ones first, as user id => rows. */
function penalties_of(array $userIds): array
{
    if (!$userIds) {
        return [];
    }

    $marks = implode(',', array_fill(0, count($userIds), '?'));
    $rows = rows_of(
        "SELECT p.penalty_id, p.user_id, p.type, p.status, p.reason, p.starts_at, p.ends_at, p.resolution_note, p.created_at, b.title, c.call_no,
                CASE WHEN p.status = 'ACTIVE' AND (p.type NOT IN ('SUSPENSION','REQUEST_PAUSE') OR p.ends_at > GETDATE())
                          AND (p.type <> 'STRIKE' OR p.created_at >= DATEADD(DAY, -CAST(? AS INT), GETDATE())) THEN 1 ELSE 0 END AS is_running
         FROM dbo.libsys_penalties AS p
         LEFT JOIN dbo.libsys_loans AS l ON l.loan_id = p.loan_id
         LEFT JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         LEFT JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE p.user_id IN ($marks) AND (p.status = 'ACTIVE' OR p.created_at >= DATEADD(YEAR, -1, GETDATE()))
         ORDER BY CASE WHEN p.status = 'ACTIVE' THEN 0 ELSE 1 END, p.created_at DESC",
        [setting_int('strike_window_days'), ...$userIds]
    );

    $byUser = [];
    foreach ($rows as $row) {
        $byUser[$row['user_id']][] = $row;
    }

    return $byUser;
}
