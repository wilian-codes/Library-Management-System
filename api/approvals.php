<?php
// Staff approve a request (the book was found and goes to the hold shelf) or decline it (not found).
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/requests.php';

$staff = api_guard('LIBRARIAN', 'SHELF_ASSISTANT');
$loanId = record_id($_POST['loan'] ?? null);

$action = $_POST['action'] ?? '';
$result = match ($action) {
    'approve' => approve_request($staff, $loanId),
    'decline' => request_not_found($staff, $loanId, tryOther: false),
    // Books nobody is waiting for: one (copy=5) or the whole list (copies[]).
    'clear' => clear_hold_shelf($staff, sent_copies($_POST['copies'] ?? [$_POST['copy'] ?? null])),
    default => fail(400, 'Unknown action.'),
};

$_SESSION['requests_note'] = $result['note'] ?? (isset($result['receipts']) ? 'Approved. It is on the hold shelf and the member was told.' : '');
answer_form(isset($result['error']) ? ['' => $result['error']] : [], $action === 'clear' ? 'pages/requests.php?show=ready' : 'pages/requests.php');
