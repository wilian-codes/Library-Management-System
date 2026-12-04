<?php
// Penalties (CLAUDE.md 5.10). Functions that issue one return message ids for email_notifications().
// Lock the member before calling any of them.

require_once __DIR__ . '/rules.php';
require_once __DIR__ . '/notifications.php';

/** Calendar days late, never below 0. */
function late_days(string $dueAt, int $now): int
{
    return max(0, (int) (new DateTime(substr($dueAt, 0, 10)))->diff(new DateTime(date('Y-m-d', $now)))->format('%r%a'));
}

// ---------------------------------------------------------------------------
// Issuing
// ---------------------------------------------------------------------------

/**
 * Saves a penalty and tells the member. $days null = no end.
 * It ends at the start of that day (a suspension of 5 days from Jan 3 ends when Jan 8 starts).
 * A deadline includes its whole last day.
 */
function add_penalty(int $userId, string $type, string $reason, ?int $days, ?int $sessionId = null, ?int $loanId = null, ?int $issuedBy = null, bool $isDeadline = false): int
{
    $row = row_of(
        'INSERT INTO dbo.libsys_penalties (user_id, session_id, loan_id, type, reason, issued_by, ends_at)
         OUTPUT INSERTED.penalty_id, INSERTED.ends_at
         VALUES (?, ?, ?, ?, ?, ?, DATEADD(SECOND, CAST(? AS INT), DATEADD(DAY, CAST(? AS INT), CAST(CAST(GETDATE() AS DATE) AS DATETIME2(0)))))',
        [$userId, $sessionId, $loanId, $type, $reason, $issuedBy, $isDeadline ? -1 : 0, $days === null ? null : $days + ($isDeadline ? 1 : 0)]
    );
    audit_log($issuedBy, 'CREATE', 'penalties', $row['penalty_id'], null, ['type' => $type, 'reason' => $reason, 'ends_at' => $row['ends_at']]);

    $until = $row['ends_at'] === null ? '' : ($isDeadline ? "\nBy " : "\nUntil ") . format_date($row['ends_at']);

    return add_notification($userId, 'PENALTY_ISSUED', 'Penalty: ' . strtolower(label_of($type)), $reason . $until);
}

/** The later end date wins: a shorter suspension is replaced, and nothing is added under a longer one. */
function suspend(int $userId, int $days, string $reason, ?int $sessionId): array
{
    $end = row_of('SELECT DATEADD(DAY, CAST(? AS INT), CAST(CAST(GETDATE() AS DATE) AS DATETIME2(0))) AS ends_at', [$days])['ends_at'];
    $longer = count_of(
        "SELECT COUNT(*) FROM dbo.libsys_penalties WHERE user_id = ? AND type = 'SUSPENSION' AND status = 'ACTIVE' AND ends_at >= CAST(? AS DATETIME2(0))",
        [$userId, $end]
    );
    if ($longer > 0) {
        return [];
    }

    db()->prepare(
        "UPDATE dbo.libsys_penalties SET status = 'RESOLVED', resolved_at = GETDATE(), resolution_note = 'Replaced by a longer suspension'
         WHERE user_id = ? AND type = 'SUSPENSION' AND status = 'ACTIVE'"
    )->execute([$userId]);

    return [add_penalty($userId, 'SUSPENSION', $reason, $days, $sessionId)];
}

/** Active strikes that still count. Waived and resolved ones never do. */
function strike_count(int $userId): int
{
    return count_of(
        "SELECT COUNT(*) FROM dbo.libsys_penalties
         WHERE user_id = ? AND type = 'STRIKE' AND status = 'ACTIVE' AND starts_at >= DATEADD(DAY, -CAST(? AS INT), GETDATE())",
        [$userId, setting_int('strike_window_days')]
    );
}

/**
 * Late penalties of a borrowing that closes now: one strike if any book was late or Lost, and a suspension as long as
 * its latest book was late. A Lost book counts as `lost_counts_as_days` late (0 by default: its replacement already
 * stops borrowing, so it gives no suspension of its own).
 */
