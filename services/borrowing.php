<?php
// Borrowing rules: who may borrow, checkout, return, renew and closing a borrowing.
// Lock order: members (lower id first), then copies (lower id first).

require_once __DIR__ . '/copies.php';
require_once __DIR__ . '/penalties.php';
require_once __DIR__ . '/receipts.php';

const ACTIVE_LOANS = "('REQUESTED','ON_HOLD','BORROWED')";
const RETURN_CONDITIONS = ['OK' => 'Fine', 'DAMAGED' => 'Damaged, can be repaired', 'UNUSABLE' => 'Damaged, unusable'];
const MAX_SCANS = 50;

/** Copy ids sent by the screen, e.g. copies[]=5. */
function sent_copies(mixed $value): array
{
    return is_array($value) ? array_values(array_filter(array_map('record_id', $value))) : [];
}

// ---------------------------------------------------------------------------
// Reading
// ---------------------------------------------------------------------------

/** A member with everything the rules need. $where is our own SQL. */
function load_member(string $where, mixed $value, bool $lock = false): ?array
{
    $hint = $lock ? 'WITH (UPDLOCK, HOLDLOCK)' : '';

    return row_of(
        "SELECT u.user_id, u.public_id, u.first_name, u.last_name, u.status, u.email_verified_at, u.identity_verified_at,
                r.name AS role, t.name AS member_type, t.max_books, t.loan_days, t.max_renewals, t.renewal_days, t.needs_membership,
                e.employee_no, CASE WHEN e.is_active = 1 AND e.deleted_at IS NULL THEN 1 ELSE 0 END AS employee_active
         FROM dbo.libsys_users AS u $hint
         JOIN dbo.libsys_roles AS r ON r.role_id = u.role_id
         JOIN dbo.libsys_member_types AS t ON t.member_type_id = u.member_type_id
         LEFT JOIN dbo.libsys_employees AS e ON e.employee_id = u.employee_id
         WHERE $where = ? AND u.deleted_at IS NULL",
        [$value]
    );
}

function open_session(int $userId): ?array
{
    return row_of(
        "SELECT session_id, first_borrowed_at, due_at, renew_count,
                CASE WHEN due_at < GETDATE() THEN 1 ELSE 0 END AS is_past_due
         FROM dbo.libsys_borrow_sessions WHERE user_id = ? AND status = 'OPEN'",
        [$userId]
    );
}

/** Books that count for the limit: out, on hold or requested. */
function counted_loans(int $userId): array
{
    return rows_of(
        'SELECT l.loan_id, l.status, l.copy_id, c.book_id, c.call_no, b.title
         FROM dbo.libsys_borrow_sessions AS s
         JOIN dbo.libsys_loans AS l ON l.session_id = s.session_id AND l.status IN ' . ACTIVE_LOANS . "
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE s.user_id = ? AND s.status = 'OPEN'
         ORDER BY l.status, c.call_no",
        [$userId]
    );
}

function has_active_membership(int $userId): bool
{
    return count_of(
        "SELECT COUNT(*) FROM dbo.libsys_memberships WHERE user_id = ? AND status = 'ACTIVE' AND starts_at <= GETDATE() AND ends_at > GETDATE()",
        [$userId]
    ) > 0;
}

/**
 * Penalties that stop new borrowing right now. The start isn't checked: a suspension starts when it is issued,
 * and the column rounds to seconds, so it could look like it starts in half a second.
 */
function blocking_penalties(int $userId): array
{
    return rows_of(
        "SELECT type, ends_at FROM dbo.libsys_penalties
         WHERE user_id = ? AND status = 'ACTIVE'
           AND (type IN ('REPLACEMENT','HR_REFERRAL') OR (type = 'SUSPENSION' AND ends_at > GETDATE()))",
        [$userId]
    );
}

/** The waiting or current loan of a copy. */
function active_loan(int $copyId): ?array
{
    return row_of(
        'SELECT l.loan_id, l.status, l.session_id, s.user_id, s.due_at, u.first_name, u.last_name
         FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         JOIN dbo.libsys_users AS u ON u.user_id = s.user_id
         WHERE l.copy_id = ? AND l.status IN ' . ACTIVE_LOANS,
        [$copyId]
    );
}

