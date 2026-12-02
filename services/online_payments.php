<?php
// Paying a membership online (CLAUDE.md 5.11). PayMongo is never called inside a database transaction.

require_once __DIR__ . '/paymongo.php';
require_once __DIR__ . '/payments.php';

const PAYMONGO_DOWN = 'PayMongo did not answer. Nothing was charged by us. Try again later, or pay at the desk.';

/** Can members start an online payment now? */
function can_pay_online(): bool
{
    return setting('online_payments_enabled') === '1' && paymongo_key() !== null;
}

/** The member's unfinished online payment, or null. */
function pending_payment(int $userId): ?array
{
    return row_of(
        "SELECT TOP 1 t.public_id, t.amount, t.created_at, p.name AS plan_name
         FROM dbo.libsys_transactions AS t
         JOIN dbo.libsys_memberships AS m ON m.membership_id = t.membership_id
         JOIN dbo.libsys_membership_plans AS p ON p.plan_id = m.plan_id
         WHERE t.user_id = ? AND t.status = 'PENDING' ORDER BY t.transaction_id DESC",
        [$userId]
    );
}

function find_payment(string $publicId): ?array
{
    return preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $publicId)
        ? row_of('SELECT transaction_id, public_id, user_id, membership_id, amount, method, status, provider_ref, created_at FROM dbo.libsys_transactions WHERE public_id = ?', [$publicId])
        : null;
}

/** Returns ['error' => text] or ['url' => PayMongo's page]. */
function start_online_payment(int $userId, int $planId, string $shownPrice): array
{
    if (!can_pay_online()) {
        return ['error' => 'Online payment is switched off right now. You can pay at the desk.'];
    }

    // 1. Save what is about to be paid.
    $payment = in_transaction(function () use ($userId, $planId, $shownPrice): array {
        $member = load_member('u.user_id', $userId, lock: true);
        $problem = $member === null ? 'This account no longer exists.' : buy_problem($member);
        if ($problem === null && desk_plan($userId) !== null) {
            $problem = 'You chose a plan to pay at the desk. Cancel it first to pay online.';
        }
        $plan = row_of('SELECT plan_id, name, price FROM dbo.libsys_membership_plans WITH (UPDLOCK, HOLDLOCK) WHERE plan_id = ? AND is_active = 1 AND deleted_at IS NULL', [$planId]);
        if ($problem !== null || $plan === null) {
            return ['error' => $problem ?? 'Choose a plan.'];
        }
        if ((float) $plan['price'] !== (float) $shownPrice) {
            return ['error' => 'The price just changed. Open this page again.'];
        }

        $type = is_renewal($userId) ? 'RENEWAL' : 'NEW_MEMBERSHIP';
        $membershipId = row_of("INSERT INTO dbo.libsys_memberships (user_id, plan_id, status) OUTPUT INSERTED.membership_id VALUES (?, ?, 'PENDING')", [$userId, $planId])['membership_id'];
        $row = row_of(
            "INSERT INTO dbo.libsys_transactions (user_id, membership_id, type, amount, method, status)
             OUTPUT INSERTED.transaction_id, INSERTED.public_id VALUES (?, ?, ?, ?, 'ONLINE', 'PENDING')",
            [$userId, $membershipId, $type, $plan['price']]
        );
        audit_log($userId, 'PAYMENT', 'transactions', $row['transaction_id'], null, ['status' => 'PENDING', 'plan' => $plan['name'], 'method' => 'ONLINE']);

        return $row + ['plan' => $plan['name'], 'amount' => $plan['price']];
    });
    if (isset($payment['error'])) {
        return $payment;
    }

    // 2. Ask PayMongo for a page.
    try {
        $result = "pages/payment_result.php?id={$payment['public_id']}";
        $checkout = create_checkout(
            setting('library_name') . ' membership, ' . $payment['plan'],
            (int) round((float) $payment['amount'] * 100),
            $payment['public_id'],
            mail_link($result),
            mail_link("$result&back=1")
        );
    } catch (Throwable $error) {
        error_log('Online payment: ' . $error->getMessage());
        fail_payment($payment['public_id'], 'PayMongo did not answer');

        return ['error' => PAYMONGO_DOWN];
    }

    // 3. Remember it.
    db()->prepare("UPDATE dbo.libsys_transactions SET provider_ref = ? WHERE transaction_id = ? AND status = 'PENDING'")->execute([$checkout['id'], $payment['transaction_id']]);

    return ['url' => $checkout['url']];
}

/**
 * Asks PayMongo and saves the result. Safe to run twice, and at the same time as the nightly job.
 * Returns the status now, plus 'url' while it can still be paid. Throws if PayMongo can't be reached.
 */
function check_payment(array $payment): array
{
    if ($payment['method'] !== 'ONLINE' || $payment['status'] !== 'PENDING') {
        return ['status' => $payment['status']];
    }
    if ($payment['provider_ref'] === null) {
        // The page was never made, so nobody could pay. Give the request that is making it a few minutes.
        if (strtotime($payment['created_at']) < time() - 300) {
            fail_payment($payment['public_id'], 'No checkout page was made');
        }

        return ['status' => find_payment($payment['public_id'])['status']];
    }

    $checkout = get_checkout($payment['provider_ref']);

    if ($checkout === null) {
        return ['status' => 'PENDING', 'unknown' => true];   // PayMongo doesn't know it; only cancelling ends it
    }
    if ($checkout['paid'] !== null) {
        $expected = (int) round((float) $payment['amount'] * 100);
        if ($checkout['paid']['amount'] !== $expected || $checkout['paid']['currency'] !== 'PHP') {
            error_log("Online payment {$payment['transaction_id']}: the amount paid is not the amount asked.");
            throw new RuntimeException('The amount paid is not the amount asked.');
        }
        settle_payment($payment['public_id']);
    } elseif ($checkout['status'] === 'expired') {
        fail_payment($payment['public_id'], 'The checkout page expired');
    }

    $status = find_payment($payment['public_id'])['status'];

    return ['status' => $status, 'url' => $status === 'PENDING' ? $checkout['url'] : null];
}