function settle_late(int $sessionId, int $userId): array
{
    $worst = 0;
    $isLate = $isLost = $worstIsLost = false;

    foreach (rows_of(
        "SELECT l.status, l.returned_at, s.due_at FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         WHERE l.session_id = ? AND l.status IN ('RETURNED','LOST')",
        [$sessionId]
    ) as $loan) {
        if ($loan['status'] === 'LOST') {
            $days = setting_int('lost_counts_as_days');
            $isLate = $isLost = true;
        } else {
            $days = late_days($loan['due_at'], strtotime($loan['returned_at']));
            if ($days <= setting_int('grace_days')) {
                continue;
            }
            $isLate = true;
        }
        if ($days > $worst || ($days === $worst && $loan['status'] === 'LOST')) {
            [$worst, $worstIsLost] = [$days, $loan['status'] === 'LOST'];
        }
    }

    if (!$isLate) {
        return [];
    }

    $days = min($worst, setting_int('max_suspension_days'));
    $reason = $worstIsLost ? "A Lost book counts as $worst days late" : 'Returned ' . $worst . ($worst === 1 ? ' day' : ' days') . ' late';
    $limit = setting_int('strike_limit');
    $messages = [add_penalty($userId, 'STRIKE', ($isLost ? 'A borrowed book became Lost (' : 'Borrowing returned late (') . (strike_count($userId) + 1) . " of $limit)", null, $sessionId)];

    if (strike_count($userId) >= $limit) {
        // Counting starts over after the penalty.
        db()->prepare(
            "UPDATE dbo.libsys_penalties SET status = 'RESOLVED', resolved_at = GETDATE(), resolution_note = 'Counted in the strike suspension'
             WHERE user_id = ? AND type = 'STRIKE' AND status = 'ACTIVE'"
        )->execute([$userId]);

        if (setting_int('strike_suspension_days') >= $days) {
            $days = setting_int('strike_suspension_days');
            $reason = "$limit strikes";
        }
    }

    return $days > 0 ? [...$messages, ...suspend($userId, $days, $reason, $sessionId)] : $messages;
}

/** A lost or unusable book has to be replaced. */
function add_replacement(int $userId, int $sessionId, int $loanId, string $reason, ?int $issuedBy = null): int
{
    return add_penalty($userId, 'REPLACEMENT', $reason, setting_int('replacement_days'), $sessionId, $loanId, $issuedBy, isDeadline: true);
}

/** Missed pickups that still count: one per pickup date, after the latest pause. */
function missed_pickups(int $userId): int
{
    return count_of(
        "SELECT COUNT(DISTINCT l.pickup_by) FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         WHERE s.user_id = ? AND l.status = 'EXPIRED'
           AND l.pickup_by >= DATEADD(DAY, -CAST(? AS INT), CAST(GETDATE() AS DATE))
           AND l.pickup_by > COALESCE((SELECT MAX(CAST(p.starts_at AS DATE)) FROM dbo.libsys_penalties AS p
                                       WHERE p.user_id = s.user_id AND p.type = 'REQUEST_PAUSE'), '2000-01-01')",
        [$userId, setting_int('missed_pickup_window_days')]
    );
}

// ---------------------------------------------------------------------------
// Settling and waiving
// ---------------------------------------------------------------------------

/**
 * Closes a replacement and what came after it (HR referral, cancelled membership). $status is RESOLVED or WAIVED.
 * Returns true if HR must be told that a referral was closed.
 */
function close_replacement(int $loanId, string $status, ?int $by, string $note): bool
{
    db()->prepare(
        "UPDATE dbo.libsys_penalties SET status = ?, resolved_by = ?, resolved_at = GETDATE(), resolution_note = ?
         WHERE loan_id = ? AND type = 'REPLACEMENT' AND status = 'ACTIVE'"
    )->execute([$status, $by, $note, $loanId]);

    $hadReferral = count_of("SELECT COUNT(*) FROM dbo.libsys_penalties WHERE loan_id = ? AND type = 'HR_REFERRAL' AND status = 'ACTIVE'", [$loanId]) > 0;
    db()->prepare(
        "UPDATE dbo.libsys_penalties SET status = 'RESOLVED', resolved_by = ?, resolved_at = GETDATE(), resolution_note = ?
         WHERE loan_id = ? AND type IN ('HR_REFERRAL','MEMBERSHIP_CANCELLED') AND status = 'ACTIVE'"
    )->execute([$by, $note, $loanId]);

    return $hadReferral;
}

/** Tells HR. Call it after the transaction. $what is 'referral' or 'closed'. */
function email_hr(int $loanId, string $what): void
{
    $row = row_of(
        'SELECT u.first_name, u.last_name, e.employee_no, b.title, c.call_no
         FROM dbo.libsys_loans AS l
         JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         JOIN dbo.libsys_users AS u ON u.user_id = s.user_id
         JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         LEFT JOIN dbo.libsys_employees AS e ON e.employee_id = u.employee_id
         WHERE l.loan_id = ?',
        [$loanId]
    );
    $text = $what === 'referral' ? 'did not replace this library book in time' : 'has settled this library book, so the referral is closed';

    send_mail(
        setting('hr_email'),
        $what === 'referral' ? 'Library referral' : 'Library referral closed',
        "{$row['first_name']} {$row['last_name']} ({$row['employee_no']}) $text:\r\n{$row['title']} ({$row['call_no']})",
        'For HR'
    );
}

