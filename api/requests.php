<?php
// A member's online request: the request list (add, remove, send), and cancelling a request or one book of it.
// The request cart (scripts/cart.js) sends add and remove with cart=1 and gets the cart back, so the page stays put.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/requests.php';
require __DIR__ . '/../components/request_cart.php';

require_post();
$user = require_login();
require_csrf();

/** One general error, or none. */
$errors = fn(?string $error): array => $error === null ? [] : ['' => $error];
$bookId = record_id($_POST['book'] ?? null);
$bookPage = "pages/catalog_book.php?id=$bookId";
$action = $_POST['action'] ?? '';

if (($_POST['cart'] ?? '') === '1' && in_array($action, ['add', 'remove'], true)) {
    $error = null;
    if ($action === 'add') {
        $error = add_to_request_list($user['user_id'], $bookId);
    } else {
        remove_from_request_list($bookId);
    }

    $state = request_cart_state(load_member('u.user_id', $user['user_id']));
    ob_start();
    request_cart_body($state);
    send_json([
        'error' => $error,
        'message' => $error ?? ($action === 'add' ? 'Added to your request.' : 'Taken out of your request.'),
        'listed' => $state['listed'],
        'count' => count($state['books']),
        'html' => ob_get_clean(),
    ], $error === null ? 200 : 422);
}

match ($action) {
    'add' => answer_form($errors(add_to_request_list($user['user_id'], $bookId)), "$bookPage&done=listed"),
    'remove' => (function () use ($bookId, $bookPage): never {
        remove_from_request_list($bookId);
        answer_form([], ($_POST['from'] ?? '') === 'book' ? "$bookPage&done=unlisted" : 'pages/history.php?done=unlisted');
    })(),
    'send' => answer_form($errors(send_request_list($user['user_id'])), 'pages/history.php?view=requests&done=requested#loans'),
    'request' => answer_form($errors(request_book($user['user_id'], $bookId)), 'pages/history.php?view=requests&done=requested#loans'),   // one book, sent at once
    'cancel_all' => answer_form($errors(cancel_whole_request($user['user_id'])), 'pages/history.php?view=requests&done=cancelled#loans'),
    'cancel' => answer_form($errors(cancel_request($user['user_id'], clean_text($_POST['id'] ?? ''))), 'pages/history.php?done=cancelled'),
    default => fail(400, 'Unknown action.'),
};
