<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/payments.php';

$staff = api_guard('LIBRARIAN');
$id = record_id($_POST['id'] ?? null);
$action = $_POST['action'] ?? '';

if ($action === 'waive' && $staff['role'] !== 'ADMIN') {
    fail(403, 'Only an admin can waive a penalty.');
}

match ($action) {
    'waive' => answer_form(waive_penalty($staff, $id, $_POST), 'pages/penalties.php?done=saved'),
    'replaced' => answer_form(replacement_received($staff, $id), 'pages/penalties.php?done=saved'),
    'paid' => answer_form(pay_lost_book($staff, $id, clean_text($_POST['price'] ?? '')), 'pages/penalties.php?done=saved'),
    default => fail(400, 'Unknown action.'),
};
