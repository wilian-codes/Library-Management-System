<?php
// Online requests, pull runs and the hold shelf (CLAUDE.md 5.2).

require_once __DIR__ . '/borrowing.php';

// ---------------------------------------------------------------------------
// The member
// ---------------------------------------------------------------------------

/** Why this member can't request this book, e.g. for the book page. Empty means they can. */
function request_problems(array $member, int $bookId): array
{
    $problems = borrow_problems($member, [$bookId], [], isOnline: true);
    $free = count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE book_id = ? AND status = 'AVAILABLE' AND deleted_at IS NULL", [$bookId]);

    return $free > 0 ? $problems : [...$problems, 'No copy is available right now.'];
}

/** Reserves a copy. Returns an error or null. */
function request_book(int $userId, int $bookId): ?string
{
    return in_transaction(function () use ($userId, $bookId): ?string {
        $member = load_member('u.user_id', $userId, lock: true);
        if ($member === null || find_book($bookId) === null) {
            return 'This book is not in the library.';
        }

        $problems = borrow_problems($member, [$bookId], [], isOnline: true);
        $copyId = $problems ? null : pick_copy($bookId);
        if ($copyId === null) {
            return implode(' ', $problems) ?: 'Someone just took the last copy.';
        }

        $session = open_session($userId);
        if ($session === null) {
            db()->prepare('INSERT INTO dbo.libsys_borrow_sessions (user_id) VALUES (?)')->execute([$userId]);
            $session = open_session($userId);
        }

        $loanId = row_of(
            "INSERT INTO dbo.libsys_loans (session_id, copy_id, channel, status, requested_at)
             OUTPUT INSERTED.loan_id VALUES (?, ?, 'ONLINE', 'REQUESTED', GETDATE())",
            [$session['session_id'], $copyId]
        )['loan_id'];
        // The place doesn't change, so staff know where to find it.
        db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'REQUESTED', updated_at = GETDATE() WHERE copy_id = ?")->execute([$copyId]);
        audit_log($userId, 'REQUEST', 'loans', $loanId, null, ['book_id' => $bookId, 'copy_id' => $copyId]);

        return null;
    });
}

/** The member cancels their own waiting request. No warning. Returns an error or null. */
function cancel_request(int $userId, string $publicId): ?string
{
    if (!preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $publicId)) {
        return 'This request does not exist.';
    }

    return in_transaction(function () use ($userId, $publicId): ?string {
        load_member('u.user_id', $userId, lock: true);
        $loan = row_of(
            "SELECT l.loan_id, l.session_id FROM dbo.libsys_loans AS l
             JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
             WHERE l.public_id = ? AND s.user_id = ? AND l.status IN ('REQUESTED','ON_HOLD')",
            [$publicId, $userId]
        );
        if ($loan === null) {
            return 'This request is not waiting anymore.';
        }

        cancel_loans($userId, $userId, 'You cancelled this request.', $loan['loan_id']);
        close_if_done($loan['session_id'], $userId);

        return null;
    });
}

// ---------------------------------------------------------------------------
// Pull runs
// ---------------------------------------------------------------------------

/** Requested books in walking order: shelves, the Just returned shelf, then what is on the hold shelf already. */
function pull_list(): array
{
    return rows_of(
        "SELECT l.loan_id, c.call_no, c.place, b.title, s.code AS shelf
         FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         JOIN dbo.libsys_shelves AS s ON s.shelf_id = c.shelf_id
         WHERE l.status = 'REQUESTED'
         ORDER BY CASE c.place WHEN 'SHELF' THEN 1 WHEN 'JUST_RETURNED' THEN 2 ELSE 3 END, g.code, c.copy_no"
    );
}

/**
 * The copy isn't in its place, not on a table and not on a cart. It becomes MISSING and the request gets another copy,
 * or is declined. Returns ['error'] or ['note'].
 */
function request_not_found(array $staff, int $loanId): array
{
    $result = in_transaction(function () use ($staff, $loanId): array {
        $gone = ['error' => 'This request is not waiting anymore.'];
        $userId = row_of('SELECT s.user_id FROM dbo.libsys_loans AS l JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id WHERE l.loan_id = ?', [$loanId])['user_id'] ?? null;
        if ($userId === null) {
            return $gone;
        }

        load_member('u.user_id', $userId, lock: true);
        $loan = row_of("SELECT loan_id, session_id, copy_id FROM dbo.libsys_loans WHERE loan_id = ? AND status = 'REQUESTED'", [$loanId]);
        $copy = $loan === null ? null : find_copy($loan['copy_id'], lock: true);
        if ($copy === null) {
            return $gone;
        }

        db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'MISSING', place = 'UNKNOWN', missing_since = GETDATE(), updated_at = GETDATE() WHERE copy_id = ?")
            ->execute([$copy['copy_id']]);
        audit_log($staff['user_id'], 'MARK_MISSING', 'book_copies', $copy['copy_id'], ['status' => 'REQUESTED', 'place' => $copy['place']], ['status' => 'MISSING', 'reason' => 'pull run']);

        $other = pick_copy($copy['book_id']);
        if ($other !== null) {
            swap_request($staff['user_id'], $loan, $copy, $other);
            return ['note' => "{$copy['call_no']} is marked missing. Pull " . find_copy($other)['call_no'] . ' instead.', 'messages' => []];
        }

        db()->prepare("UPDATE dbo.libsys_loans SET status = 'DECLINED', decline_reason = 'Not found, and no other copy is available' WHERE loan_id = ?")->execute([$loanId]);
        $messages = [
            add_notification($userId, 'REQUEST_DECLINED', 'Request declined', "{$copy['title']} could not be found, and no other copy is available."),
            ...close_if_done($loan['session_id'], $userId),
        ];

        return ['note' => "{$copy['call_no']} is marked missing. There is no other copy, so the request was declined.", 'messages' => $messages];
    });

    email_notifications($result['messages'] ?? []);
    unset($result['messages']);

    return $result;
}

