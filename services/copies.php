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

/**
 * Every time a copy of this book went out, newest first, for staff (CLAUDE.md 9: borrowing history is for the member and staff only).
 * Withdrawn copies are included: old records are traced by barcode, because call numbers are reused.
 */
function book_loan_history(int $bookId): array
{
    return loan_history('c.book_id = ?', [$bookId]);
}

/** Every book these members borrowed, newest first, as user id => rows (the Members page). */
function member_loan_history(array $userIds): array
{
    if (!$userIds) {
        return [];
    }
    $byUser = [];
    foreach (loan_history('s.user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')', array_values($userIds)) as $row) {
        $byUser[$row['user_id']][] = $row;
    }

    return $byUser;
}

/**
 * Loans that went out, chosen by $where (on l = loans, c = copies, s = borrow_sessions), newest first.
 * Each row gets 'penalties': the ones that came from that loan.
 */
function loan_history(string $where, array $params): array
{
    $from = 'dbo.libsys_loans AS l
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id';
    $loans = rows_of(
        "SELECT l.loan_id, l.copy_id, l.session_id, l.status, l.borrowed_at, l.returned_at, l.returned_via, l.return_condition, l.lost_at,
                s.due_at, s.user_id, c.call_no, c.accession_no, c.deleted_at AS copy_withdrawn_at, b.book_id, b.title,
                u.public_id AS member_public_id, u.first_name, u.last_name, u.deleted_at AS member_deleted_at, e.employee_no,
                i.first_name AS issuer, i.last_name AS issuer_last, r.first_name AS receiver, r.last_name AS receiver_last,
                CASE WHEN l.returned_at IS NOT NULL AND DATEDIFF(DAY, s.due_at, l.returned_at) > 0 THEN DATEDIFF(DAY, s.due_at, l.returned_at) ELSE 0 END AS late_days,
                CASE WHEN l.status = 'BORROWED' AND s.due_at < GETDATE() THEN 1 ELSE 0 END AS is_overdue
         FROM $from
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_users AS u ON u.user_id = s.user_id
         LEFT JOIN dbo.libsys_employees AS e ON e.employee_id = u.employee_id
         LEFT JOIN dbo.libsys_users AS i ON i.user_id = l.issued_by
         LEFT JOIN dbo.libsys_users AS r ON r.user_id = l.received_by
         WHERE ($where) AND l.borrowed_at IS NOT NULL
         ORDER BY l.borrowed_at DESC, l.loan_id DESC",
        $params
    );

    // A replacement (and what follows it) belongs to one loan. A suspension or strike belongs to the whole borrowing,
    // so it is shown on a loan only when that loan was late or lost, the reason it was given.
    $penalties = rows_of(
        "SELECT p.penalty_id, p.loan_id, p.session_id, p.type, p.status, p.reason, p.starts_at, p.ends_at, p.resolved_at, p.resolution_note
         FROM dbo.libsys_penalties AS p
         WHERE p.loan_id IN (SELECT l.loan_id FROM $from WHERE $where)
            OR (p.loan_id IS NULL AND p.type IN ('SUSPENSION', 'STRIKE') AND p.session_id IN (SELECT l.session_id FROM $from WHERE $where))
         ORDER BY p.penalty_id",
        [...$params, ...$params]
    );
    $grace = setting_int('grace_days');

    foreach ($loans as &$loan) {
        $counts = $loan['status'] === 'LOST' || (int) $loan['late_days'] > $grace;
        $loan['penalties'] = array_values(array_filter($penalties, fn(array $penalty): bool =>
            (int) $penalty['loan_id'] === (int) $loan['loan_id']
            || ($penalty['loan_id'] === null && $counts && (int) $penalty['session_id'] === (int) $loan['session_id'])));
    }
    unset($loan);

    return $loans;
}

/** Totals for the top of a book's history. */
function book_use_totals(int $bookId, array $history): array
{
    return [
        'borrowed' => count($history),
        'inside' => count_of(
            'SELECT COUNT(*) FROM dbo.libsys_in_library_uses AS u JOIN dbo.libsys_book_copies AS c ON c.copy_id = u.copy_id WHERE c.book_id = ?',
            [$bookId]
        ),
        'late' => count(array_filter($history, fn(array $row): bool => (int) $row['late_days'] > 0 || (bool) $row['is_overdue'])),
        'lost' => count(array_filter($history, fn(array $row): bool => $row['status'] === 'LOST' || $row['return_condition'] === 'UNUSABLE')),
        'penalties' => count(array_unique(array_merge([], ...array_map(fn(array $row): array => array_column($row['penalties'], 'penalty_id'), $history)))),
    ];
}

/** What happened to one loan, for staff: [badge class, short text]. */
function loan_result(array $row): array
{
    $late = (int) $row['late_days'];

    return match (true) {
        $row['status'] === 'BORROWED' => $row['is_overdue'] ? ['bad', 'Out, overdue'] : ['wait', 'Out now'],
        $row['status'] === 'LOST' => ['bad', 'Lost'],
        $late > 0 => ['bad', $late . ($late === 1 ? ' day late' : ' days late')],
        default => ['ok', 'On time'],
    };
}

/** How the copy came back, in a few words. Empty while it is still out. */
function loan_return_note(array $row): string
{
    if ($row['status'] === 'LOST') {
        return 'Marked lost ' . format_date($row['lost_at']);
    }
    if ($row['returned_at'] === null) {
        return '';
    }

    return implode(', ', array_filter([
        $row['returned_via'] === 'FOUND' ? 'Found in the library' : 'At the desk',
        match ($row['return_condition']) { 'DAMAGED' => 'damaged, sent for repair', 'UNUSABLE' => 'damaged beyond use', default => '' },
    ]));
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
