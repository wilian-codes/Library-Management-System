<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/employees.php';

$admin = api_guard('ADMIN');

match ($_POST['action'] ?? '') {
    'create' => answer_form(save_employee($admin, null, $_POST), 'pages/employees.php?done=created'),
    'update' => answer_form(save_employee($admin, clean_text($_POST['current_no'] ?? ''), $_POST), 'pages/employees.php?done=saved'),
    default => fail(400, 'Unknown action.'),
};
