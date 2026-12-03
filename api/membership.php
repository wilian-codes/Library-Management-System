<?php
// A member chooses a plan to pay in cash at the desk, or drops that choice.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/payments.php';

require_post();
$user = require_login();
require_csrf();

match ($_POST['action'] ?? '') {
    'choose' => answer_form(choose_plan($user['user_id'], record_id($_POST['plan'] ?? null), clean_text($_POST['price'] ?? '')), 'pages/membership.php?done=chosen'),
    'cancel' => answer_form(cancel_desk_plan($user['user_id']), 'pages/membership.php?done=cancelled'),
    default => fail(400, 'Unknown action.'),
};
