<?php
// Add, change, archive and restore rows of the simple lists. The answer always goes back to the list page.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/lists.php';

$name = clean_text($_POST['list'] ?? '');
$list = list_definition($name);
$staff = api_guard($list['role'] ?? 'ADMIN');   // each list has its own role

if ($list === null) {
    fail(400, 'Unknown list.');
}

$id = record_id($_POST['id'] ?? null);
$page = "pages/list.php?list=$name";

match ($_POST['action'] ?? '') {
    'create' => answer_form(save_item($staff, $list, null, $_POST), "$page&done=created"),
    'update' => answer_form(save_item($staff, $list, $id, $_POST), "$page&done=saved"),
    'delete' => answer_form(delete_item($staff, $list, $id), "$page&done=put_away"),
    'restore' => answer_form(restore_item($staff, $list, $id), "$page&show=archived&done=back"),
    default => fail(400, 'Unknown action.'),
};
