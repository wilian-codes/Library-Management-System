<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/online_payments.php';

$staff = api_guard('LIBRARIAN');

if (($_POST['action'] ?? '') === 'check') {
    $payment = find_payment(clean_text($_POST['id'] ?? ''));
    if ($payment === null) {
        answer_form(['' => 'This payment does not exist.'], '');
    }
    session_write_close();   // PayMongo may be slow
    try {
        $status = check_payment($payment)['status'];
    } catch (Throwable $error) {
        error_log('Online payment: ' . $error->getMessage());
        answer_form(['' => 'PayMongo did not answer. Try again later.'], '');
    }
    answer_form($status === 'PENDING' ? ['' => 'Not paid yet.'] : [], 'pages/transactions.php?done=saved');
}

match ($_POST['action'] ?? '') {
    'void' => answer_form(void_payment($staff, clean_text($_POST['id'] ?? ''), $_POST), 'pages/transactions.php?done=voided'),
    default => fail(400, 'Unknown action.'),
};
