<?php
// Penalty actions. Waiving (freeing a member up) is on the librarian's Members page and the admin's user page. Replacements and lost-book cash are settled
// at the desk (api/desk.php), but stay here too for the same rules.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/payments.php';

$staff = api_guard('LIBRARIAN');
$id = record_id($_POST['id'] ?? null);
$action = $_POST['action'] ?? '';


// Back to the member's page afterwards.
$member = row_of('SELECT u.public_id FROM dbo.libsys_penalties AS p JOIN dbo.libsys_users AS u ON u.user_id = p.user_id WHERE p.penalty_id = ?', [$id]);
$done = in_array($action, ['waive', 'replaced', 'paid'], true) ? ($action === 'waive' ? 'waived' : $action) : 'saved';   // the note says what happened
$next = $staff['role'] === 'ADMIN' && $member !== null ? "pages/user.php?id={$member['public_id']}&done=$done" : "pages/members.php?done=$done";

match ($action) {
    'waive' => answer_form(waive_penalty($staff, $id, $_POST), $next),
    'replaced' => answer_form(replacement_received($staff, $id), $next),
    'paid' => answer_form(pay_lost_book($staff, $id, clean_text($_POST['price'] ?? '')), $next),
    default => fail(400, 'Unknown action.'),
};
