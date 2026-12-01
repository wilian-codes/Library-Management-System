<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/online_payments.php';
require __DIR__ . '/../services/dashboard.php';

$user = require_login();
$me = load_member('u.user_id', $user['user_id']);

if (!$me['needs_membership']) {
    fail(404, 'You can borrow for free, so you need no membership.');
}

$end = my_membership_end($user['user_id']);
$pending = pending_payment($user['user_id']);
$problem = buy_problem($me);
$canPay = can_pay_online();
$history = my_memberships($user['user_id']);

$title = 'Membership';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <h1>Membership</h1>
        <section class="card">
            <p><?= $end === null ? 'You have no active membership. You can still read inside for free.' : 'Active until ' . e(format_date($end)) . '.' ?></p>
            <?php if ($pending !== null): ?>
                <p>You have an unfinished payment: <?= e($pending['plan_name']) ?>, <?= e(format_money($pending['amount'])) ?>.</p>
                <p><a class="button" href="<?= e(url('pages/payment_result.php?id=' . $pending['public_id'])) ?>">Finish or cancel it</a></p>
            <?php elseif ($problem !== null): ?>
                <p class="alert"><?= e($problem === 'They must settle the lost book first.' ? 'Settle the lost book at the desk first.' : $problem) ?></p>
            <?php else: ?>
                <h2><?= $end === null ? 'Plans' : 'Renew: it starts when this one ends' ?></h2>
                <div class="actions">
                    <?php foreach (active_plans() as $plan): ?>
                        <?php if ($canPay): ?>
                            <form method="post" data-api="<?= e(url('api/online_payment.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="start">
                                <input type="hidden" name="plan" value="<?= e($plan['plan_id']) ?>">
                                <input type="hidden" name="price" value="<?= e($plan['price']) ?>">
                                <button type="submit">Pay <?= e($plan['name']) ?>, <?= e(format_money($plan['price'])) ?></button>
                            </form>
                        <?php else: ?>
                            <p><?= e($plan['name']) ?>, <?= e(format_money($plan['price'])) ?></p>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <p class="hint"><?= $canPay ? 'You pay on PayMongo\'s page. This is test mode: no real money. You can also pay in cash at the desk.' : 'Pay in cash at the desk.' ?></p>
            <?php endif; ?>
        </section>
        <?php if ($history): ?>
            <section class="card">
                <h2>History</h2>
                <table>
                    <thead><tr><th>Plan</th><th>From</th><th>Until</th><th>Status</th><th>Payment</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $row): ?>
                        <tr>
                            <td><?= e($row['name']) ?></td>
                            <td><?= e(format_date($row['starts_at'])) ?></td>
                            <td><?= e(format_date($row['ends_at'])) ?></td>
                            <td><?= e(label_of($row['status'])) ?></td>
                            <td><?= $row['payment'] === null ? '' : e(format_money($row['amount']) . ', ' . strtolower($row['method']) . ', ' . strtolower($row['payment'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
