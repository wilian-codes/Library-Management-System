<?php
// What guests may see. Never returns barcodes, borrowers or staff notes.

require_once __DIR__ . '/books.php';

/** Categories that have books to show, with how many. */
function public_categories(): array
{
    return rows_of(
        'SELECT g.category_id, g.code, g.name, COUNT(*) AS books
         FROM dbo.libsys_categories AS g
         JOIN dbo.libsys_books AS b ON b.category_id = g.category_id AND b.deleted_at IS NULL
         WHERE g.deleted_at IS NULL AND EXISTS (SELECT 1 FROM dbo.libsys_book_copies AS c WHERE c.book_id = b.book_id AND c.deleted_at IS NULL)
         GROUP BY g.category_id, g.code, g.name
         ORDER BY g.name'
    );
}

/** The books added last. Those added on the same day are mixed, not sorted by category. */
function newest_books(): array
{
    return array_slice(list_books('', 0, 1, isPublic: true, isNewestFirst: true)['rows'], 0, 10);
}

/** Each copy as ['call_no', 'where', 'available']. Empty if the book has no copies to show. */
function public_copies(int $bookId): array
{
    $rows = rows_of(
        "SELECT c.call_no, c.status, c.place, s.due_at
         FROM dbo.libsys_book_copies AS c
         LEFT JOIN dbo.libsys_loans AS l ON l.copy_id = c.copy_id AND l.status = 'BORROWED'
         LEFT JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         WHERE c.book_id = ? AND c.deleted_at IS NULL
         ORDER BY c.copy_no",
        [$bookId]
    );

    return array_map(fn(array $row): array => [
        'call_no' => $row['call_no'],
        'where' => copy_whereabouts($row),
        'available' => $row['status'] === 'AVAILABLE',
    ], $rows);
}

/** Where a copy is, in words for readers. */
function copy_whereabouts(array $copy): string
{
    if ($copy['status'] === 'AVAILABLE') {
        return match ($copy['place']) {
            'SHELF' => 'On shelf',
            'JUST_RETURNED' => 'Just returned shelf',
            default => 'Available, ask at the desk',   // still on the hold shelf
        };
    }

    if ($copy['status'] === 'ON_LOAN' && $copy['due_at'] !== null) {
        // A date in the past would be a wrong promise, and would show that someone is late.
        return strtotime($copy['due_at']) >= time() ? 'On loan, back by ' . format_date($copy['due_at']) : 'On loan';
    }

    return 'Not available right now';
}

function public_plans(): array
{
    return rows_of('SELECT name, price FROM dbo.libsys_membership_plans WHERE is_active = 1 AND deleted_at IS NULL ORDER BY months');
}

/** Borrowing limits by member type. */
function public_limits(): array
{
    return array_column(
        rows_of('SELECT name, max_books, loan_days, max_renewals, renewal_days FROM dbo.libsys_member_types ORDER BY name'),
        null,
        'name'
    );
}
