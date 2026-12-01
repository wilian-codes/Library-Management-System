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
        ['Pickups waiting', count_of("SELECT COUNT(DISTINCT session_id) FROM dbo.libsys_loans WHERE status = 'ON_HOLD'"), false],
        ['Hold shelf to clear', $clear = count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE status = 'AVAILABLE' AND place = 'HOLD_SHELF' AND deleted_at IS NULL"), $clear > 0],
        ['Cash today', format_money($cash), false],
        ['Payments pending', count_of("SELECT COUNT(*) FROM dbo.libsys_transactions WHERE status = 'PENDING'"), false],
        ['Penalties to review', count_of("SELECT COUNT(*) FROM dbo.libsys_penalties WHERE status = 'ACTIVE' AND type IN ('REPLACEMENT','HR_REFERRAL')"), false],
        ['Missing books', count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE status = 'MISSING' AND deleted_at IS NULL"), false],
        ['Repair shelf', count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE status = 'REPAIR' AND deleted_at IS NULL"), false],
    ];
}

function shelf_assistant_numbers(): array
{
    $justReturned = count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE place = 'JUST_RETURNED' AND deleted_at IS NULL");

    return [
        ['Books to pull', count_of("SELECT COUNT(*) FROM dbo.libsys_loans WHERE status = 'REQUESTED'"), false],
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

function admin_numbers(): array
{
    return [
        ['Books', count_of('SELECT COUNT(*) FROM dbo.libsys_books WHERE deleted_at IS NULL'), false],
        ['Copies', count_of('SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE deleted_at IS NULL'), false],
        ['Active accounts', count_of("SELECT COUNT(*) FROM dbo.libsys_users WHERE status = 'ACTIVE' AND deleted_at IS NULL"), false],
        ['Books on loan', count_of("SELECT COUNT(*) FROM dbo.libsys_loans WHERE status = 'BORROWED'"), false],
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
