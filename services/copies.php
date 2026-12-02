<?php
// Copies of a book. Functions that change something return errors by field ('' = general), empty when done.

require_once __DIR__ . '/books.php';
require_once __DIR__ . '/penalties.php';

const COPY_CONDITIONS = ['NEW', 'GOOD', 'FAIR', 'DAMAGED'];
const COPY_GONE = ['' => 'This copy no longer exists.'];

// ---------------------------------------------------------------------------
// Reading
// ---------------------------------------------------------------------------

/** All copies of a book, withdrawn ones last. */
function book_copies(int $bookId): array
{
    return rows_of(
        'SELECT c.copy_id, c.call_no, c.accession_no, c.condition, c.status, c.place, c.deleted_at, c.withdraw_reason, c.listed_price, c.acquired_at, s.code AS shelf
         FROM dbo.libsys_book_copies AS c JOIN dbo.libsys_shelves AS s ON s.shelf_id = c.shelf_id
         WHERE c.book_id = ?
         ORDER BY CASE WHEN c.deleted_at IS NULL THEN 0 ELSE 1 END, c.copy_no, c.copy_id',
        [$bookId]
    );
}

function find_copy(int $copyId, bool $lock = false): ?array
{
    $hint = $lock ? 'WITH (UPDLOCK, HOLDLOCK)' : '';

    return row_of(
        "SELECT c.copy_id, c.book_id, c.copy_no, c.call_no, c.accession_no, c.condition, c.status, c.place, c.listed_price, c.acquired_at,
                c.deleted_at, c.withdraw_reason, b.title, b.category_id, b.deleted_at AS book_deleted_at, s.code AS shelf
         FROM dbo.libsys_book_copies AS c $hint
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_shelves AS s ON s.shelf_id = c.shelf_id
         WHERE c.copy_id = ?",
        [$copyId]
    );
}

// ---------------------------------------------------------------------------
// Checking the form
// ---------------------------------------------------------------------------

/** Condition, price and date, for adding and changing. */
function check_copy_form(array $input): array
{
    $clean = $errors = [];

    $clean['condition'] = clean_text($input['condition'] ?? '');
    if (!in_array($clean['condition'], COPY_CONDITIONS, true)) {
        $errors['condition'] = 'Choose a condition.';
    }

    $price = clean_text($input['listed_price'] ?? '');
    $clean['listed_price'] = $price === '' ? null : $price;
    if ($price !== '' && !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $price)) {
        $errors['listed_price'] = 'Enter a price like 450 or 450.50, or leave it empty.';
    }

    $date = clean_text($input['acquired_at'] ?? '');
    $clean['acquired_at'] = $date === '' ? null : filter_date($date);
    if ($date !== '' && ($clean['acquired_at'] === '' || $date > date('Y-m-d'))) {
        $errors['acquired_at'] = 'Enter a date that is not in the future, or leave it empty.';
    }

    return [$clean, $errors];
}

// ---------------------------------------------------------------------------
// Changing
// ---------------------------------------------------------------------------

/** Adds 1 to 20 copies. New copies start on the Just returned shelf, so a reshelving run puts them in place. */
function add_copies(array $actor, int $bookId, array $input): array
{
    [$clean, $errors] = check_copy_form($input);

    $count = optional_number($input['count'] ?? null, 1, 20);
    if (!is_int($count)) {
        $errors['count'] = 'Enter a number from 1 to 20.';
    }

    $barcode = strtoupper(clean_text($input['accession_no'] ?? ''));
    if ($barcode !== '' && !preg_match('/^[A-Z0-9-]{3,30}$/', $barcode)) {
        $errors['accession_no'] = 'Use 3 to 30 letters, digits or dashes, or leave it empty.';
    } elseif ($barcode !== '' && $count !== 1) {
        $errors['accession_no'] = 'A typed barcode works for one copy only.';
    }

    if ($errors) {
        return $errors;
    }

    try {
        return in_transaction(fn() => write_new_copies($actor, $bookId, $clean, $count, $barcode));
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {   // the unique barcode, withdrawn copies included
            return ['accession_no' => 'This barcode is already used.'];
        }
        throw $error;
    }
}

function write_new_copies(array $actor, int $bookId, array $clean, int $count, string $barcode): array
{
    $book = find_book($bookId, lock: true);
    if ($book === null) {
        return BOOK_GONE;
    }

    $code = lock_category($book['category_id']);
    $numbers = free_numbers($book['category_id'], $count);
    if ($code === null || count($numbers) < $count) {
        return ['count' => 'Only ' . count($numbers) . ' numbers are free on the shelves of this category. Add a shelf or make a range longer.'];
    }

    foreach ($numbers as $number) {
        $callNo = call_number($code, $number['copy_no']);
        $accession = $barcode === '' ? next_barcode() : $barcode;
        $copyId = row_of(
            "INSERT INTO dbo.libsys_book_copies (book_id, shelf_id, copy_no, call_no, accession_no, condition, status, place, listed_price, acquired_at)
             OUTPUT INSERTED.copy_id VALUES (?, ?, ?, ?, ?, ?, 'AVAILABLE', 'JUST_RETURNED', ?, ?)",
            [$bookId, $number['shelf_id'], $number['copy_no'], $callNo, $accession, $clean['condition'], $clean['listed_price'], $clean['acquired_at']]
        )['copy_id'];
        audit_log($actor['user_id'], 'CREATE', 'book_copies', $copyId, null, ['book_id' => $bookId, 'call_no' => $callNo, 'accession_no' => $accession]);
    }

    return [];
}