/** The copy of a scanned barcode or a typed call number. */
function find_scanned_copy(string $text): ?array
{
    $row = row_of('SELECT copy_id, 0 AS typed FROM dbo.libsys_book_copies WHERE accession_no = ?', [$text])
        ?? row_of('SELECT copy_id, 1 AS typed FROM dbo.libsys_book_copies WHERE call_no = ? AND deleted_at IS NULL', [$text]);

    return $row === null ? null : find_copy($row['copy_id']) + ['typed' => $row['typed'] === 1];
}

/** Another available copy of a book, locked for us. Copies someone else is taking right now are skipped. */
function pick_copy(int $bookId, array $notThese = []): ?int
{
    $except = $notThese ? ' AND copy_id NOT IN (' . implode(', ', array_map('intval', $notThese)) . ')' : '';

    return row_of(
        "SELECT TOP 1 copy_id FROM dbo.libsys_book_copies WITH (UPDLOCK, ROWLOCK, READPAST)
         WHERE book_id = ? AND status = 'AVAILABLE' AND deleted_at IS NULL$except
         ORDER BY CASE place WHEN 'HOLD_SHELF' THEN 1 WHEN 'SHELF' THEN 2 ELSE 3 END, copy_no",
        [$bookId]
    )['copy_id'] ?? null;
}

// ---------------------------------------------------------------------------
// Who may borrow
// ---------------------------------------------------------------------------

/**
 * Why this member can't take these books. Empty means they can.
 * $bookIds are the titles being added or picked up, $pickupIds the loans being picked up (already counted).
 * $isOnline: a request by the member. The texts then speak to them, and the company ID is checked later, at the desk.
 */
function borrow_problems(array $member, array $bookIds, array $pickupIds = [], bool $isOnline = false): array
{
    $problems = [];
    $they = $isOnline ? 'You' : 'They';

    if ($member['status'] !== 'ACTIVE' || $member['email_verified_at'] === null) {
        $problems[] = 'The account is not active.';
    }
    if ($member['member_type'] === 'EMPLOYEE') {
        if (!$member['employee_active']) {
            $problems[] = "$they are not an active employee.";
        } elseif (!$isOnline && $member['identity_verified_at'] === null) {
            $problems[] = 'Check their company ID first.';
        }
    }
    if ($member['needs_membership'] && !has_active_membership($member['user_id'])) {
        $problems[] = "$they have no active membership.";
    }
    if ($isOnline) {
        if (setting('online_requests_enabled') !== '1') {
            $problems[] = 'Online requests are switched off right now.';
        }
        $pause = row_of("SELECT MAX(ends_at) AS ends_at FROM dbo.libsys_penalties WHERE user_id = ? AND type = 'REQUEST_PAUSE' AND status = 'ACTIVE' AND ends_at > GETDATE()", [$member['user_id']])['ends_at'];
        if ($pause !== null) {
            $problems[] = 'Online requests are paused until ' . format_date($pause) . '. You can still borrow at the desk.';
        }
    }

    $loans = counted_loans($member['user_id']);
    $session = open_session($member['user_id']);
    if ($session !== null && $session['is_past_due'] && in_array('BORROWED', array_column($loans, 'status'), true)) {
        $problems[] = "$they have an overdue book.";
    }

    foreach (blocking_penalties($member['user_id']) as $penalty) {
        $problems[] = match ($penalty['type']) {
            'SUSPENSION' => 'Suspended until ' . format_date($penalty['ends_at']) . '.',
            'REPLACEMENT' => "$they still have to replace a book.",
            default => "$they were referred to HR.",
        };
    }

    $others = array_filter($loans, fn($loan) => !in_array($loan['loan_id'], $pickupIds, true));
    if (count($others) + count($bookIds) > $member['max_books']) {
        $problems[] = "The limit is {$member['max_books']} books.";
    }
    if (count($bookIds) !== count(array_unique($bookIds)) || array_intersect($bookIds, array_column($others, 'book_id'))) {
        $problems[] = "$they can have only one copy of the same title.";
    }

    return array_values(array_unique($problems));
}

/** Why this staff member can't check out to this member, or null. */
function desk_problem(array $staff, array $member): ?string
{
    if (is_own_account($staff, $member['user_id'])) {
        return 'This is your own account. Another staff member must do it.';
    }

    return $staff['role'] === 'SHELF_ASSISTANT' && $member['role'] === 'MEMBER'
        ? 'A shelf assistant can only check out books to other staff.' : null;
}

// ---------------------------------------------------------------------------
// Checkout
// ---------------------------------------------------------------------------

