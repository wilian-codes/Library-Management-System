<?php
// Reshelving runs and shelf checks.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/floor.php';

$staff = api_guard('LIBRARIAN', 'SHELF_ASSISTANT');
$action = $_POST['action'] ?? '';
$checkId = record_id($_POST['check'] ?? null);
$copyId = record_id($_POST['copy'] ?? null);

/** Copy ids sent as a list. */
$ids = fn(string $name): array => is_array($_POST[$name] ?? null) ? array_values(array_filter(array_map('record_id', $_POST[$name]))) : [];

if ($action === 'reshelve') {
    answer_form(finish_reshelving($staff, $ids('shown'), $ids('ticked')), 'pages/reshelve.php?done=saved');
}

if ($action === 'start') {
    $started = start_check($staff, record_id($_POST['shelf'] ?? null));
    answer_form($started === null ? ['' => 'This shelf no longer exists.'] : [], "pages/shelf_check.php?id=$started");
}

$result = match ($action) {
    'gap' => check_gap($staff, $checkId, $copyId),
    'recovered' => check_recovered($staff, $checkId, $copyId),
    'misplaced' => check_misplaced($staff, $checkId, mb_strtoupper(clean_text($_POST['call_no'] ?? ''))),
    'finish' => finish_check($staff, $checkId),
    default => fail(400, 'Unknown action.'),
};

if (isset($result['error'])) {
    answer_form([$action === 'misplaced' ? 'call_no' : '' => $result['error']], '');
}

$_SESSION['floor_note'] = $result['note'];   // shown once
answer_form([], $action === 'finish' ? 'pages/shelf_checks.php' : "pages/shelf_check.php?id=$checkId");
