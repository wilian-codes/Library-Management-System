<?php
/*
 * The mock data was made with dates counted from the day it was seeded. Days later, "due tomorrow" is long past.
 * These functions move the dates of the mock rows forward, so the tests see them as on the first day.
 * Call shift_mock_dates() only inside a transaction that is undone.
 */

/** Just after the seed script ran. Its newest audit row is dated 2 hours before. Null if there is no mock data. */
function seed_moment(PDO $pdo): ?string
{
    return $pdo->query("SELECT DATEADD(MINUTE, 130, MAX(created_at)) FROM dbo.libsys_audit_logs WHERE user_agent = 'Mock data'")->fetchColumn() ?: null;
}

function days_since_seed(PDO $pdo): int
{
    $moment = seed_moment($pdo);

    return $moment === null ? 0 : (int) $pdo->query("SELECT DATEDIFF(DAY, '$moment', GETDATE())")->fetchColumn();
}

/** Moves the mock rows only. Rows made later by people keep their dates. */
function shift_mock_dates(PDO $pdo, int $days): void
{
    $moment = $days === 0 ? null : seed_moment($pdo);
    if ($moment === null) {
        return;
    }
    if (!$pdo->inTransaction()) {
        throw new RuntimeException('Only inside a transaction that is undone.');
    }

    $columns = [
        'borrow_sessions' => ['opened_at', 'first_borrowed_at', 'due_at', 'closed_at'],
        'loans' => ['requested_at', 'ready_at', 'pickup_by', 'borrowed_at', 'returned_at', 'cancelled_at', 'lost_at'],
        'penalties' => ['starts_at', 'ends_at', 'resolved_at'],
        'memberships' => ['starts_at', 'ends_at'],
        'transactions' => ['paid_at', 'voided_at'],
        'shelf_checks' => ['started_at', 'finished_at'],
        'in_library_uses' => ['recorded_at'],
        'notifications' => [],
    ];

    foreach ($columns as $table => $names) {
        // The filter reads created_at before this statement changes it.
        $set = implode(', ', array_map(fn($name) => "$name = DATEADD(DAY, $days, $name)", [...$names, 'created_at']));
        if ($table === 'notifications') {
            // Keys like DUE_SOON:15:2026-12-02 hold a date too.
            $set .= ", dedupe_key = CASE WHEN dedupe_key LIKE '%:[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]'
                THEN LEFT(dedupe_key, LEN(dedupe_key) - 10) + CONVERT(CHAR(10), DATEADD(DAY, $days, CONVERT(DATE, RIGHT(dedupe_key, 10))), 23) ELSE dedupe_key END";
        }
        $pdo->exec("UPDATE dbo.libsys_$table SET $set WHERE created_at < '$moment'");
    }

    $pdo->exec("UPDATE dbo.libsys_book_copies SET missing_since = DATEADD(DAY, $days, missing_since) WHERE missing_since < '$moment'");
}
