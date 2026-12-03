<?php
// Cash memberships and voids. Online payments come in phase 4.

require_once __DIR__ . '/borrowing.php';

const PAYMENT_STATUSES = ['PAID', 'PENDING', 'FAILED', 'VOIDED'];
const PAYMENT_METHODS = ['CASH', 'ONLINE'];

/** Plans that can be bought now: id, name, months, price. */
function active_plans(): array
{
    return rows_of('SELECT plan_id, name, months, price FROM dbo.libsys_membership_plans WHERE is_active = 1 AND deleted_at IS NULL ORDER BY months');
}

/** Why this member can't buy a membership, or null. */
function buy_problem(array $member): ?string
{
    if (!$member['needs_membership']) {
        return 'This member does not need a membership.';
    }
    if ($member['status'] !== 'ACTIVE') {
        return 'The account is not active.';
    }

    // Nobody can lose a book, have the membership cancelled, and simply buy a new one.
    $types = array_column(rows_of(
        "SELECT type FROM dbo.libsys_penalties WHERE user_id = ? AND status = 'ACTIVE' AND type IN ('MEMBERSHIP_CANCELLED','REPLACEMENT')",
        [$member['user_id']]
    ), 'type');
    if (count(array_unique($types)) === 2) {
        return 'They must settle the lost book first.';
    }

    // A running membership is renewed only in its last days, so nobody pays far ahead by mistake.
    $paidUntil = membership_paid_until($member['user_id']);
    $renewFrom = $paidUntil === null ? null : strtotime($paidUntil) - setting_int('membership_renew_days') * 86400;
    if ($renewFrom !== null && time() < $renewFrom) {
        return 'The membership runs until ' . format_date($paidUntil) . '. Renewing opens on ' . format_date(date('Y-m-d', $renewFrom)) . '.';
    }

    return count_of("SELECT COUNT(*) FROM dbo.libsys_transactions WHERE user_id = ? AND status = 'PENDING'", [$member['user_id']]) > 0
        ? 'They have an online payment that is not finished.' : null;
}

/** When the last paid membership ends, if one is running (a waiting renewal included). */
function membership_paid_until(int $userId): ?string
{
    return row_of("SELECT MAX(ends_at) AS ends_at FROM dbo.libsys_memberships WHERE user_id = ? AND status = 'ACTIVE' AND ends_at > GETDATE()", [$userId])['ends_at'];
}

/**
 * Renewing early: the new period starts when the last one ends. Otherwise it starts now.
 * One second earlier, because the column rounds up and it must already be running.
 */
function membership_start(int $userId): string
{
    return row_of(
        "SELECT COALESCE(MAX(ends_at), CAST(DATEADD(SECOND, -1, GETDATE()) AS DATETIME2(0))) AS start
         FROM dbo.libsys_memberships WHERE user_id = ? AND status = 'ACTIVE' AND ends_at > GETDATE()",
        [$userId]
    )['start'];
}

function is_renewal(int $userId): bool
{
    return count_of("SELECT COUNT(*) FROM dbo.libsys_memberships WHERE user_id = ? AND status IN ('ACTIVE','EXPIRED')", [$userId]) > 0;
}