/**
 * What a scan means at checkout (CLAUDE.md 5.3): ['loan' => row or null] to go on, ['swap' => the other member's loan],
 * or ['refuse' => why].
 */
function checkout_scan(array $copy, int $userId): array
{
    if ($copy['deleted_at'] !== null || $copy['book_deleted_at'] !== null) {
        return ['refuse' => 'This copy was withdrawn. Put it on the repair shelf.'];
    }

    $loan = active_loan($copy['copy_id']);
    $isTheirs = $loan !== null && $loan['user_id'] === $userId;

    return match ($copy['status']) {
        'AVAILABLE', 'MISSING' => ['loan' => null],   // a missing copy was just found
        'REQUESTED' => $isTheirs ? ['loan' => $loan] : ['loan' => null, 'swap' => $loan],   // the other one may get another copy
        'ON_HOLD' => $isTheirs ? ['loan' => $loan] : ['refuse' => 'Someone else is waiting for this copy. Put it on the hold shelf.'],
        'ON_LOAN' => ['refuse' => $isTheirs ? 'Already on their account.' : 'This is on loan to someone else. Check it in first.'],
        'LOST' => ['refuse' => 'This copy is marked Lost. The librarian must mark it found first.'],
        default => ['refuse' => 'This copy is under repair. Put it on the repair shelf.'],
    };
}

/** Checks a whole basket. Used for each scan, and again with locks at Finish. */
function plan_checkout(array $member, array $copyIds, bool $lock = false): array
{
    $copyIds = array_unique($copyIds);
    sort($copyIds);
    $items = $problems = [];

    foreach ($copyIds as $copyId) {
        $copy = find_copy($copyId, $lock);
        $scan = $copy === null ? ['refuse' => 'A copy no longer exists.'] : checkout_scan($copy, $member['user_id']);
        $swapTo = null;

        if (isset($scan['swap'])) {
            $swapTo = pick_copy($copy['book_id'], $copyIds);
            if ($swapTo === null) {
                $scan = ['refuse' => 'Someone else requested this copy and there is no other. Put it on the hold shelf.'];
            }
        }

        if (isset($scan['refuse'])) {
            $problems[] = ($copy === null ? '' : "{$copy['call_no']}: ") . $scan['refuse'];
        } else {
            $items[] = ['copy' => $copy, 'loan' => $scan['loan'], 'swap' => $scan['swap'] ?? null, 'swap_to' => $swapTo];
        }
    }

    $bookIds = array_map(fn($item) => $item['copy']['book_id'], $items);
    $pickupIds = array_column(array_filter(array_column($items, 'loan')), 'loan_id');

    return ['items' => $items, 'problems' => [...$problems, ...borrow_problems($member, $bookIds, $pickupIds)]];
}

