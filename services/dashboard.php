<?php
// Read-only numbers for the dashboards.

require_once __DIR__ . '/reports.php';

// ---------------------------------------------------------------------------
// Staff dashboards: only what needs someone now, then a few everyday numbers.
// An attention item is [title, count, what it means, icon, page or null, button, tone 'bad' or 'warn'].
// A number is [label, value, icon, page]. Items with a count of 0 are left out by the page.
// ---------------------------------------------------------------------------

function attention_item(string $title, int $count, string $text, string $icon, ?string $page, string $button, string $tone = 'warn'): array
{
    return compact('title', 'count', 'text', 'icon', 'page', 'button', 'tone');
}

function count_requests_to_approve(): int
{
    return count_of("SELECT COUNT(*) FROM dbo.libsys_loans WHERE status = 'REQUESTED'");
}

function count_missing_copies(): int
{
    return count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE status = 'MISSING' AND deleted_at IS NULL");
}

function librarian_attention(): array
{
    return [
        attention_item('Requests to approve', count_requests_to_approve(), 'Members asked for these online. Take them from the shelf and approve them.', 'cart', 'pages/requests.php', 'Approve them'),
        attention_item('Overdue borrowings', count_of(
            "SELECT COUNT(DISTINCT s.user_id) FROM dbo.libsys_borrow_sessions AS s
             JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status = 'BORROWED'
             WHERE s.status = 'OPEN' AND s.due_at < GETDATE()"
        ), 'Members with a book past its due date. They can\'t borrow until it is back.', 'clock', 'pages/reports.php#overdue', 'See who', 'bad'),
        attention_item('Hold shelf to clear', count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE status = 'AVAILABLE' AND place = 'HOLD_SHELF' AND deleted_at IS NULL"),
            'Holds that expired or were cancelled. Move them to the Just returned shelf.', 'shelf', 'pages/requests.php?show=ready', 'Clear them'),
        attention_item('Books to be replaced', count_of("SELECT COUNT(*) FROM dbo.libsys_penalties WHERE type = 'REPLACEMENT' AND status = 'ACTIVE'"),
            'Lost or ruined books that members still have to replace or pay for.', 'alert', 'pages/members.php?show=attention', 'See members', 'bad'),
        attention_item('Online payments pending', count_of("SELECT COUNT(*) FROM dbo.libsys_transactions WHERE status = 'PENDING' AND method = 'ONLINE'"),
            'Paid or abandoned at PayMongo. Check them so memberships start.', 'money', 'pages/transactions.php?status=PENDING', 'Check them'),
        attention_item('Repair shelf', count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE status = 'REPAIR' AND deleted_at IS NULL"),
            'Damaged books waiting. Mark them Repaired or withdraw them on their book page.', 'tool', 'pages/reports.php#repair', 'See them'),
        attention_item('Missing books', count_missing_copies(), 'Not found where they should be. They become Lost after ' . setting_int('missing_to_lost_days') . ' days.', 'find', 'pages/reports.php#missing', 'See them'),
    ];
}

function librarian_glance(): array
{
    $cash = (string) db()->query(
        "SELECT COALESCE(SUM(amount), 0) FROM dbo.libsys_transactions WHERE method = 'CASH' AND status = 'PAID' AND paid_at >= CAST(GETDATE() AS DATE)"
    )->fetchColumn();

    return [
        ['Pickups waiting', count_of("SELECT COUNT(DISTINCT session_id) FROM dbo.libsys_loans WHERE status = 'ON_HOLD'"), 'clock', 'pages/requests.php?show=ready'],
        ['Checkouts today', count_of('SELECT COUNT(*) FROM dbo.libsys_loans WHERE borrowed_at >= CAST(GETDATE() AS DATE)'), 'scan', 'pages/desk.php'],
        ['Returns today', count_of('SELECT COUNT(*) FROM dbo.libsys_loans WHERE returned_at >= CAST(GETDATE() AS DATE)'), 'back', 'pages/desk.php'],
        ['Books out now', count_of("SELECT COUNT(*) FROM dbo.libsys_loans WHERE status = 'BORROWED'"), 'book', 'pages/members.php?show=borrowing'],
        ['Cash today', format_money($cash), 'money', 'pages/transactions.php'],
    ];
}

function shelf_assistant_attention(): array
{
    $justReturned = count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE place = 'JUST_RETURNED' AND deleted_at IS NULL");
    $alert = setting_int('reshelve_alert_count');

    return [
        attention_item('Requests to pull', count_requests_to_approve(), 'Take these from the shelves to the hold shelf and approve them.', 'cart', 'pages/requests.php', 'Start the run'),
        attention_item('Just returned shelf is full', $justReturned > $alert ? $justReturned : 0, "More than $alert books are waiting. Do a reshelving run now.", 'back', 'pages/reshelve.php', 'Reshelve', 'bad'),
        attention_item('Shelves to check today', count_of(
            "SELECT COUNT(*) FROM dbo.libsys_shelves AS s
             WHERE s.deleted_at IS NULL AND NOT EXISTS (
                 SELECT 1 FROM dbo.libsys_shelf_checks AS c
                 WHERE c.shelf_id = s.shelf_id AND c.status = 'DONE' AND c.finished_at >= CAST(GETDATE() AS DATE))"
        ), 'Read the spines before opening, while nobody is reading.', 'check', 'pages/shelf_checks.php', 'Check a shelf'),
        attention_item('Flagged by reshelving runs', count_of(
            'SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE reshelve_skips >= ? AND deleted_at IS NULL', [setting_int('reshelve_skip_limit')]
        ), 'Left on the Just returned list run after run. Look for them on the next shelf check.', 'alert', 'pages/shelf_checks.php', 'See shelf checks'),
    ];
}