/** Runs $change on a locked copy. $withdrawn tells which kind it must be. */
function change_copy(int $copyId, bool $withdrawn, callable $change): array
{
    return in_transaction(function () use ($copyId, $withdrawn, $change): array {
        $copy = find_copy($copyId, lock: true);

        return $copy === null || ($copy['deleted_at'] !== null) !== $withdrawn ? COPY_GONE : $change($copy);
    });
}

function update_copy(array $actor, int $copyId, array $input): array
{
    [$clean, $errors] = check_copy_form($input);

    return $errors ?: change_copy($copyId, false, function (array $copy) use ($actor, $clean): array {
        // The database gives prices as "450.00" or ".50", so compare them as amounts.
        $same = fn($a, $b): bool => ($a === null) === ($b === null) && ($a === null || number_format((float) $a, 2) === number_format((float) $b, 2));
        $changed = array_filter(
            $clean,
            fn($value, $field) => $field === 'listed_price' ? !$same($value, $copy[$field]) : $value !== $copy[$field],
            ARRAY_FILTER_USE_BOTH
        );

        if (!$changed) {
            return [];
        }

        db()->prepare('UPDATE dbo.libsys_book_copies SET condition = ?, listed_price = ?, acquired_at = ?, updated_at = GETDATE() WHERE copy_id = ?')
            ->execute([$clean['condition'], $clean['listed_price'], $clean['acquired_at'], $copy['copy_id']]);
        audit_log($actor['user_id'], 'UPDATE', 'book_copies', $copy['copy_id'], array_intersect_key($copy, $changed), $changed);

        return [];
    });
}

/** Back from the repair shelf. */
function repair_copy(array $actor, int $copyId): array
{
    return change_copy($copyId, false, function (array $copy) use ($actor): array {
        if ($copy['status'] !== 'REPAIR') {
            return ['' => 'This copy is not on the repair shelf.'];
        }

        $condition = $copy['condition'] === 'DAMAGED' ? 'FAIR' : $copy['condition'];
        $new = ['status' => 'AVAILABLE', 'place' => 'JUST_RETURNED', 'condition' => $condition];
        db()->prepare('UPDATE dbo.libsys_book_copies SET status = ?, place = ?, condition = ?, reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?')
            ->execute([...array_values($new), $copy['copy_id']]);
        audit_log($actor['user_id'], 'UPDATE', 'book_copies', $copy['copy_id'], array_intersect_key($copy, $new), $new);

        return [];
    });
}

/**
 * A missing or Lost copy turned up (CLAUDE.md 5.8). If a member still had to replace it, that is settled,
 * and HR is told if there was a referral. Late penalties stay.
 */
function found_copy(array $actor, int $copyId): array
{
    $tellHr = null;
    $errors = in_transaction(function () use ($actor, $copyId, &$tellHr): array {
        // Lock the member who owes it before the copy, like everywhere else.
        $owed = owed_replacement($copyId);
        if ($owed !== null && is_own_account($actor, $owed['user_id'])) {
            return ['' => 'This settles your own penalty. Another staff member must do it.'];
        }
        if ($owed !== null) {
            row_of('SELECT user_id FROM dbo.libsys_users WITH (UPDLOCK, HOLDLOCK) WHERE user_id = ?', [$owed['user_id']]);
        }

        return change_copy($copyId, false, function (array $copy) use ($actor, $owed, &$tellHr): array {
            if (!in_array($copy['status'], ['MISSING', 'LOST'], true)) {
                return ['' => 'This copy is not missing or lost.'];
            }

            if (mark_found($actor, $copy, $owed)) {
                $tellHr = $owed['loan_id'];
            }

            return [];
        });
    });

    if ($tellHr !== null) {
        email_hr($tellHr, 'closed');
    }

    return $errors;
}

/** Who still has to replace this copy, or null. */
function owed_replacement(int $copyId): ?array
{
    return row_of(
        "SELECT p.user_id, p.loan_id FROM dbo.libsys_penalties AS p JOIN dbo.libsys_loans AS l ON l.loan_id = p.loan_id
         WHERE l.copy_id = ? AND p.type = 'REPLACEMENT' AND p.status = 'ACTIVE'",
        [$copyId]
    );
}

/** Saves that a locked copy was found. Returns true if HR must be told. */
function mark_found(array $actor, array $copy, ?array $owed): bool
{
    $new = ['status' => 'AVAILABLE', 'place' => 'JUST_RETURNED'];
    db()->prepare('UPDATE dbo.libsys_book_copies SET status = ?, place = ?, missing_since = NULL, reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?')
        ->execute([...array_values($new), $copy['copy_id']]);
    audit_log($actor['user_id'], 'UPDATE', 'book_copies', $copy['copy_id'], array_intersect_key($copy, $new), $new + ['reason' => 'found']);

    return $owed !== null && close_replacement($owed['loan_id'], 'RESOLVED', $actor['user_id'], 'The book was found');
}