/** Returns ['error' => text] or ['receipt' => ...]. */
function check_out(array $staff, int $userId, array $copyIds): array
{
    $result = in_transaction(function () use ($staff, $userId, $copyIds): array {
        // A swap changes another member's request, so lock everyone involved, lower id first.
        $locked = [$userId];
        foreach (array_slice($copyIds, 0, MAX_SCANS) as $copyId) {
            $locked[] = active_loan($copyId)['user_id'] ?? $userId;
        }
        $locked = array_unique($locked);
        sort($locked);
        $members = [];
        foreach ($locked as $lockId) {
            $members[$lockId] = load_member('u.user_id', $lockId, lock: true);
        }

        $member = $members[$userId];
        if ($member === null) {
            return ['error' => 'This account no longer exists.'];
        }

        $problem = desk_problem($staff, $member);
        if ($problem !== null) {
            return ['error' => $problem];
        }
        if (!$copyIds || count($copyIds) > MAX_SCANS) {
            return ['error' => 'Scan a book first.'];
        }

        $plan = plan_checkout($member, $copyIds, lock: true);
        if ($plan['problems']) {
            return ['error' => implode(' ', $plan['problems'])];
        }
        foreach ($plan['items'] as $item) {
            if ($item['swap'] !== null && !in_array($item['swap']['user_id'], $locked, true)) {
                return ['error' => "{$item['copy']['call_no']}: its request just changed. Try again."];
            }
        }

        $session = start_borrowing($member);
        $lines = $items = [];
        $due = format_date($session['due_at']);
        $firstLoanId = null;

        foreach ($plan['items'] as ['copy' => $copy, 'loan' => $loan, 'swap' => $swap, 'swap_to' => $swapTo]) {
            if ($swap !== null) {
                swap_request($staff['user_id'], $swap, $copy, $swapTo);
            }
            if ($loan === null) {
                $loanId = row_of(
                    "INSERT INTO dbo.libsys_loans (session_id, copy_id, channel, status, borrowed_at, issued_by)
                     OUTPUT INSERTED.loan_id VALUES (?, ?, 'DESK', 'BORROWED', GETDATE(), ?)",
                    [$session['session_id'], $copy['copy_id'], $staff['user_id']]
                )['loan_id'];
            } else {
                $loanId = $loan['loan_id'];
                db()->prepare("UPDATE dbo.libsys_loans SET status = 'BORROWED', borrowed_at = GETDATE(), issued_by = ? WHERE loan_id = ?")
                    ->execute([$staff['user_id'], $loanId]);
            }

            db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'ON_LOAN', place = 'OUT', missing_since = NULL, reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?")
                ->execute([$copy['copy_id']]);
            audit_log(
                $staff['user_id'], 'CHECKOUT', 'loans', $loanId,
                ['copy_status' => $copy['status']], ['call_no' => $copy['call_no'], 'due_at' => $session['due_at']]
            );
            $lines[] = "{$copy['title']} ({$copy['call_no']})";
            $items[] = ['title' => $copy['title'], 'call' => $copy['call_no'], 'barcode' => $copy['accession_no'], 'detail' => $loan === null ? "Due $due" : "Picked up, due $due"];
            $firstLoanId ??= (int) $loanId;
        }

        $renewalsLeft = max(0, (int) $member['max_renewals'] - (int) $session['renew_count']);
        $receipt = make_receipt(
            'Checkout receipt', $member, $staff, receipt_number('CO', $firstLoanId), $items,
            [
                ['Books this time', (string) count($items)],
                ['Books out now', (string) books_out_now($userId)],
                ['Renewals left', $renewalsLeft === 0 ? 'None' : (string) $renewalsLeft],
                ['Due date', "$due, 11:59 PM"],
            ],
            'Return the books at the desk and wait for your return receipt. Renew online before the due date.',
            $lines
        );
        $message = add_notification($userId, 'CHECKOUT_RECEIPT', 'Checkout receipt', receipt_message($receipt, 'Books you borrowed'));

        return ['receipt' => $receipt, 'messages' => [$message]];
    });

    email_notifications($result['messages'] ?? []);
    unset($result['messages']);

    return $result;
}

/** Gives a waiting request another copy. */
function swap_request(?int $actorId, array $loan, array $oldCopy, int $newCopyId): void
{
    db()->prepare('UPDATE dbo.libsys_loans SET copy_id = ? WHERE loan_id = ?')->execute([$newCopyId, $loan['loan_id']]);
    db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'REQUESTED', updated_at = GETDATE() WHERE copy_id = ?")->execute([$newCopyId]);
    audit_log($actorId, 'UPDATE', 'loans', $loan['loan_id'], ['copy_id' => $oldCopy['copy_id']], ['copy_id' => $newCopyId, 'reason' => 'another copy']);
}

/** The member's open borrowing with its due date set. The first checkout of a borrowing sets it. */
function start_borrowing(array $member): array
{
    $session = open_session($member['user_id']);

    if ($session === null) {
        db()->prepare('INSERT INTO dbo.libsys_borrow_sessions (user_id) VALUES (?)')->execute([$member['user_id']]);
        $session = open_session($member['user_id']);
    }
    if ($session['first_borrowed_at'] === null) {
        // The last second of the due date
        db()->prepare(
            'UPDATE dbo.libsys_borrow_sessions
             SET first_borrowed_at = GETDATE(),
                 due_at = DATEADD(SECOND, -1, DATEADD(DAY, CAST(? AS INT) + 1, CAST(CAST(GETDATE() AS DATE) AS DATETIME2(0))))
             WHERE session_id = ?'
        )->execute([$member['loan_days'], $session['session_id']]);
        $session = open_session($member['user_id']);
    }

    return $session;
}

// ---------------------------------------------------------------------------
// Return
// ---------------------------------------------------------------------------

