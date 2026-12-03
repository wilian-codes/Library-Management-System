<?php
// Where PayMongo sends the member back. The address proves nothing: we ask PayMongo ourselves.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/online_payments.php';

$user = require_login();
$payment = find_payment(query_text('id'));

if ($payment === null || $payment['user_id'] !== $user['user_id']) {
    fail(404, 'This payment does not exist.');
}

$url = null;
$isDown = false;

try {
    $result = check_payment($payment);
    $status = $result['status'];
    $url = $result['url'] ?? null;
} catch (Throwable $error) {
    error_log('Online payment: ' . $error->getMessage());
    $status = $payment['status'];
    $isDown = true;
}

[$heading, $text] = match ($status) {
    'PAID' => ['Paid', 'Thank you. Your membership is active. The receipt is in your messages.'],
    'PENDING' => ['Not paid yet', $isDown ? 'PayMongo did not answer, so we could not check. Try again in a few minutes.' : 'We have no payment from PayMongo yet. If you just paid, check again in a minute.'],
    default => ['Not paid', 'This payment was cancelled or it failed. Nothing was paid.'],
};

/** A button for this payment. */
$button = function (string $action, string $label, string $confirm = '') use ($payment): void {
    ?>
    <form method="post" data-api="<?= e(url('api/online_payment.php')) ?>"<?= $confirm === '' ? '' : ' data-confirm="' . e($confirm) . '"' ?>>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <input type="hidden" name="id" value="<?= e($payment['public_id']) ?>">
        <button class="plain" type="submit"><?= e($label) ?></button>
    </form>
    <?php
};

$title = 'Payment';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Your account</p>
                <h1><?= e($heading) ?></h1>
            </div>
        </section>
        <section class="card">
            <p><?= e($text) ?></p>
            <p><strong><?= e(format_money($payment['amount'])) ?></strong></p>
            <?php if ($status === 'PENDING'): ?>
                <div class="actions">
                    <?php if ($url !== null): ?>
                        <a class="button" href="<?= e($url) ?>">Continue paying</a>
                    <?php endif; ?>
                    <?php $button('check', 'Check payment'); ?>
                    <?php $button('cancel', 'Cancel payment', 'Cancel this payment?'); ?>
                </div>
            <?php endif; ?>
        </section>
        <div class="page-top"><a class="button light" href="<?= e(url('pages/membership.php')) ?>" data-back><?= icon('go') ?>My membership</a></div>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
