<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/online_payments.php';
require __DIR__ . '/../services/dashboard.php';
require __DIR__ . '/../services/catalog.php';
require_once __DIR__ . '/../services/card.php';
require __DIR__ . '/../components/field.php';

$user = require_login();
$me = load_member('u.user_id', $user['user_id']);

if (!$me['needs_membership']) {
    fail(404, 'You can borrow for free, so you need no membership.');
}

$end = my_membership_end($user['user_id']);
$pending = pending_payment($user['user_id']);
$chosen = desk_plan($user['user_id']);   // a plan waiting for payment at the desk
$problem = buy_problem($me);
$canPay = can_pay_online();
$history = my_memberships($user['user_id']);
$payments = my_transactions($user['user_id']);
$plans = active_plans();
$limits = public_limits()['OUTSIDER'];
$now = time();
$current = array_values(array_filter($history, fn($row) => $row['status'] === 'ACTIVE' && strtotime($row['starts_at']) <= $now && strtotime($row['ends_at']) > $now))[0] ?? null;
$daysLeft = $end === null ? 0 : max(0, (int) ceil((strtotime($end) - $now) / 86400));
$cheapestMonth = $plans ? min(array_map(fn($plan) => $plan['price'] / max(1, $plan['months']), $plans)) : 0;
$statusBadge = fn(string $status): string => match ($status) { 'ACTIVE', 'PAID' => 'ok', 'PENDING' => 'wait', 'FAILED', 'CANCELLED', 'VOIDED' => 'bad', default => '' };

