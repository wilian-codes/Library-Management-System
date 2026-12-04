<?php
// Online requests, pull runs and the hold shelf (CLAUDE.md 5.2).

require_once __DIR__ . '/borrowing.php';

// ---------------------------------------------------------------------------
// The member
// ---------------------------------------------------------------------------

// A request holds one or more books, sent together. A member has at most one request waiting (requested or ready at
// the desk): until it is picked up or cancelled they can't send another, so nobody fills the pull list with requests.
// Before sending, the member collects the books in their request list, kept in the login session (no table needed).

const WAITING_REQUEST_TEXT = 'You have a request waiting. Pick it up, or cancel it to make a new one.';

/** The member's waiting request: its books, requested or ready at the desk. Empty when there is none. */
function waiting_request(int $userId): array
{
    return rows_of(
        "SELECT l.loan_id, l.public_id, l.status, l.requested_at, l.pickup_by, c.book_id, c.call_no, b.title
         FROM dbo.libsys_borrow_sessions AS s
         JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status IN ('REQUESTED','ON_HOLD')
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE s.user_id = ? AND s.status = 'OPEN'
         ORDER BY c.call_no",
        [$userId]
    );
}

/** The book ids in the member's request list, not sent yet. Books deleted meanwhile drop out. */
function request_list(): array
{
    $ids = array_values(array_unique(array_map('intval', (array) ($_SESSION['request_list'] ?? []))));
    if (!$ids) {
        return [];
    }
    $kept = array_map('intval', array_column(rows_of('SELECT book_id FROM dbo.libsys_books WHERE deleted_at IS NULL AND book_id IN (' . implode(', ', $ids) . ')'), 'book_id'));

    return $_SESSION['request_list'] = array_values(array_intersect($ids, $kept));
}