/**
 * Stops a payment that wasn't finished. PayMongo refuses while one is paid or being processed,
 * so we only call it failed after PayMongo expired the page. Returns the status now.
 */
function cancel_payment(array $payment): string
{
    $result = check_payment($payment);
    if ($result['status'] !== 'PENDING' || $payment['provider_ref'] === null) {
        return $result['status'];
    }

    if (isset($result['unknown'])) {
        fail_payment($payment['public_id'], 'PayMongo does not know this payment');
    } elseif (expire_checkout($payment['provider_ref'])) {
        fail_payment($payment['public_id'], 'Cancelled before paying');
    } else {
        check_payment($payment);   // perhaps it was paid a moment ago
    }

    return find_payment($payment['public_id'])['status'];
}

/** The money arrived: the membership starts. Only a PENDING payment changes, so a second call does nothing. */
function settle_payment(string $publicId): void
{
    $messages = change_payment($publicId, function (array $payment): array {
        $start = membership_start($payment['user_id']);
        $membership = row_of(
            "UPDATE m SET status = 'ACTIVE', starts_at = CAST(? AS DATETIME2(0)), ends_at = DATEADD(MONTH, p.months, CAST(? AS DATETIME2(0)))
             OUTPUT INSERTED.starts_at, INSERTED.ends_at
             FROM dbo.libsys_memberships AS m JOIN dbo.libsys_membership_plans AS p ON p.plan_id = m.plan_id
             WHERE m.membership_id = ? AND m.status = 'PENDING'",
            [$start, $start, $payment['membership_id']]
        ) ?? throw new RuntimeException('The membership of this payment is not waiting.');   // undoes everything
        db()->prepare("UPDATE dbo.libsys_transactions SET status = 'PAID', paid_at = GETDATE() WHERE transaction_id = ?")->execute([$payment['transaction_id']]);
        audit_log(null, 'PAYMENT', 'transactions', $payment['transaction_id'], ['status' => 'PENDING'], ['status' => 'PAID']);

        return [add_notification(
            $payment['user_id'], 'PAYMENT_RECEIPT', 'Payment receipt',
            format_money($payment['amount']) . " paid online\n" . format_date($membership['starts_at']) . ' to ' . format_date($membership['ends_at'])
        )];
    });

    email_notifications($messages);
}

function fail_payment(string $publicId, string $why): void
{
    change_payment($publicId, function (array $payment) use ($why): array {
        db()->prepare("UPDATE dbo.libsys_transactions SET status = 'FAILED' WHERE transaction_id = ?")->execute([$payment['transaction_id']]);
        db()->prepare("UPDATE dbo.libsys_memberships SET status = 'CANCELLED' WHERE membership_id = ? AND status = 'PENDING'")->execute([$payment['membership_id']]);
        audit_log(null, 'PAYMENT', 'transactions', $payment['transaction_id'], ['status' => 'PENDING'], ['status' => 'FAILED', 'reason' => $why]);

        return [];
    });
}

/** Locks the member, then the payment, and runs $change only while it is still PENDING. */
function change_payment(string $publicId, callable $change): array
{
    return in_transaction(function () use ($publicId, $change): array {
        load_member('u.user_id', find_payment($publicId)['user_id'], lock: true);
        $payment = row_of(
            "SELECT transaction_id, user_id, membership_id, amount FROM dbo.libsys_transactions WITH (UPDLOCK, HOLDLOCK)
             WHERE public_id = ? AND status = 'PENDING' AND method = 'ONLINE'",
            [$publicId]
        );

        return $payment === null ? [] : $change($payment);
    });
}

/** Nightly: rechecks every unfinished payment, and stops those that waited too long. */
function recheck_payments(): array
{
    $done = $failed = 0;

    if (paymongo_key() === null) {
        return ['done' => 0, 'failed' => 0];   // not set up
    }

    foreach (rows_of("SELECT public_id, created_at FROM dbo.libsys_transactions WHERE method = 'ONLINE' AND status = 'PENDING'") as $row) {
        try {
            $payment = find_payment($row['public_id']);
            $isOld = strtotime($row['created_at']) < time() - setting_int('payment_pending_hours') * 3600;
            $status = $isOld ? cancel_payment($payment) : check_payment($payment)['status'];
            if ($status !== 'PENDING') {
                $done++;
            }
        } catch (Throwable $error) {
            error_log('Nightly, payment: ' . $error->getMessage());
            $failed++;
        }
    }

    return ['done' => $done, 'failed' => $failed];
}

function my_memberships(int $userId): array
{
    return rows_of(
        "SELECT TOP 20 p.name, m.status, m.starts_at, m.ends_at, t.amount, t.method, t.status AS payment
         FROM dbo.libsys_memberships AS m
         JOIN dbo.libsys_membership_plans AS p ON p.plan_id = m.plan_id
         LEFT JOIN dbo.libsys_transactions AS t ON t.membership_id = m.membership_id
         WHERE m.user_id = ? ORDER BY m.membership_id DESC",
        [$userId]
    );
}