/** Finished checks of its shelf since a copy went missing. */
function checks_missed(int $copyId): int
{
    return count_of(
        "SELECT COUNT(*) FROM dbo.libsys_shelf_checks AS k JOIN dbo.libsys_book_copies AS c ON c.shelf_id = k.shelf_id
         WHERE c.copy_id = ? AND k.status = 'DONE' AND k.started_at > c.missing_since",
        [$copyId]
    );
}

/** The librarian may give a missing copy up early, after enough shelf checks, with a reason. */
function lose_early(array $actor, int $copyId, array $input): array
{
    $reason = clean_text($input['lost_reason'] ?? '');
    if ($reason === '' || mb_strlen($reason) > 300) {
        return ['lost_reason' => 'Enter a reason of at most 300 characters.'];
    }

    return change_copy($copyId, false, function (array $copy) use ($actor, $reason): array {
        if ($copy['status'] !== 'MISSING') {
            return ['' => 'This copy is not missing.'];
        }
        $missed = checks_missed($copy['copy_id']);
        $limit = setting_int('missing_check_limit');
        if ($missed < $limit) {
            return ['' => "It missed $missed of $limit shelf checks so far."];
        }

        db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'LOST', updated_at = GETDATE() WHERE copy_id = ?")->execute([$copy['copy_id']]);
        audit_log($actor['user_id'], 'MARK_LOST', 'book_copies', $copy['copy_id'], ['status' => 'MISSING'], ['status' => 'LOST', 'reason' => $reason]);

        return [];
    });
}

/** The library gives the copy up. Its call number becomes free, its barcode never does. */
function withdraw_copy(array $actor, int $copyId, array $input): array
{
    $reason = clean_text($input['reason'] ?? '');
    if ($reason === '' || mb_strlen($reason) > 300) {
        return ['reason' => 'Enter a reason of at most 300 characters.'];
    }

    return change_copy($copyId, false, function (array $copy) use ($actor, $reason): array {
        if (!in_array($copy['status'], ['AVAILABLE', 'LOST', 'REPAIR'], true)) {
            return ['' => 'A copy that is ' . strtolower(label_of($copy['status'])) . " can't be withdrawn."];
        }

        db()->prepare('UPDATE dbo.libsys_book_copies SET deleted_at = GETDATE(), withdraw_reason = ?, updated_at = GETDATE() WHERE copy_id = ?')
            ->execute([$reason, $copy['copy_id']]);
        audit_log(
            $actor['user_id'], 'WITHDRAW', 'book_copies', $copy['copy_id'],
            ['call_no' => $copy['call_no'], 'status' => $copy['status']], ['reason' => $reason]
        );

        return [];
    });
}

/** A withdrawn copy turned up, or was withdrawn by mistake. It gets a new call number. */
function restore_copy(array $actor, int $copyId): array
{
    return in_transaction(function () use ($actor, $copyId): array {
        // Lock the book and category before the copy, in the same order as adding copies.
        $copy = find_copy($copyId);
        $book = $copy === null ? null : find_book($copy['book_id'], lock: true);
        if ($book === null) {
            return ['' => 'Its book was deleted.'];
        }

        $code = lock_category($book['category_id']);
        $number = free_numbers($book['category_id'], 1)[0] ?? null;

        return change_copy($copyId, true, function (array $copy) use ($actor, $code, $number): array {
            if ($code === null || $number === null) {
                return ['' => 'The shelves of this category are full. Add a shelf or make a range longer.'];
            }

            $owed = count_of(
                "SELECT COUNT(*) FROM dbo.libsys_penalties AS p JOIN dbo.libsys_loans AS l ON l.loan_id = p.loan_id
                 WHERE l.copy_id = ? AND p.type = 'REPLACEMENT' AND p.status = 'ACTIVE'",
                [$copy['copy_id']]
            );
            if ($owed > 0) {
                return ['' => 'A member still has to replace this copy. Settle that penalty first.'];
            }

            $callNo = call_number($code, $number['copy_no']);
            db()->prepare(
                "UPDATE dbo.libsys_book_copies
                 SET deleted_at = NULL, withdraw_reason = NULL, missing_since = NULL, reshelve_skips = 0, status = 'AVAILABLE', place = 'JUST_RETURNED',
                     copy_no = ?, call_no = ?, shelf_id = ?, updated_at = GETDATE()
                 WHERE copy_id = ?"
            )->execute([$number['copy_no'], $callNo, $number['shelf_id'], $copy['copy_id']]);
            audit_log($actor['user_id'], 'UPDATE', 'book_copies', $copy['copy_id'], ['withdrawn' => true, 'call_no' => $copy['call_no']], ['withdrawn' => false, 'call_no' => $callNo]);

            return [];
        });
    });
}