/** $shownPrice is what the librarian saw, so a price that changed meanwhile isn't charged by surprise. */
function sell_membership(array $staff, int $userId, int $planId, string $shownPrice): array
{
    $result = in_transaction(function () use ($staff, $userId, $planId, $shownPrice): array {
        $member = load_member('u.user_id', $userId, lock: true);
        if ($member === null) {
            return ['error' => 'This account no longer exists.'];
        }

        $problem = is_own_account($staff, $userId) ? 'This is your own account. Another staff member must do it.' : buy_problem($member);
        $plan = row_of('SELECT plan_id, name, months, price FROM dbo.libsys_membership_plans WITH (UPDLOCK, HOLDLOCK) WHERE plan_id = ? AND is_active = 1 AND deleted_at IS NULL', [$planId]);
        if ($problem !== null || $plan === null) {
            return ['error' => $problem ?? 'Choose a plan.'];
        }
        if ((float) $plan['price'] !== (float) $shownPrice) {
            return ['error' => 'The price just changed. Scan the card again to see it.'];
        }

        $start = membership_start($userId);
        $isRenewal = is_renewal($userId);
        $chosen = desk_plan($userId);

        if ($chosen !== null && $chosen['plan_id'] === $planId) {
            // They chose this plan online: that waiting membership starts now.
            $membership = row_of(
                "UPDATE dbo.libsys_memberships SET status = 'ACTIVE', starts_at = CAST(? AS DATETIME2(0)), ends_at = DATEADD(MONTH, CAST(? AS INT), CAST(? AS DATETIME2(0)))
                 OUTPUT INSERTED.membership_id, INSERTED.starts_at, INSERTED.ends_at
                 WHERE membership_id = ? AND status = 'PENDING'",
                [$start, $plan['months'], $start, $chosen['membership_id']]
            );
        } else {
            if ($chosen !== null) {
                // They paid for another plan than the one they chose: that choice is dropped.
                db()->prepare("UPDATE dbo.libsys_memberships SET status = 'CANCELLED' WHERE membership_id = ? AND status = 'PENDING'")->execute([$chosen['membership_id']]);
            }
            $membership = row_of(
                "INSERT INTO dbo.libsys_memberships (user_id, plan_id, starts_at, ends_at, status)
                 OUTPUT INSERTED.membership_id, INSERTED.starts_at, INSERTED.ends_at
                 VALUES (?, ?, CAST(? AS DATETIME2(0)), DATEADD(MONTH, CAST(? AS INT), CAST(? AS DATETIME2(0))), 'ACTIVE')",
                [$userId, $planId, $start, $plan['months'], $start]
            );
        }
        $paymentId = row_of(
            "INSERT INTO dbo.libsys_transactions (user_id, membership_id, type, amount, method, status, paid_at, recorded_by)
             OUTPUT INSERTED.transaction_id VALUES (?, ?, ?, ?, 'CASH', 'PAID', GETDATE(), ?)",
            [$userId, $membership['membership_id'], $isRenewal ? 'RENEWAL' : 'NEW_MEMBERSHIP', $plan['price'], $staff['user_id']]
        )['transaction_id'];
        audit_log($staff['user_id'], 'PAYMENT', 'transactions', $paymentId, null, ['plan' => $plan['name'], 'amount' => $plan['price'], 'method' => 'CASH']);

        $period = format_date($membership['starts_at']) . ' to ' . format_date($membership['ends_at']);
        $lines = ["{$plan['name']}: " . format_money($plan['price']) . ' in cash', $period];
        $receipt = make_receipt(
            'Payment receipt', $member, $staff, receipt_number('OR', (int) $paymentId),
            [['title' => ($isRenewal ? 'Membership renewal, ' : 'Membership, ') . $plan['name'], 'call' => '', 'barcode' => '', 'detail' => $period, 'amount' => format_money($plan['price'])]],
            [['Method', 'Cash'], ['Amount paid', format_money($plan['price'])]],
            'Thank you. You can borrow from today until the membership ends.',
            $lines
        );
        $message = add_notification($userId, 'PAYMENT_RECEIPT', 'Payment receipt', receipt_message($receipt, 'What you paid for'));

        return ['receipt' => $receipt, 'messages' => [$message]];
    });

    email_notifications($result['messages'] ?? []);
    unset($result['messages']);

    return $result;
}

