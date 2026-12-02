<?php
// Everything the desk screen does.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/desk.php';
require_once __DIR__ . '/../services/penalties.php';

$staff = api_guard('LIBRARIAN', 'SHELF_ASSISTANT');
$action = clean_text($_POST['action'] ?? '');
$text = mb_strtoupper(clean_text($_POST['text'] ?? ''));

/** Errors are 422, so the screen can tell them apart. */
$answer = fn(array $result): never => send_json($result, isset($result['error']) ? 422 : 200);

// A shelf assistant covers returns and sweeps, and checkouts for other staff.
if ($staff['role'] === 'SHELF_ASSISTANT' && !in_array($action, ['card', 'open', 'scan_checkout', 'checkout', 'scan_return', 'return', 'scan_sweep', 'sweep'], true)) {
    fail(403, 'A librarian must do this.');
}

// ---- Who is it? ----
// A card number (typed or scanned) only finds the person. They are served once the desk has seen their ID ('open').
if ($action === 'card') {
    $publicId = find_card($text);
    $member = $publicId === null ? null : load_member('u.public_id', $publicId);
    if ($member === null) {
        $answer(['error' => 'No member has this card number. Check it, or search by name.']);
    }
    $answer(['person' => id_to_check($member)]);
}

if ($action === 'search') {
    $search = clean_text($_POST['search'] ?? '');
    $answer(mb_strlen($search) < 2 ? ['error' => 'Type at least 2 letters.'] : ['found' => array_map('id_to_check', search_members($search))]);
}

if ($action === 'open') {
    $publicId = clean_text($_POST['member'] ?? '');
    $member = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $publicId) ? load_member('u.public_id', $publicId) : null;
    if ($member === null || ($_POST['saw_id'] ?? '') !== '1') {
        $answer(['error' => 'Look at their ID first.']);
    }
    serve_member($member);
    audit_log($staff['user_id'], 'ID_CHECK', 'desk', $member['user_id'], null, ['reason' => 'ID shown at the desk']);
    // The company ID was just compared with the employee list, so the first-borrowing check is done too.
    if ($member['member_type'] === 'EMPLOYEE' && $member['identity_verified_at'] === null && !is_own_account($staff, $member['user_id'])) {
        check_identity($staff, $member['user_id']);
        $member = load_member('u.user_id', $member['user_id']);
    }
    $answer(['member' => ($_POST['for'] ?? '') === 'payment' ? payment_panel($staff, $member) : member_panel($staff, $member)]);
}

// ---- Returns need no member ----
$copies = sent_copies($_POST['copies'] ?? null);

if ($action === 'scan_return') {
    $answer(scan_for_return($staff, $text, $copies));
}

if ($action === 'scan_sweep') {
    $answer(scan_for_sweep($staff, $text, $copies));
}

if ($action === 'sweep') {
    $answer(sweep($staff, $copies));
}

if ($action === 'return') {
    // Books that were out are checked in. The rest (found[]) were read inside or turned up, and are swept.
    $found = sent_copies($_POST['found'] ?? null);
    $loans = array_values(array_diff($copies, $found));
    $receipts = [];

    if ($loans) {
        $conditions = [];
        foreach ($loans as $copyId) {
            $conditions[$copyId] = clean_text($_POST["condition_$copyId"] ?? '');
        }
        $result = check_in($staff, $conditions);
        if (isset($result['error'])) {
            $answer($result);
        }
        $receipts = $result['receipts'] ?? [];
    }
    if ($found) {
        $result = sweep($staff, $found);
        if (isset($result['error'])) {
            $answer(['error' => ($loans ? 'The returns are saved, but these were not: ' : '') . $result['error'], 'receipts' => $receipts]);
        }
        $receipts = [...$receipts, ...($result['receipts'] ?? [])];
    }
    $answer($receipts ? ['receipts' => $receipts] : ['error' => 'Scan a book first.']);
}

// ---- The rest is for the member being served ----
$member = served_member($_POST['member'] ?? null);
if ($member === null) {
    $answer(['error' => 'Scan the member\'s card again.']);
}
$userId = $member['user_id'];

/** Shows the panel again after a change: the payment panel for the Transactions page, the member panel for the desk. */
$panel = fn(): array => ['member' => ($_POST['for'] ?? '') === 'payment'
    ? payment_panel($staff, load_member('u.user_id', $userId))
    : member_panel($staff, load_member('u.user_id', $userId))];

switch ($action) {
    case 'scan_checkout':
        $answer(scan_for_checkout($member, $text, $copies));

    case 'checkout':
        $result = check_out($staff, $userId, $copies);
        $answer(isset($result['error']) ? $result : $result + $panel());

    case 'renew':
        $problem = desk_problem($staff, $member);
        $result = $problem === null ? renew($staff['user_id'], $userId) : ['error' => $problem];
        $answer(isset($result['error']) ? $result : ['note' => "Renewed. Now due {$result['due']}."] + $panel());

    case 'membership':
        $result = sell_membership($staff, $userId, record_id($_POST['plan'] ?? null), clean_text($_POST['price'] ?? ''));
        $answer(isset($result['error']) ? $result : $result + $panel());

    case 'replaced':
    case 'paid':
        // Only a penalty of the member being served, so a stale screen can't settle someone else's.
        $penaltyId = record_id($_POST['penalty'] ?? null);
        if (!in_array($penaltyId, array_column(member_penalties($userId), 'penalty_id'), true)) {
            $answer(['error' => 'This penalty is not active anymore.']);
        }
        $errors = $action === 'replaced' ? replacement_received($staff, $penaltyId) : pay_lost_book($staff, $penaltyId, clean_text($_POST['price'] ?? ''));
        $answer($errors ? ['error' => implode(' ', $errors)] : ['note' => $action === 'replaced' ? 'Replacement received. Add the new copy on the book page.' : 'Paid. The receipt was sent.'] + $panel());

    default:
        fail(400, 'Unknown action.');
}
