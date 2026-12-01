<?php
// A member requests a book, or cancels their own request.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/requests.php';

require_post();
$user = require_login();
require_csrf();

/** One general error, or none. */
$errors = fn(?string $error): array => $error === null ? [] : ['' => $error];
$bookId = record_id($_POST['book'] ?? null);

match ($_POST['action'] ?? '') {
    'request' => answer_form($errors(request_book($user['user_id'], $bookId)), 'pages/dashboard.php?done=requested'),
    'cancel' => answer_form($errors(cancel_request($user['user_id'], clean_text($_POST['id'] ?? ''))), 'pages/dashboard.php?done=cancelled'),
    default => fail(400, 'Unknown action.'),
};