/** An outsider pays a lost book's listed price in cash instead of replacing it. Returns errors by field. */
function pay_lost_book(array $staff, int $penaltyId, string $shownPrice): array
{
    $messages = [];
    $errors = change_penalty($staff, $penaltyId, function (array $penalty) use ($staff, $shownPrice, &$messages): array {
        $member = load_member('u.user_id', $penalty['user_id']);
        $price = row_of('SELECT c.listed_price, c.call_no FROM dbo.libsys_loans AS l JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id WHERE l.loan_id = ?', [$penalty['loan_id']]);

        if ($penalty['type'] !== 'REPLACEMENT' || $member === null || $member['member_type'] !== 'OUTSIDER' || setting('allow_lost_book_payment') !== '1') {
            return ['' => 'This book cannot be paid for. It has to be replaced.'];
        }
        if ($price === null || (float) $price['listed_price'] <= 0) {
            return ['' => 'This copy has no listed price. Set it on the copy page first.'];
        }
        if ((float) $price['listed_price'] !== (float) $shownPrice) {
            return ['' => 'The price just changed. Open this page again.'];
        }

        $paymentId = row_of(
            "INSERT INTO dbo.libsys_transactions (user_id, loan_id, type, amount, method, status, paid_at, recorded_by)
             OUTPUT INSERTED.transaction_id VALUES (?, ?, 'LOST_BOOK', ?, 'CASH', 'PAID', GETDATE(), ?)",
            [$penalty['user_id'], $penalty['loan_id'], $price['listed_price'], $staff['user_id']]
        )['transaction_id'];
        audit_log($staff['user_id'], 'PAYMENT', 'transactions', $paymentId, null, ['type' => 'LOST_BOOK', 'amount' => $price['listed_price'], 'method' => 'CASH']);
        close_replacement($penalty['loan_id'], 'RESOLVED', $staff['user_id'], 'Paid the listed price');
        $messages[] = add_notification($penalty['user_id'], 'PAYMENT_RECEIPT', 'Payment receipt', "Lost book {$price['call_no']}: " . format_money($price['listed_price']) . ' in cash');

        return [];
    });

    email_notifications($messages);

    return $errors;
}

// ---------------------------------------------------------------------------
// Transactions
// ---------------------------------------------------------------------------

function list_payments(string $search, string $status, string $method, int $page): array
{
    $where = '1 = 1';
    $params = [];

    if ($search !== '') {
        $where .= " AND u.first_name + ' ' + u.last_name LIKE ? ESCAPE '\\'";
        $params[] = like_text($search);
    }
    if (in_array($status, PAYMENT_STATUSES, true)) {
        $where .= ' AND t.status = ?';
        $params[] = $status;
    }
    if (in_array($method, PAYMENT_METHODS, true)) {
        $where .= ' AND t.method = ?';
        $params[] = $method;
    }

    return page_of(
        't.transaction_id, t.public_id, t.type, t.amount, t.method, t.status, t.created_at, t.paid_at, t.voided_at, t.void_reason, t.user_id, t.recorded_by,
         u.first_name, u.last_name, u.public_id AS member_public_id, mt.name AS member_type, e.employee_no,
         r.first_name AS recorder, r.last_name AS recorder_last, v.first_name AS voider, v.last_name AS voider_last,
         p.name AS plan_name, m.starts_at, m.ends_at, m.status AS membership_status, c.call_no, b.title AS book_title',
        "dbo.libsys_transactions AS t
         JOIN dbo.libsys_users AS u ON u.user_id = t.user_id
         JOIN dbo.libsys_member_types AS mt ON mt.member_type_id = u.member_type_id
         LEFT JOIN dbo.libsys_employees AS e ON e.employee_id = u.employee_id
         LEFT JOIN dbo.libsys_users AS r ON r.user_id = t.recorded_by
         LEFT JOIN dbo.libsys_users AS v ON v.user_id = t.voided_by
         LEFT JOIN dbo.libsys_memberships AS m ON m.membership_id = t.membership_id
         LEFT JOIN dbo.libsys_membership_plans AS p ON p.plan_id = m.plan_id
         LEFT JOIN dbo.libsys_loans AS l ON l.loan_id = t.loan_id
         LEFT JOIN dbo.libsys_book_copies AS c ON c.copy_id = l.copy_id
         LEFT JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE $where",
        sort_order(['date' => 't.created_at', 'member' => 'u.last_name, u.first_name', 'for' => 't.type', 'method' => 't.method', 'amount' => 't.amount', 'status' => 't.status'], 't.created_at DESC, t.transaction_id DESC', 't.transaction_id DESC'),
        $params,
        $page
    );
}

