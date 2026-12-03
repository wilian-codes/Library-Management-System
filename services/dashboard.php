<?php
// Read-only numbers for the dashboards.

require_once __DIR__ . '/reports.php';

/** Each number is ['label', 'value', 'warn']. */
function librarian_numbers(): array
{
    $cash = db()->query(
        "SELECT COALESCE(SUM(amount), 0) FROM dbo.libsys_transactions
         WHERE method = 'CASH' AND status = 'PAID' AND paid_at >= CAST(GETDATE() AS DATE)"
    )->fetchColumn();

    return [
        ['Requests to approve', $toApprove = count_of("SELECT COUNT(*) FROM dbo.libsys_loans WHERE status = 'REQUESTED'"), $toApprove > 0],
        ['Pickups waiting', count_of("SELECT COUNT(DISTINCT session_id) FROM dbo.libsys_loans WHERE status = 'ON_HOLD'"), false],
        ['Hold shelf to clear', $clear = count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE status = 'AVAILABLE' AND place = 'HOLD_SHELF' AND deleted_at IS NULL"), $clear > 0],
        ['Cash today', format_money($cash), false],
        ['Payments pending', count_of("SELECT COUNT(*) FROM dbo.libsys_transactions WHERE status = 'PENDING'"), false],
        ['Missing books', count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE status = 'MISSING' AND deleted_at IS NULL"), false],
        ['Repair shelf', count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE status = 'REPAIR' AND deleted_at IS NULL"), false],
    ];
}

function shelf_assistant_numbers(): array
{
    $justReturned = count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE place = 'JUST_RETURNED' AND deleted_at IS NULL");

    return [
        ['Requests to approve', $toApprove = count_of("SELECT COUNT(*) FROM dbo.libsys_loans WHERE status = 'REQUESTED'"), $toApprove > 0],
        ['Just returned shelf', $justReturned, $justReturned > setting_int('reshelve_alert_count')],
        ['Shelves to check today', count_of(
            "SELECT COUNT(*) FROM dbo.libsys_shelves AS s
             WHERE s.deleted_at IS NULL AND NOT EXISTS (
                 SELECT 1 FROM dbo.libsys_shelf_checks AS c
                 WHERE c.shelf_id = s.shelf_id AND c.status = 'DONE' AND c.finished_at >= CAST(GETDATE() AS DATE))"
        ), false],
        ['Flagged by runs', count_of(
            'SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE reshelve_skips >= ? AND deleted_at IS NULL',
            [setting_int('reshelve_skip_limit')]
        ), false],
    ];
}

/** The admin is IT: accounts and sign-ins. */
function admin_numbers(): array
{
    $pending = count_of("SELECT COUNT(*) FROM dbo.libsys_users WHERE status = 'PENDING' AND deleted_at IS NULL");

    return [
        ['Active accounts', count_of("SELECT COUNT(*) FROM dbo.libsys_users WHERE status = 'ACTIVE' AND deleted_at IS NULL"), false],
        ['Waiting for email check', $pending, false],
        ['Staff accounts', count_of("SELECT COUNT(*) FROM dbo.libsys_users AS u JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id WHERE r.name <> 'MEMBER' AND u.deleted_at IS NULL"), false],
        ['Logins today', count_of("SELECT COUNT(*) FROM dbo.libsys_audit_logs WHERE action = 'LOGIN' AND created_at >= CAST(GETDATE() AS DATE)"), false],
    ];
}

/** Borrowed plus read inside, since the start. */
function most_used_books(): array
{
    return most_used(5, '2000-01-01', date('Y-m-d'));
}

function loans_per_month(): array
{
    return rows_of(
        "SELECT CONVERT(CHAR(7), borrowed_at, 126) AS month, COUNT(*) AS loans
         FROM dbo.libsys_loans
         WHERE borrowed_at >= DATEADD(MONTH, -5, DATEFROMPARTS(YEAR(GETDATE()), MONTH(GETDATE()), 1))
         GROUP BY CONVERT(CHAR(7), borrowed_at, 126)
         ORDER BY month DESC"
    );
}

function recent_activity(): array
{
    return rows_of(
        "SELECT TOP 10 a.created_at, a.action, a.module, COALESCE(u.first_name + ' ' + u.last_name, 'System or unknown') AS who
         FROM dbo.libsys_audit_logs AS a
         LEFT JOIN dbo.libsys_users AS u ON u.user_id = a.user_id
         ORDER BY a.created_at DESC, a.log_id DESC"
    );
}

/** How far a borrowing is: days used, days in total, and the words. Null when no book is out yet. */
function due_clock(?array $session): ?array
{
    if (($session['due_at'] ?? null) === null || $session['first_borrowed_at'] === null) {
        return null;
    }

    $day = fn(string $date): DateTimeImmutable => new DateTimeImmutable(date('Y-m-d', strtotime($date)));
    $total = max(1, (int) $day($session['first_borrowed_at'])->diff($day($session['due_at']))->format('%r%a'));
    $left = (int) $day('today')->diff($day($session['due_at']))->format('%r%a');

    return [
        'total' => $total,
        'left' => max(0, $left),
        'used' => min($total, max(0, $total - $left)),
        'text' => match (true) {
            $left < 0 => abs($left) === 1 ? '1 day late' : abs($left) . ' days late',
            $left === 0 => 'Due today',
            $left === 1 => '1 day left',
            default => "$left days left",
        },
    ];
}

/** The books of the member's open borrowing: out, on hold or requested. */
function my_books(int $userId): array
{
    return rows_of(
        "SELECT b.title, c.call_no, l.public_id, l.status, l.pickup_by, s.due_at,
                CASE WHEN l.status = 'BORROWED' AND s.due_at < GETDATE() THEN 1 ELSE 0 END AS is_overdue
         FROM dbo.libsys_borrow_sessions AS s
         JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status IN ('BORROWED','ON_HOLD','REQUESTED')
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE s.user_id = ? AND s.status = 'OPEN'
         ORDER BY l.status, b.title",
        [$userId]
    );
}

/** Active now. A penalty whose end passed is hidden, except a replacement: its end date is only a deadline. */
function my_penalties(int $userId): array
{
    return rows_of(
        "SELECT type, reason, ends_at FROM dbo.libsys_penalties
         WHERE user_id = ? AND status = 'ACTIVE'
           AND (type NOT IN ('SUSPENSION','REQUEST_PAUSE') OR ends_at > GETDATE())
           AND (type <> 'STRIKE' OR created_at >= DATEADD(DAY, -CAST(? AS INT), GETDATE()))
         ORDER BY created_at DESC",
        [$userId, setting_int('strike_window_days')]
    );
}

/** The last day covered by a paid membership that is running now, following ones included. Null if none. */
function my_membership_end(int $userId): ?string
{
    $statement = db()->prepare(
        "SELECT MAX(ends_at) FROM dbo.libsys_memberships
         WHERE user_id = ? AND status = 'ACTIVE' AND EXISTS (
             SELECT 1 FROM dbo.libsys_memberships AS m
             WHERE m.user_id = ? AND m.status = 'ACTIVE' AND GETDATE() >= m.starts_at AND GETDATE() < m.ends_at)"
    );
    $statement->execute([$userId, $userId]);

    return $statement->fetchColumn() ?: null;
}

// ---------------------------------------------------------------------------
// A member's own history
// ---------------------------------------------------------------------------

/** Filters of the history page: name => [label, SQL condition]. The SQL is our own. */
const HISTORY_FILTERS = [
    'all' => ['All', '1 = 1'],
    'now' => ['Out or waiting', "l.status IN ('REQUESTED','ON_HOLD','BORROWED')"],
    'returned' => ['Returned', "l.status = 'RETURNED'"],
    'issues' => ['Issues', "(l.status IN ('LOST','EXPIRED','DECLINED') OR l.return_condition IN ('DAMAGED','UNUSABLE') OR l.returned_via = 'FOUND'
                              OR DATEDIFF(DAY, s.due_at, l.returned_at) > 0 OR (l.status = 'BORROWED' AND s.due_at < GETDATE()))"],
];

/** Every book the member requested or borrowed, newest first, one page at a time. */
function my_history(int $userId, string $filter, string $search, int $page): array
{
    $where = 's.user_id = ? AND ' . HISTORY_FILTERS[$filter][1];
    $params = [$userId];

    if ($search !== '') {
        $where .= " AND (b.title LIKE ? ESCAPE '\\' OR c.call_no LIKE ? ESCAPE '\\')";
        array_push($params, like_text($search), like_text($search));
    }

    return page_of(
        "l.public_id, l.status, l.channel, l.requested_at, l.ready_at, l.borrowed_at, l.returned_at, l.returned_via, l.return_condition,
         l.cancelled_at, l.lost_at, l.decline_reason, l.pickup_by, l.created_at, s.due_at, b.book_id, b.title, b.cover_url, b.category_id, g.code, g.name AS category, c.call_no,
         CASE WHEN l.returned_at IS NOT NULL AND DATEDIFF(DAY, s.due_at, l.returned_at) > 0 THEN DATEDIFF(DAY, s.due_at, l.returned_at) ELSE 0 END AS late_days,
         CASE WHEN l.status = 'BORROWED' AND s.due_at < GETDATE() THEN 1 ELSE 0 END AS is_overdue",
        "dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE $where",
        sort_order(['book' => 'b.title', 'requested' => 'l.requested_at', 'borrowed' => 'l.borrowed_at', 'due' => 's.due_at', 'returned' => 'l.returned_at', 'status' => 'l.status'],
            'l.created_at DESC, l.loan_id DESC', 'l.loan_id DESC'),
        $params,
        $page
    );
}

/** Totals for the top of the history page. */
function my_history_totals(int $userId): array
{
    return row_of(
        "SELECT COUNT(CASE WHEN l.borrowed_at IS NOT NULL THEN 1 END) AS borrowed,
                COUNT(CASE WHEN l.status = 'RETURNED' AND DATEDIFF(DAY, s.due_at, l.returned_at) <= 0 THEN 1 END) AS on_time,
                COUNT(CASE WHEN l.status = 'RETURNED' AND DATEDIFF(DAY, s.due_at, l.returned_at) > 0 THEN 1 END) AS late,
                COUNT(CASE WHEN l.status IN ('REQUESTED','ON_HOLD','BORROWED') THEN 1 END) AS now
         FROM dbo.libsys_loans AS l JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         WHERE s.user_id = ?",
        [$userId]
    );
}

/** What happened to one loan, in the member's words: [badge class, status, note]. */
function history_status(array $row): array
{
    $late = (int) $row['late_days'];
    $note = match (true) {
        $row['return_condition'] === 'UNUSABLE' => 'Returned damaged, to be replaced',
        $row['return_condition'] === 'DAMAGED' => 'Returned damaged, sent for repair',
        $row['returned_via'] === 'FOUND' => 'Found in the library and checked in',
        $row['status'] === 'DECLINED' => (string) $row['decline_reason'],
        $row['status'] === 'EXPIRED' => 'Not picked up by ' . format_date($row['pickup_by']),
        default => '',
    };

    return match ($row['status']) {
        'REQUESTED' => ['wait', 'Requested', 'Being taken from the shelf'],
        'ON_HOLD' => ['wait', 'Ready at the desk', 'Pick up by ' . format_date($row['pickup_by'])],
        'BORROWED' => $row['is_overdue'] ? ['bad', 'Overdue', 'Was due ' . format_date($row['due_at'])] : ['ok', 'Out', ''],
        'RETURNED' => $late > 0 ? ['bad', 'Returned late', $late . ($late === 1 ? ' day' : ' days') . ' late' . ($note === '' ? '' : ". $note")] : [$note === '' ? 'ok' : 'wait', 'Returned', $note],
        'LOST' => ['bad', 'Lost', 'Marked lost ' . format_date($row['lost_at'])],
        'CANCELLED' => ['', 'Cancelled', ''],
        'DECLINED' => ['bad', 'Declined', $note],
        'EXPIRED' => ['bad', 'Not picked up', $note],
        default => ['', label_of($row['status']), $note],
    };
}

/** The member's payments: memberships and lost books. */
function my_transactions(int $userId): array
{
    return rows_of(
        "SELECT TOP 50 t.public_id, t.type, t.amount, t.method, t.status, t.created_at, t.paid_at, t.void_reason, p.name AS plan_name, b.title
         FROM dbo.libsys_transactions AS t
         LEFT JOIN dbo.libsys_memberships AS m ON m.membership_id = t.membership_id
         LEFT JOIN dbo.libsys_membership_plans AS p ON p.plan_id = m.plan_id
         LEFT JOIN dbo.libsys_loans AS l ON l.loan_id = t.loan_id
         LEFT JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         LEFT JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE t.user_id = ? ORDER BY t.created_at DESC, t.transaction_id DESC",
        [$userId]
    );
}

// ---------------------------------------------------------------------------
// Charts for the staff dashboard. Dates are Y-m-d, the last day included.
// ---------------------------------------------------------------------------

/** Copies by what is happening to them. */
function copies_by_status(): array
{
    return array_map(fn(array $row): array => [label_of($row['status']), $row['copies']], rows_of(
        "SELECT status, COUNT(*) AS copies FROM dbo.libsys_book_copies WHERE deleted_at IS NULL
         GROUP BY status ORDER BY CASE status WHEN 'AVAILABLE' THEN 1 WHEN 'ON_LOAN' THEN 2 WHEN 'REQUESTED' THEN 3 WHEN 'ON_HOLD' THEN 4 ELSE 5 END, status"
    ));
}

/** Online requests made in the range, by where they ended up. */
function requests_by_status(string $from, string $to): array
{
    return array_map(fn(array $row): array => [request_status_label($row['status']), $row['requests']], rows_of(
        "SELECT status, COUNT(*) AS requests FROM dbo.libsys_loans
         WHERE channel = 'ONLINE' AND requested_at >= CAST(? AS DATE) AND requested_at < DATEADD(DAY, 1, CAST(? AS DATE))
         GROUP BY status ORDER BY COUNT(*) DESC",
        [$from, $to]
    ));
}

/** A request's status in the words of the Requests page. */
function request_status_label(string $status): string
{
    return match ($status) {
        'REQUESTED' => 'To approve',
        'ON_HOLD' => 'Ready for pickup',
        'BORROWED' => 'Picked up',
        'RETURNED' => 'Completed',
        default => label_of($status),
    };
}

/** Loans per month in the range, oldest first, for a chart. */
function loans_chart_points(string $from, string $to): array
{
    return array_map(fn(array $row): array => [date('M', strtotime($row[0])), $row[1], $row[0]], array_reverse(report_loans_per_month($from, $to)));
}

/** Money taken per day in the range, oldest first, for a chart. */
function payments_chart_points(string $from, string $to): array
{
    return array_map(fn(array $row): array => [date('M j', strtotime($row['day'])), (float) $row['total'], format_date($row['day'])], rows_of(
        "SELECT CAST(paid_at AS DATE) AS day, SUM(amount) AS total FROM dbo.libsys_transactions
         WHERE status = 'PAID' AND paid_at >= CAST(? AS DATE) AND paid_at < DATEADD(DAY, 1, CAST(? AS DATE))
         GROUP BY CAST(paid_at AS DATE) ORDER BY day",
        [$from, $to]
    ));
}

/** Logins per day for the last two weeks, for the admin. */
function logins_chart_points(): array
{
    $counts = array_column(rows_of(
        "SELECT CONVERT(CHAR(10), created_at, 23) AS day, COUNT(*) AS logins FROM dbo.libsys_audit_logs
         WHERE action = 'LOGIN' AND created_at >= DATEADD(DAY, -13, CAST(GETDATE() AS DATE))
         GROUP BY CONVERT(CHAR(10), created_at, 23)"
    ), 'logins', 'day');

    return array_map(function (int $back) use ($counts): array {
        $day = date('Y-m-d', strtotime("-$back days"));
        return [date('j', strtotime($day)), (int) ($counts[$day] ?? 0), format_date($day)];
    }, range(13, 0));
}

/** Accounts by role and status, for the admin. */
function accounts_by_role(): array
{
    return array_map(fn(array $row): array => [label_of($row['name']), $row['accounts']], rows_of(
        "SELECT r.name, COUNT(*) AS accounts FROM dbo.libsys_users AS u JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id
         WHERE u.deleted_at IS NULL GROUP BY r.name ORDER BY COUNT(*) DESC"
    ));
}
