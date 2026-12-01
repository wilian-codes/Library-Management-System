<?php
// The one place that makes call numbers and barcodes.

/** e.g. COOK 41 */
function call_number(string $code, int $number): string
{
    return "$code $number";
}

/** Locks a category, so two people can't be given the same number in it. Returns its code, or null. */
function lock_category(int $categoryId): ?string
{
    return row_of(
        'SELECT code FROM dbo.libsys_categories WITH (UPDLOCK, HOLDLOCK) WHERE category_id = ? AND deleted_at IS NULL',
        [$categoryId]
    )['code'] ?? null;
}

/**
 * The lowest free numbers of a category that fit one of its shelf ranges, e.g. [['copy_no' => 41, 'shelf_id' => 3], ...].
 * Returns fewer than asked when the shelves are full. Lock the category first.
 */
function free_numbers(int $categoryId, int $howMany): array
{
    $used = array_flip(array_column(rows_of(
        'SELECT c.copy_no FROM dbo.libsys_book_copies AS c
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE b.category_id = ? AND c.deleted_at IS NULL',
        [$categoryId]
    ), 'copy_no'));
    $shelves = rows_of(
        'SELECT shelf_id, start_no, end_no FROM dbo.libsys_shelves WHERE category_id = ? AND deleted_at IS NULL ORDER BY start_no',
        [$categoryId]
    );
    $free = [];

    foreach ($shelves as $shelf) {
        for ($number = $shelf['start_no']; $number <= $shelf['end_no'] && count($free) < $howMany; $number++) {
            if (!isset($used[$number])) {
                $free[] = ['copy_no' => $number, 'shelf_id' => $shelf['shelf_id']];
            }
        }
    }

    return $free;
}

/** The next barcode, LIB000121. Withdrawn copies count too, because a barcode is never reused. */
function next_barcode(): string
{
    $last = count_of(
        "SELECT COALESCE(MAX(TRY_CONVERT(INT, SUBSTRING(accession_no, 4, 9))), 0)
         FROM dbo.libsys_book_copies WITH (UPDLOCK, HOLDLOCK)
         WHERE accession_no LIKE 'LIB[0-9]%'"
    );

    return sprintf('LIB%06d', $last + 1);
}