/** Why this staff member can't void this payment, or null. Needs status, method, recorded_by and user_id. */
function void_problem(array $staff, array $payment): ?string
{
    return match (true) {
        $payment['method'] !== 'CASH' || $payment['status'] !== 'PAID' => 'Only paid cash entries can be voided.',
        $payment['recorded_by'] === $staff['user_id'] => 'You recorded this one. Another staff member must void it.',
        is_own_account($staff, $payment['user_id']) => 'This is your own payment. Another staff member must void it.',
        default => null,
    };
}

/** Voids a wrong cash entry and undoes what it paid for. Returns errors by field. */
function void_payment(array $staff, string $publicId, array $input): array
{
    $reason = clean_text($input['reason'] ?? '');
    if ($reason === '' || mb_strlen($reason) > 300) {
        return ['reason' => 'Enter a reason of at most 300 characters.'];
    }
    if (!preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $publicId)) {
        return ['' => 'This payment does not exist.'];
    }

    $messages = [];
    $errors = in_transaction(function () use ($staff, $publicId, $reason, &$messages): array {
        // Lock the member before the payment, like everywhere else.
        $userId = row_of('SELECT user_id FROM dbo.libsys_transactions WHERE public_id = ?', [$publicId])['user_id'] ?? null;
        if ($userId === null) {
            return ['' => 'This payment does not exist.'];
        }
        db()->prepare('SELECT user_id FROM dbo.libsys_users WITH (UPDLOCK, HOLDLOCK) WHERE user_id = ?')->execute([$userId]);

        $payment = row_of(
            'SELECT transaction_id, user_id, membership_id, loan_id, method, status, recorded_by FROM dbo.libsys_transactions WITH (UPDLOCK, HOLDLOCK) WHERE public_id = ?',
            [$publicId]
        );
        $problem = void_problem($staff, $payment);
        if ($problem !== null) {
            return ['' => $problem];
        }

        db()->prepare("UPDATE dbo.libsys_transactions SET status = 'VOIDED', void_reason = ?, voided_by = ?, voided_at = GETDATE() WHERE transaction_id = ?")
            ->execute([$reason, $staff['user_id'], $payment['transaction_id']]);

        if ($payment['membership_id'] !== null) {
            db()->prepare("UPDATE dbo.libsys_memberships SET status = 'CANCELLED' WHERE membership_id = ?")->execute([$payment['membership_id']]);
            if (!has_active_membership($userId)) {
                $messages = cancel_waiting($userId, $staff['user_id'], 'Your membership payment was voided.');
            }
        }
        if ($payment['loan_id'] !== null) {
            // The lost book isn't paid for after all.
            db()->prepare(
                "UPDATE dbo.libsys_penalties SET status = 'ACTIVE', resolved_by = NULL, resolved_at = NULL, resolution_note = NULL
                 WHERE loan_id = ? AND type = 'REPLACEMENT' AND status = 'RESOLVED'"
            )->execute([$payment['loan_id']]);
            $messages = cancel_if_blocked($userId);
        }

        audit_log($staff['user_id'], 'VOID', 'transactions', $payment['transaction_id'], ['status' => 'PAID'], ['status' => 'VOIDED', 'reason' => $reason]);

        return [];
    });

    email_notifications($messages);

    return $errors;
}

// ---------------------------------------------------------------------------
// Choosing a plan online and paying at the desk (while there is no online payment)
// ---------------------------------------------------------------------------

/**
 * The plan the member chose to pay at the desk: a PENDING membership with no payment yet. Null if none.
 * (An online payment always has its transaction, so the two never mix.)
 */
function desk_plan(int $userId): ?array
{
    return row_of(
        "SELECT TOP 1 m.membership_id, m.created_at, p.plan_id, p.name, p.months, p.price
         FROM dbo.libsys_memberships AS m
         JOIN dbo.libsys_membership_plans AS p ON p.plan_id = m.plan_id
         WHERE m.user_id = ? AND m.status = 'PENDING'
           AND NOT EXISTS (SELECT 1 FROM dbo.libsys_transactions AS t WHERE t.membership_id = m.membership_id)
         ORDER BY m.membership_id DESC",
        [$userId]
    );
}