/** What a scan means at return: ['loan' => row] or ['refuse' => why]. */
function return_scan(array $staff, array $copy): array
{
    $loan = active_loan($copy['copy_id']);

    if ($loan === null || $loan['status'] !== 'BORROWED') {
        return ['refuse' => $copy['status'] === 'LOST'
            ? 'This copy is marked Lost. The librarian must mark it found.'
            : 'Not on loan, so there is nothing to return. Its status is ' . strtolower(label_of($copy['status'])) . '.'];
    }

    return is_own_account($staff, $loan['user_id'])
        ? ['refuse' => 'This is your own loan. Another staff member must return it.']
        : ['loan' => $loan];
}

/** $conditions is copy id => OK, DAMAGED or UNUSABLE. Returns ['error' => text] or ['receipts' => [...]]. */
function check_in(array $staff, array $conditions): array
{
    if (!$conditions || count($conditions) > MAX_SCANS || array_diff($conditions, array_keys(RETURN_CONDITIONS))) {
        return ['error' => 'Scan a book first, and choose its condition.'];
    }

    ksort($conditions);

    $result = in_transaction(function () use ($staff, $conditions): array {
        // Find the borrowers first, so members are locked before copies.
        $userIds = [];
        foreach (array_keys($conditions) as $copyId) {
            $userIds[] = active_loan($copyId)['user_id'] ?? 0;
        }
        $userIds = array_unique($userIds);
        sort($userIds);
        foreach ($userIds as $userId) {
            load_member('u.user_id', $userId, lock: true);
        }

        $returns = [];
        foreach ($conditions as $copyId => $condition) {
            $copy = find_copy($copyId, lock: true);
            $scan = $copy === null ? ['refuse' => 'A copy no longer exists.'] : return_scan($staff, $copy);
            if (isset($scan['refuse'])) {
                return ['error' => ($copy === null ? '' : "{$copy['call_no']}: ") . $scan['refuse']];
            }
            if (!in_array($scan['loan']['user_id'], $userIds, true)) {
                return ['error' => "{$copy['call_no']}: its loan just changed. Scan it again."];
            }
            $returns[$scan['loan']['user_id']][] = ['copy' => $copy, 'loan' => $scan['loan'], 'condition' => $condition];
        }

        $receipts = $messages = [];
        foreach ($returns as $userId => $items) {
            // What the receipt shows per book, worked out before the return is saved
            $receiptItems = array_map(function (array $item): array {
                $late = late_days($item['loan']['due_at'], time());
                $detail = $late === 0 ? 'On time' : "$late " . ($late === 1 ? 'day' : 'days') . ' late';
                return [
                    'title' => $item['copy']['title'], 'call' => $item['copy']['call_no'], 'barcode' => $item['copy']['accession_no'],
                    'detail' => $detail . ($item['condition'] === 'OK' ? '' : ', ' . strtolower(RETURN_CONDITIONS[$item['condition']])),
                    'late' => $late,
                ];
            }, $items);
            $lines = array_map(fn($item) => return_one($staff, $item), $items);
            foreach ($items as $item) {
                if ($item['condition'] === 'UNUSABLE') {
                    $messages[] = add_replacement($userId, $item['loan']['session_id'], $item['loan']['loan_id'], "Replace {$item['copy']['title']} ({$item['copy']['call_no']}): damaged, unusable", $staff['user_id']);
                }
            }
            foreach (array_unique(array_map(fn($item) => $item['loan']['session_id'], $items)) as $sessionId) {
                array_push($messages, ...close_if_done($sessionId, $userId));
            }
            array_push($messages, ...cancel_if_blocked($userId));
            $lateCount = count(array_filter($receiptItems, fn(array $item): bool => $item['late'] > 0));
            $receipts[] = make_receipt(
                'Return receipt', load_member('u.user_id', $userId), $staff, receipt_number('RT', (int) $items[0]['loan']['loan_id']),
                array_map(fn(array $item): array => array_diff_key($item, ['late' => 0]), $receiptItems),
                [
                    ['Books returned', (string) count($receiptItems)],
                    ['Returned late', (string) $lateCount],
                    ['Books still out', (string) books_out_now($userId)],
                ],
                'Keep this receipt. No receipt means not returned.' . ($lateCount > 0 ? ' Late returns can lead to a suspension and a strike: see My borrowing.' : ''),
                $lines
            );
            $messages[] = add_notification($userId, 'RETURN_RECEIPT', 'Return receipt', receipt_message(end($receipts), 'Books you returned'));
        }

        return ['receipts' => $receipts, 'messages' => $messages];
    });

    email_notifications($result['messages'] ?? []);
    unset($result['messages']);

    return $result;
}