function shelf_assistant_glance(): array
{
    return [
        ['On the Just returned shelf', count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE place = 'JUST_RETURNED' AND deleted_at IS NULL"), 'back', 'pages/reshelve.php'],
        ['On the hold shelf', count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE place = 'HOLD_SHELF' AND deleted_at IS NULL"), 'shelf', 'pages/requests.php?show=ready'],
        ['Read inside today', count_of('SELECT COUNT(*) FROM dbo.libsys_in_library_uses WHERE recorded_at >= CAST(GETDATE() AS DATE)'), 'book', 'pages/desk.php'],
        ['Missing books', count_missing_copies(), 'find', 'pages/shelf_checks.php'],
    ];
}

/** The admin is IT: the nightly job, sign-ins and accounts. */
function admin_attention(): array
{
    $lastRun = setting('last_job_run_at');
    $isLate = $lastRun === '' || strtotime($lastRun) < strtotime('-26 hours');

    return [
        attention_item('Nightly job is late', $isLate ? 1 : 0, $lastRun === ''
            ? 'It has never run. Reminders, expiries, Lost marking and payment checks wait for it. Schedule jobs/nightly.php in Task Scheduler.'
            : 'It last ran ' . format_time($lastRun) . '. Reminders, expiries and Lost marking wait for it.', 'clock', null, '', 'bad'),
        attention_item('Locked accounts', count_of('SELECT COUNT(*) FROM dbo.libsys_users WHERE locked_until > GETDATE() AND deleted_at IS NULL'),
            'Too many wrong passwords. They open again on their own after ' . setting_int('login_lock_minutes') . ' minutes.', 'user', 'pages/audit_logs.php?action=LOGIN_FAILED', 'See the attempts', 'bad'),
        attention_item('Failed logins today', count_of("SELECT COUNT(*) FROM dbo.libsys_audit_logs WHERE action = 'LOGIN_FAILED' AND created_at >= CAST(GETDATE() AS DATE)"),
            'Wrong passwords or unknown emails. Many from one place can mean someone is guessing.', 'alert', 'pages/audit_logs.php?action=LOGIN_FAILED', 'See them'),
    ];
}

function admin_glance(): array
{
    return [
        ['Active accounts', count_of("SELECT COUNT(*) FROM dbo.libsys_users WHERE status = 'ACTIVE' AND deleted_at IS NULL"), 'users', 'pages/users.php?status=ACTIVE'],
        ['Staff accounts', count_of("SELECT COUNT(*) FROM dbo.libsys_users AS u JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id WHERE r.name <> 'MEMBER' AND u.deleted_at IS NULL"), 'user', 'pages/users.php'],
        ['New this week', count_of('SELECT COUNT(*) FROM dbo.libsys_users WHERE created_at >= DATEADD(DAY, -7, GETDATE()) AND deleted_at IS NULL'), 'spark', 'pages/users.php'],
        ['Waiting for email code', count_of("SELECT COUNT(*) FROM dbo.libsys_users WHERE status = 'PENDING' AND deleted_at IS NULL"), 'mail', 'pages/users.php?status=PENDING'],
        ['Logins today', count_of("SELECT COUNT(*) FROM dbo.libsys_audit_logs WHERE action = 'LOGIN' AND created_at >= CAST(GETDATE() AS DATE)"), 'log', 'pages/audit_logs.php?action=LOGIN'],
    ];
}

/** The shelf assistant's day (CLAUDE.md 6). Not a setting, on purpose: [start time, what, page]. */
const FLOOR_ROUTINE = [
    ['07:00', 'Shelf checks, before opening', 'pages/shelf_checks.php'],
    ['08:00', 'Pull run: approve requests', 'pages/requests.php'],
    ['09:00', 'Reshelving run', 'pages/reshelve.php'],
    ['12:00', 'On the floor, helping readers', null],
    ['13:00', 'Sweep, then a pull run', 'pages/requests.php'],
    ['14:30', 'Helping readers, labels, repairs', null],
    ['16:00', 'Pull run and reshelving run', 'pages/reshelve.php'],
    ['18:00', 'Closing sweep', 'pages/desk.php'],
];

/** The routine with the step happening now marked: rows of [time, what, page, 'done'|'now'|'next']. */
function floor_routine_now(?string $time = null): array
{
    $time ??= date('H:i');
    $current = -1;
    foreach (FLOOR_ROUTINE as $index => [$start]) {
        if ($time >= $start) {
            $current = $index;
        }
    }

    return array_map(fn(int $index, array $step): array => [...$step, $index < $current ? 'done' : ($index === $current ? 'now' : 'next')],
        array_keys(FLOOR_ROUTINE), FLOOR_ROUTINE);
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
