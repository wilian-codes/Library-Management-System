<?php
// A member renews their own borrowing.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/borrowing.php';

require_post();
$user = require_login();
require_csrf();

$result = renew($user['user_id'], $user['user_id']);
answer_form(isset($result['error']) ? ['' => $result['error']] : [], 'pages/dashboard.php?done=renewed');
