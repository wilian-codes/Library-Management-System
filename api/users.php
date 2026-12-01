<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/users.php';

$admin = api_guard('ADMIN');
$id = clean_text($_POST['id'] ?? '');
$page = "pages/user.php?id=$id";

match ($_POST['action'] ?? '') {
    'create' => answer_form(create_user($admin, $_POST), 'pages/users.php?done=created'),
    'update' => answer_form(update_user($admin, $id, $_POST), "$page&done=saved"),
    'activate' => answer_form(set_user_active($admin, $id, true), "$page&done=saved"),
    'deactivate' => answer_form(set_user_active($admin, $id, false), "$page&done=saved"),
    'reset' => answer_form(send_user_reset($admin, $id), "$page&done=sent"),
    'delete' => answer_form(delete_user($admin, $id), 'pages/users.php?done=deleted'),
    default => fail(400, 'Unknown action.'),
};
