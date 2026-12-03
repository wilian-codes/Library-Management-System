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
$scripts = ['forms.js', 'receipt.js', 'payments.js'];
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
                <table class="data-table rows-open" data-server>
                    <thead><tr><?php sort_header('Date', 'date'); sort_header('Member', 'member'); sort_header('For', 'for'); sort_header('Method', 'method'); sort_header('Amount', 'amount', 'number'); sort_header('Status', 'status'); ?><th><span class="unseen">Details</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $row): ?>
                        <tr>
                            <td data-label="Date"><?= e(format_time($row['created_at'])) ?></td>
                            <td data-label="Member"><?= e("{$row['first_name']} {$row['last_name']}") ?></td>
                            <td data-label="For"><?= e(label_of($row['type'])) ?><?php if ($row['plan_name'] !== null): ?><small class="note"><?= e($row['plan_name']) ?></small><?php endif; ?></td>
                            <td data-label="Method"><?= e(label_of($row['method'])) ?><?= $row['recorder'] === null ? '' : ' by ' . e($row['recorder']) ?></td>
                            <td data-label="Amount" class="number"><?= e(format_money($row['amount'])) ?></td>
                            <td data-label="Status"><span class="badge <?= e($statusBadge[$row['status']] ?? '') ?>"><?= e(label_of($row['status'])) ?></span></td>
                            <td><button class="small-button" type="button" command="show-modal" commandfor="pay_<?= e($row['transaction_id']) ?>" data-open="pay_<?= e($row['transaction_id']) ?>"><?= icon('go') ?>Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php pagination($list, $filter); ?>
            <?php endif; ?>
        </section>

        <?php foreach ($list['rows'] as $row): ?>
            <?php $box = "pay_{$row['transaction_id']}"; $voidProblem = void_problem($staff, $row); ?>
            <dialog class="sheet wide" id="<?= e($box) ?>" aria-labelledby="<?= e($box) ?>_title">
                <div class="sheet-head">
                    <span class="disc big"><?= icon('money') ?></span>
                    <div>
                        <p class="eyebrow">Payment</p>
                        <h2 id="<?= e($box) ?>_title"><?= e(format_money($row['amount'])) ?> · <?= e(label_of($row['type'])) ?></h2>
                        <p class="muted">Receipt no. <?= e(receipt_number('OR', (int) $row['transaction_id'], $row['paid_at'] ?? $row['created_at'])) ?></p>
                    </div>
                    <span class="badge big <?= e($statusBadge[$row['status']] ?? '') ?>"><?= e(label_of($row['status'])) ?></span>
                </div>

                <div class="detail-grid">
                    <section>
                        <h3>Member</h3>
                        <dl class="sheet-details">
                            <dt>Name</dt><dd><?= e("{$row['first_name']} {$row['last_name']}") ?></dd>
                            <dt>Card no.</dt><dd><?= e(card_number($row['member_public_id'])) ?></dd>
                            <dt>Type</dt><dd><?= e($row['employee_no'] === null ? label_of($row['member_type']) : "Employee {$row['employee_no']}") ?></dd>
                        </dl>
                    </section>
                    <section>
                        <h3>Payment</h3>
                        <dl class="sheet-details">
                            <dt>For</dt><dd><?= e(payment_for($row)) ?></dd>
                            <?php if ($row['starts_at'] !== null): ?><dt>Period</dt><dd><?= e(format_date($row['starts_at']) . ' to ' . format_date($row['ends_at'])) ?></dd><?php endif; ?>
                            <dt>Method</dt><dd><?= e($row['method'] === 'CASH' ? 'Cash at the desk' : 'Online') ?></dd>
                            <dt>Recorded by</dt><dd><?= e($row['recorder'] === null ? 'The member, online' : "{$row['recorder']} {$row['recorder_last']}") ?></dd>
                            <dt>Started</dt><dd><?= e(format_time($row['created_at'])) ?></dd>
                            <?php if ($row['paid_at'] !== null): ?><dt>Paid</dt><dd><?= e(format_time($row['paid_at'])) ?></dd><?php endif; ?>
                        </dl>
                    </section>
                </div>

                <?php if ($row['status'] === 'VOIDED'): ?>
                    <div class="void-note">
                        <h3>Voided</h3>
                        <p><?= e($row['void_reason']) ?></p>
                        <p class="muted-small">By <?= e("{$row['voider']} {$row['voider_last']}") ?> on <?= e(format_time($row['voided_at'])) ?>. What it paid for was undone.</p>
                    </div>
                <?php elseif ($row['method'] === 'ONLINE' && $row['status'] === 'PENDING'): ?>
                    <p class="note-box">Still waiting for PayMongo. Check payment asks PayMongo again: a paid one starts the membership, an expired one becomes Failed.</p>
                    <form id="<?= e($box) ?>_check" method="post" data-api="<?= e(url('api/payments.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="check">
                        <input type="hidden" name="id" value="<?= e($row['public_id']) ?>">
                    </form>
                <?php endif; ?>

                <?php if ($voidProblem === null): ?>
                    <form class="form void-form" id="<?= e($box) ?>_void" method="post" data-api="<?= e(url('api/payments.php')) ?>" data-confirm="Void this payment? What it paid for is undone: a membership is cancelled, a lost book must be replaced again." data-confirm-yes="Void" data-confirm-danger>
                        <h3>Void this payment</h3>
                        <p class="muted-small">Only for a wrong entry. It stays in the list as Voided.</p>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="void">
                        <input type="hidden" name="id" value="<?= e($row['public_id']) ?>">
                        <?php field('reason', 'Reason', '', max: 300, id: "{$box}_reason"); ?>
                    </form>
                <?php elseif ($row['method'] === 'CASH' && $row['status'] === 'PAID'): ?>
                    <p class="muted-small"><?= e($voidProblem) ?></p>
                <?php endif; ?>

                <div class="sheet-foot">
                    <?php if ($voidProblem === null): ?>
                        <button class="danger push-left" type="submit" form="<?= e($box) ?>_void">Void</button>
                    <?php endif; ?>
                    <?php if ($row['method'] === 'ONLINE' && $row['status'] === 'PENDING'): ?>
                        <button class="plain" type="submit" form="<?= e($box) ?>_check">Check payment</button>
                    <?php endif; ?>
                    <?php if ($row['status'] === 'PAID'): ?>
                        <button class="plain" type="button" data-receipt="<?= e(json_encode(payment_receipt($row))) ?>"><?= icon('log') ?>Print receipt</button>
                    <?php endif; ?>
                    <button type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button>
                </div>
            </dialog>
        <?php endforeach; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
