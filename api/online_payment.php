<?php
// A member pays online, checks a payment, or cancels one.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/online_payments.php';

require_post();
$user = require_login();
require_csrf();
session_write_close();   // PayMongo may be slow, so don't make this person's other pages wait

$action = $_POST['action'] ?? '';

if ($action === 'start') {
    $result = start_online_payment($user['user_id'], record_id($_POST['plan'] ?? null), clean_text($_POST['price'] ?? ''));
    isset($result['error']) ? send_json(['errors' => ['' => $result['error']]], 422) : send_json(['redirect' => $result['url']]);
}

if (!in_array($action, ['check', 'cancel'], true)) {
    fail(400, 'Unknown action.');
}

$payment = find_payment(clean_text($_POST['id'] ?? ''));
if ($payment === null || $payment['user_id'] !== $user['user_id']) {
    send_json(['errors' => ['' => 'This payment does not exist.']], 422);
}

try {
    $status = $action === 'check' ? check_payment($payment)['status'] : cancel_payment($payment);
} catch (Throwable $error) {
    error_log('Online payment: ' . $error->getMessage());
    send_json(['errors' => ['' => 'PayMongo did not answer. Try again later.']], 422);
}

$action === 'cancel' && $status === 'PENDING'
    ? send_json(['errors' => ['' => 'PayMongo is still processing this payment. Check again in a few minutes.']], 422)
    : send_json(['redirect' => url('pages/payment_result.php?id=' . $payment['public_id'])]);
