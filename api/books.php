<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/books.php';
require __DIR__ . '/../services/covers.php';

$staff = api_guard('LIBRARIAN');
$id = record_id($_POST['id'] ?? null);
$savedId = null;

match ($_POST['action'] ?? '') {
    'create' => answer_form(save_book($staff, null, $_POST, $savedId), "pages/book.php?id=$savedId&done=created"),
    'update' => answer_form(save_book($staff, $id, $_POST), "pages/book.php?id=$id&done=saved"),
    'delete' => answer_form(delete_book($staff, $id), 'pages/books.php?done=put_away'),
    'restore' => answer_form(restore_book($staff, $id), "pages/book.php?id=$id&done=back"),
    'cover' => answer_form(save_cover($staff, $id, $_FILES['cover'] ?? null), "pages/book.php?id=$id&done=cover"),
    'cover_delete' => answer_form(delete_cover($staff, $id), "pages/book.php?id=$id&done=cover_off"),
    default => fail(400, 'Unknown action.'),
};