// ---------------------------------------------------------------------------
// The hold shelf
// ---------------------------------------------------------------------------

/** Books on the hold shelf that nobody is waiting for. */
function hold_shelf_to_clear(): array
{
    return rows_of(
        "SELECT c.call_no, b.title FROM dbo.libsys_book_copies AS c
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE c.status = 'AVAILABLE' AND c.place = 'HOLD_SHELF' AND c.deleted_at IS NULL
         ORDER BY g.code, c.copy_no"
    );
}

/** What a scan means at the hold shelf: ['to' => HOLD_SHELF or JUST_RETURNED, 'loan' => row or null] or ['refuse' => why]. */
function hold_scan(array $copy): array
{
    if ($copy['deleted_at'] !== null) {
        return ['refuse' => 'This copy was withdrawn.'];
    }

    return match ($copy['status']) {
        'REQUESTED' => ['to' => 'HOLD_SHELF', 'loan' => active_loan($copy['copy_id'])],
        'AVAILABLE' => ['to' => 'JUST_RETURNED', 'loan' => null],   // cancelled or expired
        'ON_HOLD' => ['refuse' => 'Already on hold. Put it back on the hold shelf.'],
        default => ['refuse' => 'Its status is ' . strtolower(label_of($copy['status'])) . '. Use Checkout or Return.'],
    };
}

/** A requested copy is on the hold shelf now, ready for pickup. */
function hold_one(int $loanId, int $copyId): void
{
    db()->prepare(
        "UPDATE dbo.libsys_loans SET status = 'ON_HOLD', ready_at = GETDATE(), pickup_by = DATEADD(DAY, CAST(? AS INT), CAST(GETDATE() AS DATE)) WHERE loan_id = ?"
    )->execute([setting_int('pickup_days'), $loanId]);
    db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'ON_HOLD', place = 'HOLD_SHELF', updated_at = GETDATE() WHERE copy_id = ?")->execute([$copyId]);
}

function pickup_until(): string
{
    return format_date(date('Y-m-d', strtotime('+' . setting_int('pickup_days') . ' days')));
}

/** One message per member. $ready is user id => lines. Returns message ids. */
function tell_ready(array $ready): array
{
    $messages = [];
    foreach ($ready as $userId => $lines) {
        $messages[] = add_notification($userId, 'READY_FOR_PICKUP', 'Ready for pickup', 'Ready at the desk until ' . pickup_until() . ":\n" . implode("\n", $lines));
    }

    return $messages;
}

/** Requested books become ready for pickup, the rest go to the Just returned shelf. Returns ['error'] or ['receipts']. */
function put_on_hold(array $staff, array $copyIds): array
{
    if (!$copyIds || count($copyIds) > MAX_SCANS) {
        return ['error' => 'Scan a book first.'];
    }

    $copyIds = array_unique($copyIds);
    sort($copyIds);

    $result = in_transaction(function () use ($staff, $copyIds): array {
        $userIds = array_unique(array_filter(array_map(fn($copyId) => active_loan($copyId)['user_id'] ?? null, $copyIds)));
        sort($userIds);
        foreach ($userIds as $userId) {
            load_member('u.user_id', $userId, lock: true);
        }

        $ready = $moved = [];
        foreach ($copyIds as $copyId) {
            $copy = find_copy($copyId, lock: true);
            $scan = $copy === null ? ['refuse' => 'A copy no longer exists.'] : hold_scan($copy);
            if (isset($scan['refuse'])) {
                return ['error' => ($copy === null ? '' : "{$copy['call_no']}: ") . $scan['refuse']];
            }

            if ($scan['to'] === 'JUST_RETURNED') {
                db()->prepare("UPDATE dbo.libsys_book_copies SET place = 'JUST_RETURNED', reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?")->execute([$copyId]);
                $moved[] = "{$copy['title']} ({$copy['call_no']})";
                continue;
            }
            if (!in_array($scan['loan']['user_id'], $userIds, true)) {
                return ['error' => "{$copy['call_no']}: its request just changed. Scan it again."];
            }

            hold_one($scan['loan']['loan_id'], $copyId);
            $ready[$scan['loan']['user_id']][] = "{$copy['title']} ({$copy['call_no']})";
        }

        audit_log($staff['user_id'], 'PULL_RUN', 'loans', null, null, ['on_hold' => array_sum(array_map('count', $ready)), 'just_returned' => count($moved)]);

        $messages = tell_ready($ready);
        $receipts = [];
        if ($ready) {
            $receipts[] = ['title' => 'Hold shelf', 'name' => 'pickup until ' . pickup_until(), 'lines' => array_merge(...$ready), 'note' => 'The members were told.'];
        }
        if ($moved) {
            $receipts[] = ['title' => 'Just returned shelf', 'name' => 'nobody is waiting', 'lines' => $moved, 'note' => 'Put them in their section.'];
        }

        return ['receipts' => $receipts, 'messages' => $messages];
    });

    email_notifications($result['messages'] ?? []);
    unset($result['messages']);

    return $result;
}