/** Saves one return and describes it for the receipt. $via is DESK, or FOUND when it was left somewhere. */
function return_one(array $staff, array $item, string $via = 'DESK'): string
{
    ['copy' => $copy, 'loan' => $loan, 'condition' => $condition] = $item;

    db()->prepare("UPDATE dbo.libsys_loans SET status = 'RETURNED', returned_at = GETDATE(), returned_via = ?, received_by = ?, return_condition = ? WHERE loan_id = ?")
        ->execute([$via, $staff['user_id'], $condition, $loan['loan_id']]);

    $isFine = $condition === 'OK';
    db()->prepare('UPDATE dbo.libsys_book_copies SET status = ?, place = ?, condition = ?, reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?')
        ->execute([$isFine ? 'AVAILABLE' : 'REPAIR', $isFine ? 'JUST_RETURNED' : 'REPAIR_SHELF', $isFine ? $copy['condition'] : 'DAMAGED', $copy['copy_id']]);

    $late = late_days($loan['due_at'], time());
    audit_log($staff['user_id'], 'RETURN', 'loans', $loan['loan_id'], null, ['call_no' => $copy['call_no'], 'condition' => $condition, 'days_late' => $late]);

    return "{$copy['title']} ({$copy['call_no']}): " . late_text($late) . ($isFine ? '' : ', ' . strtolower(RETURN_CONDITIONS[$condition]));
}

function late_text(int $days): string
{
    return $days === 0 ? 'returned on time' : "returned $days " . ($days === 1 ? 'day' : 'days') . ' late';
}

/**
 * Closes a borrowing when no book in it is out (CLAUDE.md 5.4) and settles its late penalties. Waiting requests
 * move to a new one, so a held book never gets an old due date, or are cancelled if a penalty now blocks borrowing.
 * Lock the member first. Returns message ids.
 */
function close_if_done(int $sessionId, int $userId): array
{
    $session = row_of("SELECT first_borrowed_at FROM dbo.libsys_borrow_sessions WHERE session_id = ? AND status = 'OPEN'", [$sessionId]);
    $statuses = array_column(rows_of('SELECT status FROM dbo.libsys_loans WHERE session_id = ? AND status IN ' . ACTIVE_LOANS, [$sessionId]), 'status');

    // A borrowing that only has requests so far stays open while one is waiting.
    if ($session === null || in_array('BORROWED', $statuses, true) || ($statuses && $session['first_borrowed_at'] === null)) {
        return [];
    }

    $messages = settle_late($sessionId, $userId);

    if ($statuses && blocking_penalties($userId)) {
        array_push($messages, ...cancel_loans($userId, null, 'A penalty started, so your request was cancelled.'));
        $statuses = [];
    }

    db()->prepare("UPDATE dbo.libsys_borrow_sessions SET status = 'CLOSED', closed_at = GETDATE() WHERE session_id = ?")->execute([$sessionId]);

    if ($statuses) {
        $newId = row_of('INSERT INTO dbo.libsys_borrow_sessions (user_id) OUTPUT INSERTED.session_id VALUES (?)', [$userId])['session_id'];
        db()->prepare("UPDATE dbo.libsys_loans SET session_id = ? WHERE session_id = ? AND status IN ('REQUESTED','ON_HOLD')")->execute([$newId, $sessionId]);
    }

    return $messages;
}

// ---------------------------------------------------------------------------
// Cancelling waiting requests
// ---------------------------------------------------------------------------

/** Cancels waiting requests (all, or one) and tells the member once. The copies stay where they are. Doesn't close the borrowing. */
function cancel_loans(int $userId, ?int $actorId, string $why, ?int $onlyLoanId = null): array
{
    $loans = array_filter(
        counted_loans($userId),
        fn($loan) => $loan['status'] !== 'BORROWED' && ($onlyLoanId === null || $loan['loan_id'] === $onlyLoanId)
    );

    foreach ($loans as $loan) {
        db()->prepare("UPDATE dbo.libsys_loans SET status = 'CANCELLED', cancelled_at = GETDATE() WHERE loan_id = ?")->execute([$loan['loan_id']]);
        db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'AVAILABLE', updated_at = GETDATE() WHERE copy_id = ?")->execute([$loan['copy_id']]);
        audit_log($actorId, 'CANCEL', 'loans', $loan['loan_id'], ['status' => $loan['status']], ['status' => 'CANCELLED', 'reason' => $why]);
    }

    return $loans
        ? [add_notification($userId, 'REQUEST_CANCELLED', 'Request cancelled', $why . "\n" . implode("\n", array_column($loans, 'title')))]
        : [];
}

