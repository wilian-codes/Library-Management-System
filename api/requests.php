<?php
// A member's online request: the request list (add, remove, send), and cancelling a request or one book of it.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/requests.php';

require_post();
$user = require_login();
require_csrf();

/** One general error, or none. */
$errors = fn(?string $error): array => $error === null ? [] : ['' => $error];
$bookId = record_id($_POST['book'] ?? null);
$bookPage = "pages/catalog_book.php?id=$bookId";

match ($_POST['action'] ?? '') {
    'add' => answer_form($errors(add_to_request_list($user['user_id'], $bookId)), "$bookPage&done=listed"),
    'remove' => (function () use ($bookId, $bookPage): never {
        remove_from_request_list($bookId);
        answer_form([], ($_POST['from'] ?? '') === 'book' ? "$bookPage&done=unlisted" : 'pages/history.php?done=unlisted#request');
    })(),
    'send' => answer_form($errors(send_request_list($user['user_id'])), 'pages/history.php?view=requests&done=requested#loans'),
    'request' => answer_form($errors(request_book($user['user_id'], $bookId)), 'pages/history.php?view=requests&done=requested#loans'),   // one book, sent at once
    'cancel_all' => answer_form($errors(cancel_whole_request($user['user_id'])), 'pages/history.php?view=requests&done=cancelled#loans'),
    'cancel' => answer_form($errors(cancel_request($user['user_id'], clean_text($_POST['id'] ?? ''))), 'pages/history.php?done=cancelled'),
    default => fail(400, 'Unknown action.'),
};
