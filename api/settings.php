<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/settings_admin.php';

$admin = api_guard('ADMIN');

match ($_POST['action'] ?? '') {
    // Back to the same tab
    'settings' => answer_form(save_settings($admin, clean_text($_POST['group'] ?? ''), $_POST), 'pages/settings.php?done=saved#' . setting_group_slug(clean_text($_POST['group'] ?? ''))),
    'member_types' => answer_form(save_member_types($admin, $_POST), 'pages/settings.php?done=saved#borrowing'),
    default => fail(400, 'Unknown action.'),
};