$title = 'Membership';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Your account</p>
                <h1>Membership</h1>
                <p class="muted">For borrowers who are not LRN employees. Reading inside is always free.</p>
            </div>
        </section>
        <?php done_message(); ?>

        <section class="card member-status<?= $end === null ? ' none' : '' ?>">
            <span class="disc big"><?= icon($end === null ? 'card' : 'check') ?></span>
            <div class="grow">
                <?php if ($end === null): ?>
                    <h2>No active membership</h2>
                    <p class="muted">You have no active membership. You can still read inside for free.</p>
                <?php else: ?>
                    <h2>Active until <?= e(format_date($end)) ?></h2>
                    <p class="muted"><?= e($daysLeft === 1 ? '1 day left' : "$daysLeft days left") ?><?= $current !== null ? e(" on your {$current['name']} plan") : '' ?>.</p>
                    <?php if ($current !== null): ?>
                        <?php $total = max(1, strtotime($current['ends_at']) - strtotime($current['starts_at'])); ?>
                        <progress value="<?= e(min($total, $now - strtotime($current['starts_at']))) ?>" max="<?= e($total) ?>" aria-label="Membership used"></progress>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <h2>What a membership gives you</h2>
            <ul class="perks">
                <li><span class="disc"><?= icon('book') ?></span><span><strong>Borrow up to <?= e($limits['max_books']) ?> books</strong>Take them home for <?= e($limits['loan_days']) ?> days.</span></li>
                <li><span class="disc"><?= icon('back') ?></span><span><strong>Renew <?= e($limits['max_renewals'] === 1 ? 'once' : "{$limits['max_renewals']} times") ?></strong>Another <?= e($limits['renewal_days']) ?> days, from your dashboard.</span></li>
                <li><span class="disc"><?= icon('cart') ?></span><span><strong>Request online</strong>We take it from the shelf. You pick it up at the desk.</span></li>
                <li><span class="disc"><?= icon('clock') ?></span><span><strong>Reminders</strong>A message before your books are due and before the membership ends.</span></li>
            </ul>
        </section>

        <section class="card" id="plans">
            <?php if ($pending !== null): ?>
                <h2>Unfinished payment</h2>
                <p>You have an unfinished payment: <?= e($pending['plan_name']) ?>, <?= e(format_money($pending['amount'])) ?>.</p>
                <p><a class="button" href="<?= e(url('pages/payment_result.php?id=' . $pending['public_id'])) ?>">Finish or cancel it</a></p>
            <?php elseif ($chosen !== null): ?>
                <h2>Waiting for payment at the desk</h2>
                <div class="chosen-plan-card">
                    <div>
                        <p class="eyebrow">You chose</p>
                        <h3><?= e($chosen['name']) ?>, <?= e(format_money($chosen['price'])) ?></h3>
                        <p class="muted">On <?= e(format_date($chosen['created_at'])) ?>. It starts the moment you pay<?= $end === null ? '' : ', right after your current one ends' ?>.</p>
                    </div>
                    <form method="post" data-api="<?= e(url('api/membership.php')) ?>" data-confirm="Cancel this plan? Nothing was paid, so nothing is refunded." data-confirm-yes="Cancel the plan" data-confirm-danger>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel">
                        <button class="plain" type="submit">Cancel the plan</button>
                    </form>
                </div>
                <ol class="mini-steps">
                    <li><strong>Come to the library desk</strong> during opening hours: <?= e(setting('opening_hours')) ?>.</li>
                    <li><strong>Show your card and an ID with your photo.</strong> Your card number is <?= e(card_number($me['public_id'])) ?>.</li>
                    <li><strong>Pay <?= e(format_money($chosen['price'])) ?> in cash.</strong> You get a receipt, and you can borrow right away.</li>
                </ol>
                <div class="actions"><a class="button light" href="<?= e(url('pages/my_card.php')) ?>"><?= icon('card') ?>Show my card</a></div>
            <?php elseif ($problem !== null): ?>
                <h2>Plans</h2>
                <p class="note-box"><?= icon('alert') ?><span><?= e($problem === 'They must settle the lost book first.' ? 'Settle the lost book at the desk first.' : str_replace('The membership runs', 'Your membership runs', $problem)) ?></span></p>
            <?php else: ?>
                <h2><?= $end === null ? 'Plans' : 'Renew: it starts when this one ends' ?></h2>
                <div class="plans">
                    <?php foreach ($plans as $plan): ?>
                        <?php $perMonth = $plan['price'] / max(1, $plan['months']); ?>
                        <article class="plan<?= count($plans) > 1 && $perMonth === $cheapestMonth ? ' best' : '' ?>">
                            <?php if (count($plans) > 1 && $perMonth === $cheapestMonth): ?><span class="badge ok">Best value</span><?php endif; ?>
                            <h3><?= e($plan['name']) ?></h3>
                            <p class="price"><?= e(format_money($plan['price'])) ?></p>
                            <p class="muted"><?= e($plan['months'] === 1 ? 'For one month.' : 'About ' . format_money(round($perMonth, 2)) . " a month for {$plan['months']} months.") ?></p>
                            <form method="post" data-api="<?= e(url('api/membership.php')) ?>"
                                  data-confirm="Choose <?= e(strtolower($plan['name'])) ?> for <?= e(format_money($plan['price'])) ?>? You pay in cash at the desk, and it starts when you pay." data-confirm-yes="Choose this plan">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="choose">
                                <input type="hidden" name="plan" value="<?= e($plan['plan_id']) ?>">
                                <input type="hidden" name="price" value="<?= e($plan['price']) ?>">
                                <button class="wide<?= $canPay ? ' plain' : '' ?>" type="submit">Choose, pay at the desk</button>
                            </form>
                            <?php if ($canPay): ?>
                                <form method="post" data-api="<?= e(url('api/online_payment.php')) ?>"
                                      data-confirm="You go to PayMongo's page to pay <?= e(format_money($plan['price'])) ?> for <?= e(strtolower($plan['name'])) ?>. This is test mode: no real money." data-confirm-yes="Go to payment">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="start">
                                    <input type="hidden" name="plan" value="<?= e($plan['plan_id']) ?>">
                                    <input type="hidden" name="price" value="<?= e($plan['price']) ?>">
                                    <button class="wide" type="submit">Pay <?= e($plan['name']) ?>, <?= e(format_money($plan['price'])) ?></button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p class="hint"><?= $canPay ? 'Pay online on PayMongo\'s page (test mode: no real money), or choose a plan and pay in cash at the desk.' : 'Choose a plan here, then pay in cash at the desk. It starts when you pay.' ?></p>
            <?php endif; ?>
        </section>

        <?php if ($history): ?>
            <section class="card">
                <h2>Membership history</h2>
                <table class="data-table">
                    <thead><tr><th>Plan</th><th>From</th><th>Until</th><th data-filter>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $row): ?>
                        <tr>
                            <td data-label="Plan"><strong><?= e($row['name']) ?></strong></td>
                            <td data-label="From"><?= e(format_date($row['starts_at'])) ?></td>
                            <td data-label="Until"><?= e(format_date($row['ends_at'])) ?></td>
                            <td data-label="Status"><span class="badge <?= e($statusBadge($row['status'])) ?>"><?= $row['status'] === 'PENDING' && $row['payment'] === null ? 'Pay at the desk' : e(label_of($row['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <section class="card">
            <h2>Transaction history</h2>
            <?php if (!$payments): ?>
                <div class="empty"><span class="disc"><?= icon('money') ?></span><p>No payments yet.</p></div>
            <?php else: ?>
                <table class="data-table">
                    <thead><tr><th>Date</th><th>For</th><th class="number">Amount</th><th data-filter>Paid by</th><th data-filter>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($payments as $row): ?>
                        <tr>
                            <td data-label="Date"><?= e(format_date($row['paid_at'] ?? $row['created_at'])) ?></td>
                            <td data-label="For"><strong><?= e(match ($row['type']) { 'LOST_BOOK' => 'Lost book', 'RENEWAL' => 'Renewal', default => 'New membership' }) ?></strong><small class="note"><?= e($row['type'] === 'LOST_BOOK' ? (string) $row['title'] : (string) $row['plan_name']) ?></small></td>
                            <td data-label="Amount" class="number"><?= e(format_money($row['amount'])) ?></td>
                            <td data-label="Paid by"><?= e($row['method'] === 'CASH' ? 'Cash at the desk' : 'Online') ?></td>
                            <td data-label="Status">
                                <span class="badge <?= e($statusBadge($row['status'])) ?>"><?= e(label_of($row['status'])) ?></span>
                                <?php if ($row['status'] === 'VOIDED' && $row['void_reason'] !== null): ?><small class="note"><?= e($row['void_reason']) ?></small><?php endif; ?>
                                <?php if ($row['status'] === 'PENDING' && $row['method'] === 'ONLINE'): ?><a class="small-button" href="<?= e(url('pages/payment_result.php?id=' . $row['public_id'])) ?>">Finish or cancel</a><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
