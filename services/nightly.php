<?php
/*
 * The nightly steps. Safe to run twice, and after days when the PC was off:
 * each step only picks rows still in the old state, and messages use a dedupe_key.
 */

require_once __DIR__ . '/online_payments.php';
require_once __DIR__ . '/nightly_penalties.php';

/** Runs every step. Returns name => ['done' => int, 'failed' => int]. */
function run_nightly(): array
{
    $steps = [
        'missed pickups' => fn() => each_row(missed_pickup_rows(), expire_pickup(...)),
        'due soon' => fn() => each_row(due_soon_rows(), remind_due_soon(...)),
        'overdue' => fn() => each_row(overdue_rows(), notice_overdue(...)),
        'lost' => fn() => each_row(lost_rows(), lose_books(...)),
        'not replaced' => fn() => each_row(late_replacement_rows(), escalate_replacement(...)),
        'missing copies' => lose_missing_copies(...),
        'payments' => recheck_payments(...),   // before memberships, so a paid one counts
        'memberships ending' => fn() => each_row(ending_rows(), remind_membership(...)),
        'memberships ended' => fn() => each_row(ended_rows(), end_membership(...)),
        'penalties ended' => fn() => each_row(ended_penalty_rows(), end_penalty(...)),
    ];
    $results = [];

    foreach ($steps as $name => $step) {
        // A step that fails must not stop the ones after it.
        try {
            $results[$name] = $step();
        } catch (Throwable $error) {
            error_log("Nightly, $name: $error");
            $results[$name] = ['done' => 0, 'failed' => 1];
        }
    }

    db()->prepare("UPDATE dbo.libsys_settings SET setting_value = ?, updated_at = GETDATE() WHERE setting_key = 'last_job_run_at'")
        ->execute([date('Y-m-d H:i:s')]);

    return $results;
}

/**
 * One transaction per row, with its member locked, so one bad row doesn't undo or stop the others.
 * $work returns the ids of new messages, or null if there was nothing to do anymore.
 * A closure among them is run after the transaction too, e.g. an email to HR.
 */
function each_row(array $rows, callable $work): array
{
    $done = $failed = 0;

    foreach ($rows as $row) {
        try {
            $messages = in_transaction(function () use ($row, $work): ?array {
                return load_member('u.user_id', $row['user_id'], lock: true) === null ? null : $work($row);
            });
            if ($messages !== null) {
                $done++;
                email_notifications(array_filter($messages, 'is_int'));
                foreach (array_filter($messages, fn($message) => $message instanceof Closure) as $later) {
                    $later();
                }
            }
        } catch (Throwable $error) {
            error_log("Nightly: $error");
            $failed++;
        }
    }

    return ['done' => $done, 'failed' => $failed];
}

// ---------------------------------------------------------------------------
// Due soon and overdue
// ---------------------------------------------------------------------------

/** Open borrowings with a book out that are due from today until the reminder day. */
function due_soon_rows(): array
{
    return rows_of(
        "SELECT s.session_id, s.user_id FROM dbo.libsys_borrow_sessions AS s
         WHERE s.status = 'OPEN' AND s.due_at >= GETDATE()
           AND s.due_at < DATEADD(DAY, CAST(? AS INT) + 1, CAST(CAST(GETDATE() AS DATE) AS DATETIME2(0)))
           AND EXISTS (SELECT 1 FROM dbo.libsys_loans AS l WHERE l.session_id = s.session_id AND l.status = 'BORROWED')",
        [setting_int('due_reminder_days')]
    );
}

function overdue_rows(): array
{
    return rows_of(
        "SELECT s.session_id, s.user_id FROM dbo.libsys_borrow_sessions AS s
         WHERE s.status = 'OPEN' AND s.due_at < GETDATE()
           AND EXISTS (SELECT 1 FROM dbo.libsys_loans AS l WHERE l.session_id = s.session_id AND l.status = 'BORROWED')"
    );
}

