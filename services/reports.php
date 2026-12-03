<?php
// Read-only reports. Dates are Y-m-d, the last day included.

require_once __DIR__ . '/penalties.php';

function report_overdue(): array
{
    $rows = rows_of(
        "SELECT u.first_name, u.last_name, b.title, c.call_no, s.due_at
         FROM dbo.libsys_borrow_sessions AS s
         JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status = 'BORROWED'
         JOIN dbo.libsys_users AS u ON u.user_id = s.user_id
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE s.status = 'OPEN' AND s.due_at < GETDATE()
         ORDER BY s.due_at, u.last_name"
    );

    return array_map(fn(array $row): array => [
        "{$row['first_name']} {$row['last_name']}", $row['title'], $row['call_no'], format_date($row['due_at']), late_days($row['due_at'], time()),
    ], $rows);
}

function report_missing_and_lost(): array
{
    $rows = rows_of(
        "SELECT c.call_no, b.title, c.status, c.missing_since, c.listed_price
         FROM dbo.libsys_book_copies AS c JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE c.status IN ('MISSING','LOST') AND c.deleted_at IS NULL
         ORDER BY c.status, c.call_no"
    );

    return array_map(fn(array $row): array => [
        $row['call_no'], $row['title'], label_of($row['status']), format_date($row['missing_since']), $row['listed_price'] === null ? '' : format_money($row['listed_price']),
    ], $rows);
}

/** Borrowed plus read inside. */
function most_used(int $top, string $from, string $to): array
{
    return rows_of(
        "SELECT TOP $top b.title, SUM(u.borrowed) AS borrowed, SUM(u.inside) AS inside, COUNT(*) AS uses
         FROM (SELECT copy_id, 1 AS borrowed, 0 AS inside FROM dbo.libsys_loans WHERE borrowed_at >= CAST(? AS DATE) AND borrowed_at < DATEADD(DAY, 1, CAST(? AS DATE))
               UNION ALL
               SELECT copy_id, 0, 1 FROM dbo.libsys_in_library_uses WHERE recorded_at >= CAST(? AS DATE) AND recorded_at < DATEADD(DAY, 1, CAST(? AS DATE))) AS u
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = u.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         GROUP BY b.book_id, b.title
         ORDER BY uses DESC, b.title",
        [$from, $to, $from, $to]
    );
}

function report_loans_per_month(string $from, string $to): array
{
    $rows = rows_of(
        'SELECT CONVERT(CHAR(7), borrowed_at, 126) AS month, COUNT(*) AS loans FROM dbo.libsys_loans
         WHERE borrowed_at >= CAST(? AS DATE) AND borrowed_at < DATEADD(DAY, 1, CAST(? AS DATE))
         GROUP BY CONVERT(CHAR(7), borrowed_at, 126) ORDER BY month DESC',
        [$from, $to]
    );

    return array_map(fn(array $row): array => [date('F Y', strtotime($row['month'] . '-01')), $row['loans']], $rows);
}

function report_payments_per_day(string $from, string $to): array
{
    $rows = rows_of(
        "SELECT CAST(paid_at AS DATE) AS day, method, COUNT(*) AS payments, SUM(amount) AS total FROM dbo.libsys_transactions
         WHERE status = 'PAID' AND paid_at >= CAST(? AS DATE) AND paid_at < DATEADD(DAY, 1, CAST(? AS DATE))
         GROUP BY CAST(paid_at AS DATE), method ORDER BY day DESC, method",
        [$from, $to]
    );

    return array_map(fn(array $row): array => [format_date($row['day']), label_of($row['method']), $row['payments'], format_money($row['total'])], $rows);
}

/** Damaged books on the repair shelf, oldest first. */
function report_repair(): array
{
    $rows = rows_of(
        "SELECT c.call_no, b.title, c.condition, c.updated_at
         FROM dbo.libsys_book_copies AS c JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE c.status = 'REPAIR' AND c.deleted_at IS NULL
         ORDER BY c.updated_at, c.call_no"
    );

    return array_map(fn(array $row): array => [$row['call_no'], $row['title'], label_of($row['condition']), format_date($row['updated_at'])], $rows);
}