function list_penalties(string $search, string $status, string $type, int $page): array
{
    $where = '1 = 1';
    $params = [];

    if ($search !== '') {
        $where .= " AND u.first_name + ' ' + u.last_name LIKE ? ESCAPE '\\'";
        $params[] = like_text($search);
    }
    if (in_array($status, ['ACTIVE', 'RESOLVED', 'WAIVED'], true)) {
        $where .= ' AND p.status = ?';
        $params[] = $status;
    }
    if (in_array($type, ['SUSPENSION', 'STRIKE', 'REQUEST_PAUSE', 'REPLACEMENT', 'HR_REFERRAL', 'MEMBERSHIP_CANCELLED'], true)) {
        $where .= ' AND p.type = ?';
        $params[] = $type;
    }

    return page_of(
        "p.penalty_id, p.user_id, p.type, p.status, p.reason, p.starts_at, p.ends_at, p.resolution_note, u.first_name, u.last_name, t.name AS member_type,
         b.title, c.call_no, c.listed_price",
        'dbo.libsys_penalties AS p
         JOIN dbo.libsys_users AS u ON u.user_id = p.user_id
         JOIN dbo.libsys_member_types AS t ON t.member_type_id = u.member_type_id
         LEFT JOIN dbo.libsys_loans AS l ON l.loan_id = p.loan_id
         LEFT JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         LEFT JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE ' . $where,
        sort_order(['member' => 'u.last_name, u.first_name', 'penalty' => 'p.type', 'from' => 'p.starts_at', 'until' => 'p.ends_at', 'status' => 'p.status'], 'p.starts_at DESC, p.penalty_id DESC', 'p.penalty_id DESC'),
        $params,
        $page
    );
}

/** Locks the member, then the penalty, and runs $change on an ACTIVE one that isn't the staff member's own. */
function change_penalty(array $staff, int $penaltyId, callable $change): array
{
    return in_transaction(function () use ($staff, $penaltyId, $change): array {
        $userId = row_of('SELECT user_id FROM dbo.libsys_penalties WHERE penalty_id = ?', [$penaltyId])['user_id'] ?? null;
        if ($userId === null) {
            return ['' => 'This penalty does not exist.'];
        }
        if (is_own_account($staff, $userId)) {
            return ['' => 'This is your own penalty. Another staff member must do it.'];
        }

        row_of('SELECT user_id FROM dbo.libsys_users WITH (UPDLOCK, HOLDLOCK) WHERE user_id = ?', [$userId]);
        $penalty = row_of('SELECT penalty_id, user_id, loan_id, type, status FROM dbo.libsys_penalties WITH (UPDLOCK, HOLDLOCK) WHERE penalty_id = ?', [$penaltyId]);

        return $penalty['status'] === 'ACTIVE' ? $change($penalty) : ['' => 'This penalty is not active anymore.'];
    });
}

/** Admin only. Returns errors by field. */
function waive_penalty(array $staff, int $penaltyId, array $input): array
{
    $reason = clean_text($input['reason'] ?? '');
    if ($reason === '' || mb_strlen($reason) > 500) {
        return ['reason' => 'Enter a reason of at most 500 characters.'];
    }

    $tellHr = null;
    $errors = change_penalty($staff, $penaltyId, function (array $penalty) use ($staff, $reason, &$tellHr): array {
        if ($penalty['type'] === 'REPLACEMENT' && $penalty['loan_id'] !== null) {
            $tellHr = close_replacement($penalty['loan_id'], 'WAIVED', $staff['user_id'], $reason) ? $penalty['loan_id'] : null;
        } else {
            db()->prepare("UPDATE dbo.libsys_penalties SET status = 'WAIVED', resolved_by = ?, resolved_at = GETDATE(), resolution_note = ? WHERE penalty_id = ?")
                ->execute([$staff['user_id'], $reason, $penalty['penalty_id']]);
        }
        audit_log($staff['user_id'], 'WAIVE', 'penalties', $penalty['penalty_id'], ['type' => $penalty['type'], 'status' => 'ACTIVE'], ['status' => 'WAIVED', 'reason' => $reason]);

        return [];
    });

    if ($tellHr !== null) {
        email_hr($tellHr, 'closed');
    }

    return $errors;
}

/** The member brought a replacement book. The new copy is added on the book page. */
function replacement_received(array $staff, int $penaltyId): array
{
    $tellHr = null;
    $errors = change_penalty($staff, $penaltyId, function (array $penalty) use ($staff, &$tellHr): array {
        if ($penalty['type'] !== 'REPLACEMENT' || $penalty['loan_id'] === null) {
            return ['' => 'This is not a replacement.'];
        }

        $tellHr = close_replacement($penalty['loan_id'], 'RESOLVED', $staff['user_id'], 'Replacement received') ? $penalty['loan_id'] : null;
        audit_log($staff['user_id'], 'UPDATE', 'penalties', $penalty['penalty_id'], ['status' => 'ACTIVE'], ['status' => 'RESOLVED', 'reason' => 'Replacement received']);

        return [];
    });

    if ($tellHr !== null) {
        email_hr($tellHr, 'closed');
    }

    return $errors;
}
