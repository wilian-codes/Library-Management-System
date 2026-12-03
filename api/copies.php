<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/copies.php';

$staff = api_guard('LIBRARIAN');
$id = record_id($_POST['id'] ?? null);
$bookId = record_id($_POST['book_id'] ?? null);
// Everything about a copy happens in its box on the book page, so the answer goes back there.
$page = 'pages/book.php?id=' . (find_copy($id)['book_id'] ?? 0);

match ($_POST['action'] ?? '') {
    'add' => answer_form(add_copies($staff, $bookId, $_POST), "pages/book.php?id=$bookId&done=copies_added"),
    'update' => answer_form(update_copy($staff, $id, $_POST), "$page&done=copy_saved"),
    'found' => answer_form(found_copy($staff, $id), "$page&done=copy_saved"),
    'lost' => answer_form(lose_early($staff, $id, $_POST), "$page&done=copy_saved"),
    'repaired' => answer_form(repair_copy($staff, $id), "$page&done=copy_saved"),
    'withdraw' => answer_form(withdraw_copy($staff, $id, $_POST), "$page&done=copy_saved"),
    'restore' => answer_form(restore_copy($staff, $id), "$page&done=copy_saved"),
    default => fail(400, 'Unknown action.'),
};