/** The books of the request list, with what the page shows. */
function request_list_books(array $bookIds): array
{
    if (!$bookIds) {
        return [];
    }
    $rows = rows_of(
        "SELECT b.book_id, b.category_id, b.title, b.cover_url, b.resource_type, g.code, g.color, g.name AS category,
                (SELECT COUNT(*) FROM dbo.libsys_book_copies AS c WHERE c.book_id = b.book_id AND c.status = 'AVAILABLE' AND c.deleted_at IS NULL) AS free
         FROM dbo.libsys_books AS b JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE b.book_id IN (" . implode(', ', array_map('intval', $bookIds)) . ')'
    );
    $byId = array_column($rows, null, 'book_id');

    return array_values(array_filter(array_map(fn($id) => $byId[$id] ?? null, $bookIds)));   // in the order they were added
}

/** Why these books can't be requested together. Empty means they can. */
function request_problems_for(array $member, array $bookIds): array
{
    $problems = waiting_request($member['user_id']) ? [WAITING_REQUEST_TEXT] : [];
    $problems = [...$problems, ...borrow_problems($member, $bookIds, [], isOnline: true)];
    foreach (request_list_books($bookIds) as $book) {
        if ($book['free'] == 0) {
            $problems[] = "No copy of {$book['title']} is available right now.";
        }
    }

    return array_values(array_unique($problems));
}

/** Why this member can't add this book to their request list, e.g. for the book page. Empty means they can. */
function request_problems(array $member, int $bookId): array
{
    $problems = request_problems_for($member, array_values(array_unique([...request_list(), $bookId])));
    $free = count_of("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE book_id = ? AND status = 'AVAILABLE' AND deleted_at IS NULL", [$bookId]);

    // Only this book's own "no copy" line: one about another book in the list is shown on the list.
    $problems = array_values(array_filter($problems, fn($problem) => !str_starts_with($problem, 'No copy of ')));

    return $free > 0 ? $problems : [...$problems, 'No copy is available right now.'];
}

/**
 * What the request cart shows (components/request_cart.php): the request already waiting, or the books picked and
 * why they can't be sent yet, with the numbers around it. One function, so the pages and the API show the same.
 */
function request_cart_state(array $member): array
{
    $waiting = waiting_request($member['user_id']);
    $books = $waiting ? [] : request_list_books(request_list());
    $out = count(array_filter(counted_loans($member['user_id']), fn(array $loan): bool => $loan['status'] === 'BORROWED'));

    return [
        'waiting' => $waiting,
        'books' => $books,
        'listed' => array_map('intval', array_column($books, 'book_id')),
        'problems' => $books ? request_problems_for($member, array_column($books, 'book_id')) : [],
        'out' => $out,
        'max' => (int) $member['max_books'],
        'loan_days' => (int) $member['loan_days'],
        'room' => max(0, (int) $member['max_books'] - $out - count($books)),
        'due_at' => open_session($member['user_id'])['due_at'] ?? null,
    ];
}

/** Puts a book in the request list. Returns an error or null. */
function add_to_request_list(int $userId, int $bookId): ?string
{
    $member = load_member('u.user_id', $userId);
    if ($member === null || find_book($bookId) === null) {
        return 'This book is not in the library.';
    }
    $list = request_list();
    if (in_array($bookId, $list, true)) {
        return null;
    }
    $problems = request_problems($member, $bookId);
    if ($problems) {
        return implode(' ', $problems);
    }
    $_SESSION['request_list'] = [...$list, $bookId];

    return null;
}

/** Takes a book out of the request list. */
function remove_from_request_list(int $bookId): void
{
    $_SESSION['request_list'] = array_values(array_diff(request_list(), [$bookId]));
}

/** Sends the request list as one request, and empties it. Returns an error or null. */
function send_request_list(int $userId): ?string
{
    $list = request_list();
    if (!$list) {
        return 'Your request list is empty. Add books from their pages first.';
    }
    $error = request_books($userId, $list);
    if ($error === null) {
        $_SESSION['request_list'] = [];
    }

    return $error;
}

/** Reserves a copy of each book, all in one request: all of them or none. Returns an error or null. */
function request_books(int $userId, array $bookIds): ?string
{
    $bookIds = array_map('intval', $bookIds);
    sort($bookIds);   // lock order: lower ids first

    return in_transaction(function () use ($userId, $bookIds): ?string {
        $member = load_member('u.user_id', $userId, lock: true);
        if ($member === null || !$bookIds || in_array(null, array_map('find_book', $bookIds), true)) {
            return 'This book is not in the library.';
        }
        $problems = [...(waiting_request($userId) ? [WAITING_REQUEST_TEXT] : []), ...borrow_problems($member, $bookIds, [], isOnline: true)];
        if ($problems) {
            return implode(' ', $problems);
        }

        $copyIds = [];
        foreach ($bookIds as $bookId) {
            $copyId = pick_copy($bookId);
            if ($copyId === null) {
                $title = find_book($bookId)['title'];
                // Nothing is written yet, so nothing to undo.
                return count($bookIds) === 1 ? 'Someone just took the last copy.' : "Someone just took the last copy of $title. Remove it from your list and send again.";
            }
            $copyIds[$bookId] = $copyId;
        }

        $session = open_session($userId);
        if ($session === null) {
            db()->prepare('INSERT INTO dbo.libsys_borrow_sessions (user_id) VALUES (?)')->execute([$userId]);
            $session = open_session($userId);
        }

        // One time for every book, so they read as one request.
        $sentAt = row_of('SELECT CAST(GETDATE() AS DATETIME2(0)) AS now')['now'];
        foreach ($copyIds as $bookId => $copyId) {
            $loanId = row_of(
                "INSERT INTO dbo.libsys_loans (session_id, copy_id, channel, status, requested_at)
                 OUTPUT INSERTED.loan_id VALUES (?, ?, 'ONLINE', 'REQUESTED', ?)",
                [$session['session_id'], $copyId, $sentAt]
            )['loan_id'];
            // The place doesn't change, so staff know where to find it.
            db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'REQUESTED', updated_at = GETDATE() WHERE copy_id = ?")->execute([$copyId]);
            audit_log($userId, 'REQUEST', 'loans', $loanId, null, ['book_id' => $bookId, 'copy_id' => $copyId]);
        }

        return null;
    });
}

/** One book as a request of its own. */
function request_book(int $userId, int $bookId): ?string
{
    return request_books($userId, [$bookId]);
}

/** The member cancels every book of their waiting request. No warning. Returns an error or null. */
function cancel_whole_request(int $userId): ?string
{
    return in_transaction(function () use ($userId): ?string {
        load_member('u.user_id', $userId, lock: true);
        $session = open_session($userId);
        if ($session === null || !waiting_request($userId)) {
            return 'You have no request waiting.';
        }
        cancel_loans($userId, $userId, 'You cancelled this request.');
        close_if_done($session['session_id'], $userId);

        return null;
    });
}

/** The member cancels one book of their waiting request. No warning. Returns an error or null. */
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

// ---------------------------------------------------------------------------
// The member's requests, one row per request (books sent together share their requested_at)
// ---------------------------------------------------------------------------

/** Every request the member sent, newest first: ['sent', 'books' => loan rows, 'badge', 'status', 'is_waiting']. */
function my_requests(int $userId): array
{
    $loans = rows_of(
        "SELECT l.loan_id, l.public_id, l.status, l.requested_at, l.ready_at, l.pickup_by, l.borrowed_at, l.returned_at,
                l.cancelled_at, l.decline_reason, c.call_no, b.book_id, b.category_id, b.title, b.cover_url, g.code, g.name AS category
         FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE s.user_id = ? AND l.channel = 'ONLINE'
         ORDER BY l.requested_at DESC, c.call_no",
        [$userId]
    );
    $requests = [];
    foreach ($loans as $loan) {
        $requests[$loan['requested_at']]['sent'] = $loan['requested_at'];
        $requests[$loan['requested_at']]['books'][] = $loan;
    }

    return array_values(array_map(fn($request) => $request + request_summary($request['books']), $requests));
}

/** What a whole request is at now, from its books: ['badge', 'status', 'is_waiting']. */
function request_summary(array $books): array
{
    $statuses = array_column($books, 'status');
    $has = fn(string ...$these) => (bool) array_intersect($statuses, $these);
    $count = count($books);

    [$badge, $status, $isWaiting] = match (true) {
        $has('REQUESTED') && $has('ON_HOLD') => ['wait', 'Partly ready at the desk', true],
        $has('REQUESTED') => ['wait', 'Being taken from the shelf', true],
        $has('ON_HOLD') => ['ok', 'Ready at the desk', true],
        $has('BORROWED', 'RETURNED', 'LOST') => ['ok', count(array_intersect($statuses, ['BORROWED', 'RETURNED', 'LOST'])) === $count ? 'Picked up' : 'Partly picked up', false],
        $has('EXPIRED') => ['bad', 'Not picked up', false],
        $has('DECLINED') => ['bad', 'Not found on the shelf', false],
        default => ['', 'Cancelled', false],
    };

    return ['badge' => $badge, 'status' => $status, 'is_waiting' => $isWaiting];
}

/** One book of a request: [badge, what happened to it]. */
function request_book_status(array $loan): array
{
    return match ($loan['status']) {
        'REQUESTED' => ['wait', 'Being taken from the shelf'],
        'ON_HOLD' => ['ok', 'Ready until ' . format_date($loan['pickup_by'])],
        'BORROWED' => ['ok', 'Picked up, out with you'],
        'RETURNED' => ['ok', 'Picked up and returned'],
        'LOST' => ['bad', 'Picked up, marked lost'],
        'EXPIRED' => ['bad', 'Not picked up'],
        'DECLINED' => ['bad', 'Not found: ' . ($loan['decline_reason'] ?? 'not on the shelf')],
        default => ['', 'Cancelled'],
    };
}
