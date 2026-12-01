<?php
// Everything the desk screen does.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/desk.php';

$staff = api_guard('LIBRARIAN', 'SHELF_ASSISTANT');
$action = clean_text($_POST['action'] ?? '');
$text = mb_strtoupper(clean_text($_POST['text'] ?? ''));

/** Errors are 422, so the screen can tell them apart. */
$answer = fn(array $result): never => send_json($result, isset($result['error']) ? 422 : 200);

// A shelf assistant covers pull runs, returns, and checkouts for other staff.
if ($staff['role'] === 'SHELF_ASSISTANT' && !in_array($action, ['card', 'scan_checkout', 'checkout', 'scan_return', 'return', 'scan_hold', 'hold', 'scan_sweep', 'sweep'], true)) {
    fail(403, 'A librarian must do this.');
}

// ---- Who is it? ----
if ($action === 'card') {
    $key = card_key();
    if ($key === null) {
        $answer(['error' => 'The QR key is not set up. Use the ID search.']);
    }
    $publicId = read_card_code($text, time(), $key);
    $member = $publicId === null ? null : load_member('u.public_id', $publicId);
    if ($member === null) {
        $answer(['error' => 'This card is wrong or expired. Ask them to open it again.']);
    }
    serve_member($member);
    $answer(['member' => member_panel($staff, $member)]);
}

if ($action === 'search') {
    $search = clean_text($_POST['search'] ?? '');
    $answer(mb_strlen($search) < 2 ? ['error' => 'Type at least 2 letters.'] : ['found' => search_members($search)]);
}

if ($action === 'open') {
    $publicId = clean_text($_POST['member'] ?? '');
    $member = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $publicId) ? load_member('u.public_id', $publicId) : null;
    if ($member === null || ($_POST['saw_id'] ?? '') !== '1') {
        $answer(['error' => 'Look at their ID first, then tick the box.']);
    }
    serve_member($member);
    audit_log($staff['user_id'], 'ID_CHECK', 'desk', $member['user_id'], null, ['reason' => 'ID shown instead of the QR code']);
    $answer(['member' => member_panel($staff, $member)]);
}

// ---- Returns need no member ----
$copies = sent_copies($_POST['copies'] ?? null);

if ($action === 'scan_return') {
    $answer(scan_for_return($staff, $text, $copies));
}

if ($action === 'scan_hold') {
    $answer(scan_for_hold($text, $copies));
}

if ($action === 'hold') {
    $answer(put_on_hold($staff, $copies));
}

if ($action === 'scan_sweep') {
    $answer(scan_for_sweep($staff, $text, $copies));
}

if ($action === 'sweep') {
    $answer(sweep($staff, $copies));
}

if ($action === 'return') {
    $conditions = [];
    foreach ($copies as $copyId) {
        $conditions[$copyId] = clean_text($_POST["condition_$copyId"] ?? '');
    }
    $answer(check_in($staff, $conditions));
}

// ---- The rest is for the member being served ----
$member = served_member($_POST['member'] ?? null);
if ($member === null) {
    $answer(['error' => 'Scan the member\'s card again.']);
}
$userId = $member['user_id'];

/** Shows the panel again after a change. */
$panel = fn(): array => ['member' => member_panel($staff, load_member('u.user_id', $userId))];

switch ($action) {
    case 'scan_checkout':
        $answer(scan_for_checkout($member, $text, $copies));

    case 'checkout':
        $result = check_out($staff, $userId, $copies);
        $answer(isset($result['error']) ? $result : $result + $panel());

    case 'id_check':
        $error = check_identity($staff, $userId);
        $answer($error === null ? $panel() : ['error' => $error]);

    case 'renew':
        $problem = desk_problem($staff, $member);
        $result = $problem === null ? renew($staff['user_id'], $userId) : ['error' => $problem];
        $answer(isset($result['error']) ? $result : ['note' => "Renewed. Now due {$result['due']}."] + $panel());

    case 'membership':
        $result = sell_membership($staff, $userId, record_id($_POST['plan'] ?? null), clean_text($_POST['price'] ?? ''));
        $answer(isset($result['error']) ? $result : $result + $panel());

    default:
        fail(400, 'Unknown action.');
}
