<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/settings_admin.php';

$admin = api_guard('ADMIN');

match ($_POST['action'] ?? '') {
    'settings' => answer_form(save_settings($admin, clean_text($_POST['group'] ?? ''), $_POST), 'pages/settings.php?done=saved'),
    'member_types' => answer_form(save_member_types($admin, $_POST), 'pages/settings.php?done=saved'),
    default => fail(400, 'Unknown action.'),
};
