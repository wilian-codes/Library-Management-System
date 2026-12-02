<?php
// A person changes their own name or password.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/profile.php';

require_post();
$user = require_login();
require_csrf();

match ($_POST['action'] ?? '') {
    'name' => answer_form(change_my_name($user, $_POST), 'pages/profile.php?done=saved'),
    'password' => answer_form(change_my_password($user['user_id'], $_POST['current_password'] ?? null, $_POST['new_password'] ?? null, $_POST['new_password_repeat'] ?? null), 'pages/profile.php?done=password'),
    default => fail(400, 'Unknown action.'),
};
