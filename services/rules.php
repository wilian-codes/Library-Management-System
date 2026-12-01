<?php
// Rule checks shared by several modules.

/** Staff can't do staff actions on their own account (CLAUDE.md 5.9). */
function is_own_account(array $staff, int $memberId): bool
{
    return $staff['user_id'] === $memberId;
}

/** Why this account can't be closed, or null. Run it inside a transaction that locked the user's row. */
function closing_problem(int $userId): ?string
{
    if (count_of("SELECT COUNT(*) FROM dbo.libsys_borrow_sessions WHERE user_id = ? AND status = 'OPEN'", [$userId]) > 0) {
        return 'This account has an open borrowing.';
    }

    // A membership cancellation is only a record: the unsettled replacement behind it is what counts.
    $penalties = count_of(
        "SELECT COUNT(*) FROM dbo.libsys_penalties
         WHERE user_id = ? AND status = 'ACTIVE'
           AND (type IN ('REPLACEMENT','HR_REFERRAL')
                OR (type IN ('SUSPENSION','REQUEST_PAUSE') AND ends_at > GETDATE())
                OR (type = 'STRIKE' AND created_at >= DATEADD(DAY, -CAST(? AS INT), GETDATE())))",
        [$userId, setting_int('strike_window_days')]
    );

    return $penalties > 0 ? 'This account has an active penalty.' : null;
}