/** Cancels all waiting requests without a warning, and closes the borrowing if nothing is left. Lock the member first. */
function cancel_waiting(int $userId, ?int $actorId, string $why): array
{
    $messages = cancel_loans($userId, $actorId, $why);
    $session = $messages ? open_session($userId) : null;

    return $session === null ? $messages : [...$messages, ...close_if_done($session['session_id'], $userId)];
}

/** For a penalty that starts while other books are still out. */
function cancel_if_blocked(int $userId): array
{
    return blocking_penalties($userId) ? cancel_waiting($userId, null, 'A penalty started, so your request was cancelled.') : [];
}

// ---------------------------------------------------------------------------
// Renew
// ---------------------------------------------------------------------------

/** Why the member can't renew, or null. */
function renew_problem(array $member): ?string
{
    $session = open_session($member['user_id']);
    $isOut = in_array('BORROWED', array_column(counted_loans($member['user_id']), 'status'), true);

    return match (true) {
        $member['status'] !== 'ACTIVE' => 'The account is not active.',
        $session === null || !$isOut => 'There are no books to renew.',
        (bool) $session['is_past_due'] => 'A book is overdue.',
        $session['renew_count'] >= $member['max_renewals'] => 'This borrowing was already renewed.',
        $member['needs_membership'] && !has_active_membership($member['user_id']) => 'Renewing needs an active membership.',
        default => null,
    };
}

/** Members renew for themselves, or a librarian does it at the desk. Returns ['error'] or ['due']. */
function renew(int $actorId, int $userId): array
{
    return in_transaction(function () use ($actorId, $userId): array {
        $member = load_member('u.user_id', $userId, lock: true);
        $problem = $member === null ? 'This account no longer exists.' : renew_problem($member);
        if ($problem !== null) {
            return ['error' => $problem];
        }

        $old = open_session($userId);
        db()->prepare('UPDATE dbo.libsys_borrow_sessions SET due_at = DATEADD(DAY, CAST(? AS INT), due_at), renew_count = renew_count + 1 WHERE session_id = ?')
            ->execute([$member['renewal_days'], $old['session_id']]);
        $new = open_session($userId);
        audit_log($actorId, 'RENEW', 'borrow_sessions', $old['session_id'], ['due_at' => $old['due_at']], ['due_at' => $new['due_at']]);

        return ['due' => format_date($new['due_at'])];
    });
}

// ---------------------------------------------------------------------------
// Identity
// ---------------------------------------------------------------------------

/** The librarian saw the company ID, once. Returns an error or null. */
function check_identity(array $staff, int $userId): ?string
{
    return in_transaction(function () use ($staff, $userId): ?string {
        $member = load_member('u.user_id', $userId, lock: true);

        if ($member === null || $member['member_type'] !== 'EMPLOYEE') {
            return 'Only employees have a company ID check.';
        }
        if (is_own_account($staff, $userId)) {
            return 'This is your own account. Another staff member must do it.';
        }
        if ($member['identity_verified_at'] !== null) {
            return null;
        }

        db()->prepare('UPDATE dbo.libsys_users SET identity_verified_at = GETDATE(), identity_verified_by = ?, updated_at = GETDATE() WHERE user_id = ?')
            ->execute([$staff['user_id'], $userId]);
        audit_log($staff['user_id'], 'ID_CHECK', 'users', $userId, null, ['reason' => 'first borrowing']);

        return null;
    });
}

/** For members without their card. The desk sees an ID before serving one. */
function search_members(string $search): array
{
    $like = like_text($search);

    return rows_of(
        "SELECT TOP 10 u.public_id, u.first_name, u.last_name, t.name AS member_type, e.employee_no
         FROM dbo.libsys_users AS u
         JOIN dbo.libsys_member_types AS t ON t.member_type_id = u.member_type_id
         LEFT JOIN dbo.libsys_employees AS e ON e.employee_id = u.employee_id
         WHERE u.deleted_at IS NULL AND (u.first_name + ' ' + u.last_name LIKE ? ESCAPE '\\' OR e.employee_no = ?)
         ORDER BY u.last_name, u.first_name",
        [$like, $search]
    );
}
