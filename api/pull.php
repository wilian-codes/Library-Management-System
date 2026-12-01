<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/requests.php';

$staff = api_guard('LIBRARIAN', 'SHELF_ASSISTANT');

if (($_POST['action'] ?? '') !== 'not_found') {
    fail(400, 'Unknown action.');
}

$result = request_not_found($staff, record_id($_POST['loan'] ?? null));
$_SESSION['pull_note'] = $result['note'] ?? '';   // shown once on the pull page
answer_form(isset($result['error']) ? ['' => $result['error']] : [], 'pages/pull.php');
