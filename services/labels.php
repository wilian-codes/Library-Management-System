<?php
// Which labels to print.

require_once __DIR__ . '/books.php';
require_once __DIR__ . '/qr.php';   // labels carry a QR code: the desk scanner reads 2D codes

const MAX_LABELS = 200;

/** Copies of a category, in a number range. */
function labels_by_range(int $categoryId, int $from, int $to): array
{
    return rows_of(
        'SELECT TOP ' . MAX_LABELS . ' c.call_no, c.copy_no, c.accession_no, g.code, g.color, b.title
         FROM dbo.libsys_book_copies AS c
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE b.category_id = ? AND c.copy_no BETWEEN ? AND ? AND c.deleted_at IS NULL
         ORDER BY c.copy_no',
        [$categoryId, $from, $to]
    );
}

/** Copies by call number or barcode, one per line or separated by commas. */
function labels_by_list(string $text): array
{
    $names = array_slice(array_values(array_unique(array_filter(array_map('clean_text', preg_split('/[,\n]/', $text))))), 0, MAX_LABELS);
    if (!$names) {
        return [];
    }

    $marks = implode(', ', array_fill(0, count($names), '?'));

    return rows_of(
        "SELECT c.call_no, c.copy_no, c.accession_no, g.code, g.color, b.title
         FROM dbo.libsys_book_copies AS c
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE c.deleted_at IS NULL AND (c.call_no IN ($marks) OR c.accession_no IN ($marks))
         ORDER BY g.code, c.copy_no",
        [...$names, ...$names]
    );
}