/** The member picks a plan to pay in cash at the desk. Nothing is paid yet. Returns errors. */
function choose_plan(int $userId, int $planId, string $shownPrice): array
{
    return in_transaction(function () use ($userId, $planId, $shownPrice): array {
        $member = load_member('u.user_id', $userId, lock: true);
        $problem = $member === null ? 'This account no longer exists.' : buy_problem($member);
        if ($problem === null && desk_plan($userId) !== null) {
            $problem = 'You already chose a plan. Pay it at the desk, or cancel it first.';
        }
        $plan = row_of('SELECT plan_id, name, price FROM dbo.libsys_membership_plans WHERE plan_id = ? AND is_active = 1 AND deleted_at IS NULL', [$planId]);
        if ($problem !== null || $plan === null) {
            return ['' => $problem ?? 'Choose a plan.'];
        }
        if ((float) $plan['price'] !== (float) $shownPrice) {
            return ['' => 'The price just changed. Open this page again.'];
        }

        $id = row_of("INSERT INTO dbo.libsys_memberships (user_id, plan_id, status) OUTPUT INSERTED.membership_id VALUES (?, ?, 'PENDING')", [$userId, $planId])['membership_id'];
        audit_log($userId, 'CREATE', 'memberships', $id, null, ['plan' => $plan['name'], 'status' => 'PENDING', 'pay' => 'at the desk']);

        return [];
    });
}

/** The member drops the plan they chose. Returns errors. */
function cancel_desk_plan(int $userId): array
{
    return in_transaction(function () use ($userId): array {
        load_member('u.user_id', $userId, lock: true);
        $chosen = desk_plan($userId);
        if ($chosen === null) {
            return ['' => 'There is no plan waiting for payment.'];
        }

        db()->prepare("UPDATE dbo.libsys_memberships SET status = 'CANCELLED' WHERE membership_id = ? AND status = 'PENDING'")->execute([$chosen['membership_id']]);
        audit_log($userId, 'CANCEL', 'memberships', $chosen['membership_id'], ['status' => 'PENDING'], ['status' => 'CANCELLED']);

        return [];
    });
}
/** What a payment was for, in words: "Membership, 1 year" or "Lost book: Bread (BAKE 3)". $row is a row of list_payments(). */
function payment_for(array $row): string
{
    if ($row['plan_name'] !== null) {
        return ($row['type'] === 'RENEWAL' ? 'Membership renewal, ' : 'Membership, ') . $row['plan_name'];
    }
    return $row['book_title'] === null ? label_of($row['type']) : "Lost book: {$row['book_title']} ({$row['call_no']})";
}

/** A paid payment's receipt again, to print from the Transactions page. $row is a row of list_payments(). */
function payment_receipt(array $row): array
{
    $paidAt = $row['paid_at'] ?? $row['created_at'];
    $amount = format_money($row['amount']);

    return [
        'title' => 'Payment receipt (copy)',
        'number' => receipt_number('OR', (int) $row['transaction_id'], $paidAt),
        'at' => format_time($paidAt),
        'name' => "{$row['first_name']} {$row['last_name']}",
        'card' => card_number($row['member_public_id']),
        'type' => $row['employee_no'] === null ? label_of($row['member_type']) : "Employee {$row['employee_no']}",
        'staff' => $row['recorder'] === null ? 'Paid online' : "{$row['recorder']} " . mb_substr((string) $row['recorder_last'], 0, 1) . '.',
        'items' => [[
            'title' => payment_for($row), 'call' => '', 'barcode' => '',
            'detail' => $row['starts_at'] === null ? '' : format_date($row['starts_at']) . ' to ' . format_date($row['ends_at']),
            'amount' => $amount,
        ]],
        'totals' => [['Method', label_of($row['method'])], ['Amount paid', $amount]],
        'note' => 'A copy of the receipt given when it was paid.',
        'lines' => [],
        'library' => setting('library_name'),
        'footer' => trim(setting('opening_hours') . ' · ' . setting('contact_phone'), ' ·'),
    ];
}
