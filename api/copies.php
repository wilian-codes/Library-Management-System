<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/copies.php';

$staff = api_guard('LIBRARIAN');
$id = record_id($_POST['id'] ?? null);
$bookId = record_id($_POST['book_id'] ?? null);
$page = "pages/copy.php?id=$id";

match ($_POST['action'] ?? '') {
    'add' => answer_form(add_copies($staff, $bookId, $_POST), "pages/book.php?id=$bookId&done=created"),
    'update' => answer_form(update_copy($staff, $id, $_POST), "$page&done=saved"),
    'found' => answer_form(found_copy($staff, $id), "$page&done=saved"),
    'lost' => answer_form(lose_early($staff, $id, $_POST), "$page&done=saved"),
    'repaired' => answer_form(repair_copy($staff, $id), "$page&done=saved"),
    'withdraw' => answer_form(withdraw_copy($staff, $id, $_POST), "$page&done=saved"),
    'restore' => answer_form(restore_copy($staff, $id), "$page&done=saved"),
    default => fail(400, 'Unknown action.'),
};
