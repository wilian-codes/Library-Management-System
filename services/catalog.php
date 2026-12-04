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

/**
 * Every book that has a copy, for the one-page catalog. The page filters them in the browser.
 * The library has about a hundred titles, so one list is fine. Call numbers are listed for searching.
 */
function all_public_books(): array
{
    [$where, $params] = book_filter('', 0, true);

    return rows_of(
        "SELECT b.book_id, b.category_id, b.title, b.isbn, b.resource_type, b.cover_url, b.published_year, g.code, g.name AS category,
                CONVERT(CHAR(10), b.created_at, 23) AS added_on,
                (SELECT STRING_AGG(a.name, ', ') WITHIN GROUP (ORDER BY a.name) FROM dbo.libsys_book_authors AS x JOIN dbo.libsys_authors AS a ON a.author_id = x.author_id WHERE x.book_id = b.book_id) AS authors,
                (SELECT STRING_AGG(c.call_no, ' ') FROM dbo.libsys_book_copies AS c WHERE c.book_id = b.book_id AND c.deleted_at IS NULL) AS call_nos,
                (SELECT COUNT(*) FROM dbo.libsys_book_copies AS c WHERE c.book_id = b.book_id AND c.deleted_at IS NULL) AS copies,
                (SELECT COUNT(*) FROM dbo.libsys_book_copies AS c WHERE c.book_id = b.book_id AND c.deleted_at IS NULL AND c.status = 'AVAILABLE') AS available
         FROM dbo.libsys_books AS b JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE $where ORDER BY b.title, b.book_id",
        $params
    );
}

/** The ids of the books a search finds, so the page can open with that search applied. */
function matching_book_ids(string $search, int $categoryId): array
{
    [$where, $params] = book_filter($search, $categoryId, true);

    return array_map('intval', array_column(rows_of("SELECT b.book_id FROM dbo.libsys_books AS b WHERE $where", $params), 'book_id'));
}

/** Other books of the same category, for the book page. */
function more_in_category(int $categoryId, int $bookId): array
{
    return array_slice(array_values(array_filter(
        list_books('', $categoryId, 1, isPublic: true)['rows'],
        fn(array $row): bool => $row['book_id'] !== $bookId
    )), 0, 8);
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

/**
 * Books for the bookshelf drawn on the landing page: taken in turn from each category, so every shelf shows,
 * then sorted the way a real shelf is (by code, then title). Each gets a height and width from its id, so the
 * shelf looks the same on every visit. Decoration only: the page always writes the title too.
 */
function shelf_sample(array $books, int $count): array
{
    $byCategory = [];
    foreach ($books as $book) {
        $byCategory[$book['code']][] = $book;
    }
    $picked = [];
    while (count($picked) < $count && $byCategory) {
        foreach ($byCategory as $code => $rest) {
            $picked[] = array_shift($byCategory[$code]);
            if (!$byCategory[$code]) {
                unset($byCategory[$code]);
            }
            if (count($picked) === $count) {
                break;
            }
        }
    }
    usort($picked, fn(array $one, array $two): int => [$one['code'], $one['title']] <=> [$two['code'], $two['title']]);

    return array_map(fn(array $book): array => $book + [
        // "& 3" keeps 1 to 4 on every server: crc32() can be negative where PHP is 32-bit, and a negative % gives 0 or less
        'spine_height' => 'spine-h' . ((crc32($book['title']) & 3) + 1),
        'spine_width' => 'spine-w' . ($book['book_id'] % 3 + 1),
    ], $picked);
}
