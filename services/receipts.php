<?php
// The receipts the desk shows and prints: one shape for checkouts, returns and payments (scripts/receipt.js draws them).
// 'lines' stays as plain text: it is what the in-app message and the email say.

require_once __DIR__ . '/card.php';

/** A receipt number people can read out: CO-261203-000042 (kind, day, record id). $on is the day it was made, default today. */
function receipt_number(string $prefix, int $recordId, ?string $on = null): string
{
    return sprintf('%s-%s-%06d', $prefix, date('ymd', $on === null ? time() : strtotime($on)), $recordId);
}

/**
 * $items: [['title' =>, 'call' =>, 'barcode' =>, 'detail' =>, 'amount' => optional], ...]
 * $totals: [[label, value], ...], the last one is shown biggest.
 */
function make_receipt(string $title, array $member, array $staff, string $number, array $items, array $totals, string $note, array $lines): array
{
    return [
        'title' => $title,
        'number' => $number,
        'at' => format_time(date('Y-m-d H:i:s')),
        'name' => "{$member['first_name']} {$member['last_name']}",
        'card' => card_number($member['public_id']),
        'type' => ($member['employee_no'] ?? null) === null ? label_of($member['member_type']) : "Employee {$member['employee_no']}",
        'staff' => "{$staff['first_name']} " . mb_substr((string) ($staff['last_name'] ?? ''), 0, 1) . '.',
        'items' => $items,
        'totals' => $totals,
        'note' => $note,
        'lines' => $lines,
        'library' => setting('library_name'),
        'footer' => trim(setting('opening_hours') . ' · ' . setting('contact_phone'), ' ·'),
    ];
}

/** How many books the member has out now, for the bottom of a receipt. */
function books_out_now(int $userId): int
{
    return (int) row_of(
        "SELECT COUNT(*) AS n FROM dbo.libsys_loans AS l JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id
         WHERE s.user_id = ? AND l.status = 'BORROWED'",
        [$userId]
    )['n'];
}

/**
 * The receipt as plain text, for the in-app message and the email (services/mail_layout.php turns
 * "Name: value" lines into a table, and a line ending in ":" with lines under it into a list).
 */
function receipt_message(array $receipt, string $itemsHeading): string
{
    $items = [];
    foreach ($receipt['items'] as $index => $item) {
        $codes = implode(', ', array_filter([$item['call'], $item['barcode'] === '' ? '' : "barcode {$item['barcode']}"]));
        $items[] = ($index + 1) . ". {$item['title']}" . ($codes === '' ? '' : " ($codes)")
            . ($item['detail'] === '' ? '' : ": {$item['detail']}") . (isset($item['amount']) ? ", {$item['amount']}" : '');
    }
    $facts = ["Receipt no.: {$receipt['number']}", "Date: {$receipt['at']}", "Card no.: {$receipt['card']}", "Served by: {$receipt['staff']}"];
    $totals = array_map(fn(array $pair): string => "{$pair[0]}: {$pair[1]}", $receipt['totals']);

    return implode("\n\n", [implode("\n", $facts), "$itemsHeading:\n" . implode("\n", $items), implode("\n", $totals), $receipt['note']]);
}
