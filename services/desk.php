<?php
// What the desk screen shows, and which member is being served.

require_once __DIR__ . '/card.php';
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/floor.php';

/** Remembers who was identified (by QR code or ID), so books can't be checked out to anyone else. */
function serve_member(array $member): void
{
    $_SESSION['desk_member'] = $member['user_id'];
}

/**
 * The member being served. The screen sends the id it shows: if another tab changed the member meanwhile,
 * the two differ and we stop, so books never land on the wrong account.
 */
function served_member(mixed $shownId): ?array
{
    $member = isset($_SESSION['desk_member']) ? load_member('u.user_id', $_SESSION['desk_member']) : null;

    return $member !== null && is_string($shownId) && strcasecmp($member['public_id'], $shownId) === 0 ? $member : null;
}

/** The member panel. */
function member_panel(array $staff, array $member): array
{
    $session = open_session($member['user_id']);
    $problems = borrow_problems($member, []);
    $deskProblem = desk_problem($staff, $member);
    $isLibrarian = $staff['role'] !== 'SHELF_ASSISTANT';

    return [
        'id' => $member['public_id'],
        'name' => "{$member['first_name']} {$member['last_name']}",
        'type' => $member['employee_no'] === null ? label_of($member['member_type']) : "Employee {$member['employee_no']}",
        'limit' => "{$member['max_books']} books",
        'problems' => $deskProblem === null ? $problems : [$deskProblem, ...$problems],
        'books' => array_map(fn(array $loan): array => [
            'text' => "{$loan['title']} ({$loan['call_no']})",
            'status' => $loan['status'] === 'BORROWED' ? 'Due ' . format_date($session['due_at']) : label_of($loan['status']),
        ], counted_loans($member['user_id'])),
        'needs_id_check' => $isLibrarian && $deskProblem === null && $member['member_type'] === 'EMPLOYEE' && $member['identity_verified_at'] === null,
        'can_renew' => $isLibrarian && $deskProblem === null && renew_problem($member) === null,
        'plans' => $isLibrarian && $deskProblem === null && buy_problem($member) === null
            ? array_map(fn(array $plan): array => ['id' => $plan['plan_id'], 'price' => $plan['price'], 'text' => "{$plan['name']}, " . format_money($plan['price'])], active_plans())
            : [],
    ];
}

/** Copy ids sent by the screen, e.g. copies[]=5. */
function sent_copies(mixed $value): array
{
    return is_array($value) ? array_values(array_filter(array_map('record_id', $value))) : [];
}

/** One scan at checkout. Returns ['error'] or ['item']. */
function scan_for_checkout(array $member, string $text, array $basket): array
{
    $copy = find_scanned_copy($text);
    if ($copy === null) {
        return ['error' => 'No book has this barcode or call number.'];
    }
    if (in_array($copy['copy_id'], $basket, true)) {
        return ['error' => 'Already scanned.'];
    }

    $plan = plan_checkout($member, [...$basket, $copy['copy_id']]);

    return $plan['problems']
        ? ['error' => implode(' ', $plan['problems'])]
        : ['item' => ['id' => $copy['copy_id'], 'text' => "{$copy['title']} ({$copy['call_no']})", 'typed' => false]];
}

/** One scan at the hold shelf. Returns ['error'] or ['item']. */
function scan_for_hold(string $text, array $basket): array
{
    $copy = find_scanned_copy($text);
    if ($copy === null) {
        return ['error' => 'No book has this barcode or call number.'];
    }
    if (in_array($copy['copy_id'], $basket, true)) {
        return ['error' => 'Already scanned.'];
    }

    $scan = hold_scan($copy);

    return isset($scan['refuse']) ? ['error' => "{$copy['call_no']}: {$scan['refuse']}"] : ['item' => [
        'id' => $copy['copy_id'],
        'text' => "{$copy['title']} ({$copy['call_no']})",
        'detail' => $scan['to'] === 'HOLD_SHELF' ? 'Requested: hold shelf' : 'Nobody is waiting: Just returned shelf',
        'typed' => false,
    ]];
}

/** One scan in a sweep. Returns ['error'] or ['item']. */
function scan_for_sweep(array $staff, string $text, array $basket): array
{
    $copy = find_scanned_copy($text);
    if ($copy === null) {
        return ['error' => 'No book has this barcode or call number.'];
    }
    if (in_array($copy['copy_id'], $basket, true)) {
        return ['error' => 'Already scanned.'];
    }

    $scan = sweep_scan($staff, $copy);

    return isset($scan['refuse']) ? ['error' => "{$copy['call_no']}: {$scan['refuse']}"] : ['item' => [
        'id' => $copy['copy_id'],
        'text' => "{$copy['title']} ({$copy['call_no']})",
        'detail' => $scan['detail'],
        'typed' => $copy['typed'] && $copy['status'] === 'ON_LOAN',   // a wrong number could return someone else's book
        'question' => $copy['status'] === 'ON_LOAN' ? "Check in {$copy['title']} ({$copy['call_no']}) for {$scan['loan']['first_name']} {$scan['loan']['last_name']}?" : '',
    ]];
}

/** One scan at return. Returns ['error'] or ['item']. */
function scan_for_return(array $staff, string $text, array $basket): array
{
    $copy = find_scanned_copy($text);
    if ($copy === null) {
        return ['error' => 'No book has this barcode or call number.'];
    }
    if (in_array($copy['copy_id'], $basket, true)) {
        return ['error' => 'Already scanned.'];
    }

    $scan = return_scan($staff, $copy);
    if (isset($scan['refuse'])) {
        return ['error' => "{$copy['call_no']}: {$scan['refuse']}"];
    }

    return ['item' => [
        'id' => $copy['copy_id'],
        'text' => "{$copy['title']} ({$copy['call_no']})",
        'borrower' => "{$scan['loan']['first_name']} {$scan['loan']['last_name']}",
        'detail' => "{$scan['loan']['first_name']} {$scan['loan']['last_name']}. " . ucfirst(late_text(late_days($scan['loan']['due_at'], time()))),
        'late' => ucfirst(late_text(late_days($scan['loan']['due_at'], time()))),
        'typed' => $copy['typed'],   // the screen asks for a confirmation
    ]];
}
