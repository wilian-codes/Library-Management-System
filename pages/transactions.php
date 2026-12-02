<?php
// Payments. Cash is taken here (not at the desk's Checkout): find the member by card or name, compare their ID,
// then sell a membership or take a lost book's price (scripts/payments.js). Below, every payment, with voids.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/payments.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

$staff = require_role('LIBRARIAN');

$filter = ['search' => query_text('search'), 'status' => query_text('status'), 'method' => query_text('method')];
$list = list_payments($filter['search'], $filter['status'], $filter['method'], query_page());
$statusBadge = ['PAID' => 'ok', 'PENDING' => 'wait', 'FAILED' => 'bad', 'VOIDED' => ''];

$title = 'Transactions';
$scripts = ['forms.js', 'payments.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Members and money</p>
                <h1>Transactions</h1>
                <p class="muted">Take cash for memberships and lost books here. A wrong cash entry is voided with a reason by another staff member, never changed or deleted.</p>
            </div>
        </section>
        <?php done_message(); ?>

        <div class="desk-grid with-member" id="take_payment" data-api="<?= e(url('api/desk.php')) ?>" data-token="<?= e(csrf_token()) ?>">
            <section class="card scan-card">
                <h2>Take a cash payment</h2>
                <form id="pay_card" class="scan-field">
                    <span class="step" aria-hidden="true">1</span>
                    <div>
                        <label for="pay_card_text">Member's card</label>
                        <div class="scan-row">
                            <input id="pay_card_text" autocomplete="off" maxlength="200" placeholder="Scan the QR code or type 3F2A-91C0-7B44">
                            <button type="submit">Find</button>
                        </div>
                    </div>
                </form>
                <p id="pay_message" role="alert"></p>
                <details id="pay_fallback">
                    <summary>No card? Search by name or employee number</summary>
                    <form id="pay_search" class="scan-row">
                        <label class="unseen" for="pay_search_text">Name or employee number</label>
                        <input id="pay_search_text" autocomplete="off" maxlength="100" placeholder="Name or employee number">
                        <button class="small-button" type="submit">Search</button>
                    </form>
                    <ul id="pay_found" class="found-list"></ul>
                </details>
                <ol class="mini-steps">
                    <li><strong>Find the member</strong> by card number, or by name.</li>
                    <li><strong>Compare their ID</strong> with what the screen shows.</li>
                    <li><strong>Take the cash</strong>, then press the matching button. The receipt goes out on its own.</li>
                </ol>
            </section>
            <aside class="card member-card" id="pay_member" aria-live="polite">
                <div class="empty"><span class="disc"><?= icon('user') ?></span><p>Find a member and check their ID. What they can pay shows here: a plan they chose online comes first.</p></div>
            </aside>
        </div>

        <section class="card">
            <div class="section-head">
                <h2>Every payment</h2>
                <form class="filters inline-filters" method="get" role="search">
                    <div><?php field('search', 'Name', $filter['search'], required: false); ?></div>
                    <div><?php select_field('status', 'Status', ['' => 'All'] + options_of(PAYMENT_STATUSES), $filter['status']); ?></div>
                    <div><?php select_field('method', 'Method', ['' => 'All'] + options_of(PAYMENT_METHODS), $filter['method']); ?></div>
                    <button type="submit"><?= icon('find') ?>Search</button>
                </form>
            </div>
            <?php if (!$list['rows']): ?>
                <div class="empty"><span class="disc"><?= icon('money') ?></span><p>Nothing found.</p></div>
            <?php else: ?>
                <table class="data-table" data-server>
                    <thead><tr><?php sort_header('Date', 'date'); sort_header('Member', 'member'); sort_header('For', 'for'); sort_header('Method', 'method'); sort_header('Amount', 'amount', 'number'); sort_header('Status', 'status'); ?></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $row): ?>
                        <tr>
                            <td data-label="Date"><?= e(format_time($row['created_at'])) ?></td>
                            <td data-label="Member"><?= e("{$row['first_name']} {$row['last_name']}") ?></td>
                            <td data-label="For"><?= e(label_of($row['type'])) ?></td>
                            <td data-label="Method"><?= e(label_of($row['method'])) ?><?= $row['recorder'] === null ? '' : ' by ' . e($row['recorder']) ?></td>
                            <td data-label="Amount" class="number"><?= e(format_money($row['amount'])) ?></td>
                            <td data-label="Status">
                                <span class="badge <?= e($statusBadge[$row['status']] ?? '') ?>"><?= e(label_of($row['status'])) ?></span><?php if ($row['void_reason'] !== null): ?><small class="note"><?= e($row['void_reason']) ?></small><?php endif; ?>
                                <?php if ($row['method'] === 'ONLINE' && $row['status'] === 'PENDING'): ?>
                                    <form method="post" data-api="<?= e(url('api/payments.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="check">
                                        <input type="hidden" name="id" value="<?= e($row['public_id']) ?>">
                                        <button class="small-button" type="submit">Check payment</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (void_problem($staff, $row) === null): ?>
                                    <details>
                                        <summary>Void</summary>
                                        <form method="post" data-api="<?= e(url('api/payments.php')) ?>" data-confirm="Void this payment? What it paid for is undone." data-confirm-yes="Void" data-confirm-danger>
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="void">
                                            <input type="hidden" name="id" value="<?= e($row['public_id']) ?>">
                                            <input name="reason" aria-label="Reason" placeholder="Reason" maxlength="300" required>
                                            <button class="danger" type="submit">Void</button>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php pagination($list, $filter); ?>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
