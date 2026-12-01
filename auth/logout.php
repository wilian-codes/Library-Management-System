<?php
require __DIR__ . '/../services/bootstrap.php';

// POST with a token, so another site can't log people out with a link.
require_post();
require_csrf();

$user = current_user();
if ($user !== null) {
    audit_log($user['user_id'], 'LOGOUT', 'auth', $user['user_id']);
}

end_session();
redirect('auth/login.php');
