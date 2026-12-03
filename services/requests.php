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
function request_not_found(array $staff, int $loanId, bool $tryOther = true): array
{
    $result = in_transaction(function () use ($staff, $loanId, $tryOther): array {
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

        $other = $tryOther ? pick_copy($copy['book_id']) : null;
        if ($other !== null) {
            swap_request($staff['user_id'], $loan, $copy, $other);
            return ['note' => "{$copy['call_no']} is marked missing. Pull " . find_copy($other)['call_no'] . ' instead.', 'messages' => []];
        }

        $why = $tryOther ? 'Not found, and no other copy is available' : 'Not found on the shelf';
        db()->prepare("UPDATE dbo.libsys_loans SET status = 'DECLINED', decline_reason = ? WHERE loan_id = ?")->execute([$why, $loanId]);
        $messages = [
            add_notification($userId, 'REQUEST_DECLINED', 'Request declined', "{$copy['title']} could not be found" . ($tryOther ? ', and no other copy is available.' : ' on the shelf. You can request it again later.')),
            ...close_if_done($loan['session_id'], $userId),
        ];

        return ['note' => "{$copy['call_no']} is marked missing" . ($tryOther ? '. There is no other copy, so the request was declined.' : ' and the request was declined.'), 'messages' => $messages];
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
        "SELECT c.copy_id, c.call_no, b.title FROM dbo.libsys_book_copies AS c
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE c.status = 'AVAILABLE' AND c.place = 'HOLD_SHELF' AND c.deleted_at IS NULL
         ORDER BY g.code, c.copy_no"
    );
}

/**
 * Books nobody is waiting for go from the hold shelf to the Just returned shelf. Only copies still
 * AVAILABLE there are moved, so one that was requested again meanwhile stays put. Returns ['error'] or ['note'].
 */
function clear_hold_shelf(array $staff, array $copyIds): array
{
    if (!$copyIds || count($copyIds) > MAX_SCANS) {
        return ['error' => 'Choose a book first.'];
    }

    $copyIds = array_values(array_unique($copyIds));
    $marks = implode(',', array_fill(0, count($copyIds), '?'));

    return in_transaction(function () use ($staff, $copyIds, $marks): array {
        $moved = db()->prepare(
            "UPDATE dbo.libsys_book_copies SET place = 'JUST_RETURNED', reshelve_skips = 0, updated_at = GETDATE()
             WHERE copy_id IN ($marks) AND status = 'AVAILABLE' AND place = 'HOLD_SHELF' AND deleted_at IS NULL"
        );
        $moved->execute($copyIds);
        $count = $moved->rowCount();
        if ($count === 0) {
            return ['error' => 'Nothing to move: someone already cleared them, or they were requested again.'];
        }

        audit_log($staff['user_id'], 'PULL_RUN', 'book_copies', null, null, ['just_returned' => $count]);

        return ['note' => $count === 1 ? 'Moved 1 book. Put it in its section on the Just returned shelf.' : "Moved $count books. Put them in their sections on the Just returned shelf."];
    });
}

/** A member's books waiting on the hold shelf, in the order they sit there (by call number). */
function ready_for_pickup(int $userId): array
{
    return rows_of(
        "SELECT c.copy_id, c.call_no, c.accession_no, b.title, l.pickup_by
         FROM dbo.libsys_borrow_sessions AS s
         JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status = 'ON_HOLD'
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE s.user_id = ? AND s.status = 'OPEN'
         ORDER BY g.code, c.copy_no",
        [$userId]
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

// ---------------------------------------------------------------------------
// The Requests page: staff approve (found) or decline (not found) each online request
// ---------------------------------------------------------------------------

/** Status filters of the All requests tab: name => [label, SQL]. The SQL is our own. */
const REQUEST_FILTERS = [
    '' => ['All', '1 = 1'],
    'REQUESTED' => ['To approve', "l.status = 'REQUESTED'"],
    'ON_HOLD' => ['Ready for pickup', "l.status = 'ON_HOLD'"],
    'BORROWED' => ['Picked up', "l.status = 'BORROWED'"],
    'RETURNED' => ['Completed', "l.status = 'RETURNED'"],
    'CLOSED' => ['Declined, cancelled or expired', "l.status IN ('DECLINED','CANCELLED','EXPIRED','LOST')"],
];

/** Requests waiting for approval, with who asked. Walking order: shelves, the Just returned shelf, the hold shelf. */
function requests_to_approve(): array
{
    return rows_of(
        "SELECT l.loan_id, l.requested_at, c.call_no, c.place, b.title, s.code AS shelf, u.first_name, u.last_name, t.name AS member_type
         FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS bs ON bs.session_id = l.session_id
         JOIN dbo.libsys_users AS u ON u.user_id = bs.user_id
         JOIN dbo.libsys_member_types AS t ON t.member_type_id = u.member_type_id
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         JOIN dbo.libsys_shelves AS s ON s.shelf_id = c.shelf_id
         WHERE l.status = 'REQUESTED'
         ORDER BY CASE c.place WHEN 'SHELF' THEN 1 WHEN 'JUST_RETURNED' THEN 2 ELSE 3 END, g.code, c.copy_no"
    );
}

/** Approved requests waiting on the hold shelf. */
function requests_ready(): array
{
    return rows_of(
        "SELECT l.loan_id, l.ready_at, l.pickup_by, c.call_no, b.title, u.first_name, u.last_name,
                CASE WHEN l.pickup_by < CAST(GETDATE() AS DATE) THEN 1 ELSE 0 END AS is_late
         FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS bs ON bs.session_id = l.session_id
         JOIN dbo.libsys_users AS u ON u.user_id = bs.user_id
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE l.status = 'ON_HOLD'
         ORDER BY l.pickup_by, c.call_no"
    );
}

/** Every online request, one page at a time. */
function all_requests(string $search, string $status, int $page): array
{
    $where = "l.channel = 'ONLINE' AND " . REQUEST_FILTERS[$status][1];
    $params = [];
    if ($search !== '') {
        $where .= " AND (b.title LIKE ? ESCAPE '\\' OR c.call_no LIKE ? ESCAPE '\\' OR u.first_name + ' ' + u.last_name LIKE ? ESCAPE '\\')";
        array_push($params, like_text($search), like_text($search), like_text($search));
    }

    return page_of(
        "l.loan_id, l.status, l.requested_at, l.ready_at, l.borrowed_at, l.returned_at, l.decline_reason, c.call_no, b.title, u.first_name, u.last_name",
        "dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS bs ON bs.session_id = l.session_id
         JOIN dbo.libsys_users AS u ON u.user_id = bs.user_id
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE $where",
        sort_order(['book' => 'b.title', 'member' => 'u.last_name, u.first_name', 'requested' => 'l.requested_at', 'status' => 'l.status'], 'l.requested_at DESC, l.loan_id DESC', 'l.loan_id DESC'),
        $params,
        $page
    );
}

/** The book was found: it goes to the hold shelf and the member is told. Returns ['error'] or ['receipts']. */
function approve_request(array $staff, int $loanId): array
{
    $loan = row_of("SELECT copy_id FROM dbo.libsys_loans WHERE loan_id = ? AND status = 'REQUESTED'", [$loanId]);

    return $loan === null ? ['error' => 'This request is not waiting anymore.'] : put_on_hold($staff, [$loan['copy_id']]);
}
