<?php
// The nightly steps of phase 2: missed pickups, Lost books, replacement deadlines and ended penalties.

require_once __DIR__ . '/requests.php';

// ---------------------------------------------------------------------------
// Missed pickups
// ---------------------------------------------------------------------------

/** One row per pickup (member and date), oldest first. */
function missed_pickup_rows(): array
{
    return rows_of(
        "SELECT DISTINCT s.user_id, l.pickup_by FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         WHERE l.status = 'ON_HOLD' AND l.pickup_by < CAST(GETDATE() AS DATE)
         ORDER BY l.pickup_by, s.user_id"
    );
}

/** Expires everything of that pickup. The copies stay on the hold shelf until the desk clears them. */
function expire_pickup(array $row): ?array
{
    $loans = rows_of(
        "SELECT l.loan_id, l.session_id, l.copy_id, b.title FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE s.user_id = ? AND l.status = 'ON_HOLD' AND l.pickup_by = ? AND l.pickup_by < CAST(GETDATE() AS DATE)",
        [$row['user_id'], $row['pickup_by']]
    );
    if (!$loans) {
        return null;   // picked up or cancelled meanwhile
    }

    foreach ($loans as $loan) {
        db()->prepare("UPDATE dbo.libsys_loans SET status = 'EXPIRED' WHERE loan_id = ?")->execute([$loan['loan_id']]);
        db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'AVAILABLE', updated_at = GETDATE() WHERE copy_id = ?")->execute([$loan['copy_id']]);
        audit_log(null, 'EXPIRE', 'loans', $loan['loan_id'], ['status' => 'ON_HOLD'], ['status' => 'EXPIRED']);
    }

    $missed = missed_pickups($row['user_id']);
    $limit = setting_int('missed_pickup_limit');
    $messages = [];

    $id = add_notification_once(
        $row['user_id'], 'MISSED_PICKUP', 'Missed pickup',
        'You did not pick up by ' . format_date($row['pickup_by']) . ':' . "\n" . implode("\n", array_column($loans, 'title'))
            . ($missed > 0 ? "\n\nMissed pickup $missed of $limit." : ''),
        "MISSED_PICKUP:{$row['user_id']}:{$row['pickup_by']}"
    );
    if ($id !== null) {
        $messages[] = $id;
    }
    if ($missed >= $limit) {
        $messages[] = add_penalty($row['user_id'], 'REQUEST_PAUSE', "$limit missed pickups. You can still borrow at the desk.", setting_int('request_pause_days'));
    }
    foreach (array_unique(array_column($loans, 'session_id')) as $sessionId) {
        array_push($messages, ...close_if_done($sessionId, $row['user_id']));
    }

    return $messages;
}

// ---------------------------------------------------------------------------
// Lost
// ---------------------------------------------------------------------------

/** Open borrowings whose books are overdue long enough to be Lost. */
function lost_rows(): array
{
    return rows_of(
        "SELECT s.session_id, s.user_id FROM dbo.libsys_borrow_sessions AS s
         WHERE s.status = 'OPEN' AND DATEDIFF(DAY, s.due_at, GETDATE()) >= CAST(? AS INT)
           AND EXISTS (SELECT 1 FROM dbo.libsys_loans AS l WHERE l.session_id = s.session_id AND l.status = 'BORROWED')",
        [setting_int('lost_after_overdue_days')]
    );
}

function lose_books(array $row): ?array
{
    $now = borrowing_now($row);
    if ($now === null || !in_array($row['session_id'], array_column(lost_rows(), 'session_id'), true)) {
        return null;   // returned or renewed meanwhile
    }

    $messages = [];
    foreach (array_filter(counted_loans($row['user_id']), fn($loan) => $loan['status'] === 'BORROWED') as $loan) {
        db()->prepare("UPDATE dbo.libsys_loans SET status = 'LOST', lost_at = GETDATE() WHERE loan_id = ?")->execute([$loan['loan_id']]);
        db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'LOST', place = 'UNKNOWN', updated_at = GETDATE() WHERE copy_id = ?")->execute([$loan['copy_id']]);
        audit_log(null, 'MARK_LOST', 'loans', $loan['loan_id'], ['status' => 'BORROWED'], ['status' => 'LOST']);

        $name = "{$loan['title']} ({$loan['call_no']})";
        $messages[] = add_replacement($row['user_id'], $row['session_id'], $loan['loan_id'], "Replace $name: overdue too long");
        $id = add_notification_once(
            $row['user_id'], 'BOOK_LOST', 'Book marked lost',
            "$name is now marked lost. Replace it by " . format_date(date('Y-m-d', strtotime('+' . setting_int('replacement_days') . ' days'))) . ', or bring it back to the desk.',
            "BOOK_LOST:{$loan['loan_id']}"
        );
        if ($id !== null) {
            $messages[] = $id;
        }
    }

    return [...$messages, ...close_if_done($row['session_id'], $row['user_id'])];
}