/** The borrowing again, now that its member is locked. Null if it was returned or closed meanwhile. */
function borrowing_now(array $row): ?array
{
    $session = open_session($row['user_id']);
    $books = array_filter(counted_loans($row['user_id']), fn($loan) => $loan['status'] === 'BORROWED');

    if ($session === null || $session['session_id'] !== $row['session_id'] || !$books) {
        return null;
    }

    return $session + [
        'date' => substr($session['due_at'], 0, 10),
        'list' => implode("\n", array_map(fn($loan) => "{$loan['title']} ({$loan['call_no']})", $books)),
    ];
}

function remind_due_soon(array $row): ?array
{
    $now = borrowing_now($row);
    if ($now === null || $now['is_past_due']) {
        return null;
    }

    $canRenew = renew_problem(load_member('u.user_id', $row['user_id'])) === null;
    $id = add_notification_once(
        $row['user_id'], 'DUE_SOON', 'Due soon',
        'Due ' . format_date($now['due_at']) . ":\n{$now['list']}" . ($canRenew ? "\n\nYou can renew them once, online." : ''),
        "DUE_SOON:{$now['session_id']}:{$now['date']}"
    );

    return $id === null ? null : [$id];
}

/** One notice per due date. Waiting requests are cancelled, because an overdue member can't pick them up (CLAUDE.md 5.2). */
function notice_overdue(array $row): ?array
{
    $now = borrowing_now($row);
    if ($now === null || !$now['is_past_due']) {
        return null;
    }

    $messages = cancel_waiting($row['user_id'], null, 'A book is overdue, so your request was cancelled.');
    $id = add_notification_once(
        $row['user_id'], 'OVERDUE', 'Overdue',
        'These were due ' . format_date($now['due_at']) . ". Please return them at the desk:\n{$now['list']}",
        "OVERDUE:{$now['session_id']}:{$now['date']}"
    );
    if ($id !== null) {
        $messages[] = $id;
    }

    return $messages ?: null;
}

// ---------------------------------------------------------------------------
// Memberships
// ---------------------------------------------------------------------------

/** Memberships that end soon, with no other paid one after them. */
function ending_rows(): array
{
    return rows_of(
        "SELECT m.membership_id, m.user_id FROM dbo.libsys_memberships AS m
         WHERE m.status = 'ACTIVE' AND m.ends_at > GETDATE()
           AND m.ends_at < DATEADD(DAY, CAST(? AS INT) + 1, CAST(CAST(GETDATE() AS DATE) AS DATETIME2(0)))
           AND NOT EXISTS (SELECT 1 FROM dbo.libsys_memberships AS n
                           WHERE n.user_id = m.user_id AND n.status = 'ACTIVE' AND n.ends_at > m.ends_at)",
        [setting_int('membership_reminder_days')]
    );
}

function remind_membership(array $row): ?array
{
    // Sold or voided meanwhile?
    if (!in_array($row['membership_id'], array_column(ending_rows(), 'membership_id'), true)) {
        return null;
    }

    $end = row_of('SELECT ends_at FROM dbo.libsys_memberships WHERE membership_id = ?', [$row['membership_id']])['ends_at'];
    $id = add_notification_once(
        $row['user_id'], 'MEMBERSHIP_ENDING', 'Membership ending',
        'Your membership ends ' . format_date($end) . '. Renew it at the desk to keep borrowing.',
        "MEMBERSHIP_ENDING:{$row['membership_id']}:" . substr($end, 0, 10)
    );

    return $id === null ? null : [$id];
}

function ended_rows(): array
{
    return rows_of("SELECT membership_id, user_id FROM dbo.libsys_memberships WHERE status = 'ACTIVE' AND ends_at <= GETDATE() ORDER BY ends_at");
}

/** Books already out stay due on their date. Waiting requests go, unless another paid membership is running. */
function end_membership(array $row): ?array
{
    $update = db()->prepare("UPDATE dbo.libsys_memberships SET status = 'EXPIRED' WHERE membership_id = ? AND status = 'ACTIVE' AND ends_at <= GETDATE()");
    $update->execute([$row['membership_id']]);
    if ($update->rowCount() !== 1) {
        return null;
    }

    audit_log(null, 'EXPIRE', 'memberships', $row['membership_id'], ['status' => 'ACTIVE'], ['status' => 'EXPIRED']);

    return has_active_membership($row['user_id'])
        ? []
        : cancel_waiting($row['user_id'], null, 'Your membership ended. Renew to request again.');
}