/** Copies missing too long. No member is involved, so these are done in one go. */
function lose_missing_copies(): array
{
    $copies = in_transaction(function (): array {
        $rows = rows_of(
            "UPDATE dbo.libsys_book_copies SET status = 'LOST', updated_at = GETDATE()
             OUTPUT INSERTED.copy_id
             WHERE status = 'MISSING' AND deleted_at IS NULL AND missing_since <= DATEADD(DAY, -CAST(? AS INT), GETDATE())",
            [setting_int('missing_to_lost_days')]
        );
        foreach ($rows as $copy) {
            audit_log(null, 'MARK_LOST', 'book_copies', $copy['copy_id'], ['status' => 'MISSING'], ['status' => 'LOST']);
        }

        return $rows;
    });

    return ['done' => count($copies), 'failed' => 0];
}

// ---------------------------------------------------------------------------
// Deadlines and ends
// ---------------------------------------------------------------------------

/** Replacements past their deadline that had no consequence yet. */
function late_replacement_rows(): array
{
    return rows_of(
        "SELECT p.penalty_id, p.user_id, p.session_id, p.loan_id FROM dbo.libsys_penalties AS p
         WHERE p.type = 'REPLACEMENT' AND p.status = 'ACTIVE' AND p.ends_at < GETDATE() AND p.loan_id IS NOT NULL
           AND NOT EXISTS (SELECT 1 FROM dbo.libsys_penalties AS n WHERE n.loan_id = p.loan_id AND n.type IN ('HR_REFERRAL','MEMBERSHIP_CANCELLED'))"
    );
}

/** Employees are referred to HR, outsiders lose their membership. The replacement itself stays active. */
function escalate_replacement(array $row): ?array
{
    if (!in_array($row['penalty_id'], array_column(late_replacement_rows(), 'penalty_id'), true)) {
        return null;
    }

    $member = load_member('u.user_id', $row['user_id']);
    $days = setting_int('replacement_days');

    if ($member['member_type'] === 'EMPLOYEE') {
        return [
            add_penalty($row['user_id'], 'HR_REFERRAL', "A book was not replaced in $days days", null, $row['session_id'], $row['loan_id']),
            fn() => email_hr($row['loan_id'], 'referral'),
        ];
    }

    db()->prepare("UPDATE dbo.libsys_memberships SET status = 'CANCELLED' WHERE user_id = ? AND status = 'ACTIVE'")->execute([$row['user_id']]);

    return [
        add_penalty($row['user_id'], 'MEMBERSHIP_CANCELLED', "A book was not replaced in $days days", null, $row['session_id'], $row['loan_id']),
        ...cancel_waiting($row['user_id'], null, 'Your membership was cancelled.'),
    ];
}

function ended_penalty_rows(): array
{
    return rows_of(
        "SELECT penalty_id, user_id, type FROM dbo.libsys_penalties
         WHERE status = 'ACTIVE' AND type IN ('SUSPENSION','REQUEST_PAUSE') AND ends_at <= GETDATE()"
    );
}

function end_penalty(array $row): ?array
{
    $update = db()->prepare("UPDATE dbo.libsys_penalties SET status = 'RESOLVED', resolved_at = GETDATE() WHERE penalty_id = ? AND status = 'ACTIVE' AND ends_at <= GETDATE()");
    $update->execute([$row['penalty_id']]);
    if ($update->rowCount() !== 1) {
        return null;
    }

    audit_log(null, 'UPDATE', 'penalties', $row['penalty_id'], ['status' => 'ACTIVE'], ['status' => 'RESOLVED', 'reason' => 'ended']);
    if ($row['type'] !== 'SUSPENSION') {
        return [];
    }

    $id = add_notification_once($row['user_id'], 'SUSPENSION_ENDED', 'Suspension ended', 'Your suspension is over.', "SUSPENSION_ENDED:{$row['penalty_id']}");

    return $id === null ? [] : [$id];
}
