<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/payments.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

$staff = require_role('LIBRARIAN');

$filter = ['search' => query_text('search'), 'status' => query_text('status'), 'method' => query_text('method')];
$list = list_payments($filter['search'], $filter['status'], $filter['method'], query_page());

$title = 'Transactions';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Members and money</p>
                <h1>Transactions</h1>
                <p class="muted">A wrong cash entry is voided with a reason, never changed or deleted. Another staff member must void it.</p>
            </div>
        </section>
        <?php done_message(); ?>
        <form class="filters" method="get">
            <div><?php field('search', 'Name', $filter['search'], required: false); ?></div>
            <div><?php select_field('status', 'Status', ['' => 'All'] + options_of(PAYMENT_STATUSES), $filter['status']); ?></div>
            <div><?php select_field('method', 'Method', ['' => 'All'] + options_of(PAYMENT_METHODS), $filter['method']); ?></div>
            <button type="submit">Search</button>
        </form>
        <section class="card">
            <table class="data-table" data-server>
                <thead><tr><?php sort_header('Date', 'date'); sort_header('Member', 'member'); sort_header('For', 'for'); sort_header('Method', 'method'); sort_header('Amount', 'amount', 'number'); sort_header('Status', 'status'); ?></tr></thead>
                <tbody>
                <?php foreach ($list['rows'] as $row): ?>
                    <tr>
                        <td><?= e(format_time($row['created_at'])) ?></td>
                        <td><?= e("{$row['first_name']} {$row['last_name']}") ?></td>
                        <td><?= e(label_of($row['type'])) ?></td>
                        <td><?= e(label_of($row['method'])) ?><?= $row['recorder'] === null ? '' : ' by ' . e($row['recorder']) ?></td>
                        <td class="number"><?= e(format_money($row['amount'])) ?></td>
                        <td>
                            <?= e(label_of($row['status'])) ?><?= $row['void_reason'] === null ? '' : ': ' . e($row['void_reason']) ?>
                            <?php if ($row['method'] === 'ONLINE' && $row['status'] === 'PENDING'): ?>
                                <form method="post" data-api="<?= e(url('api/payments.php')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="check">
                                    <input type="hidden" name="id" value="<?= e($row['public_id']) ?>">
                                    <button class="plain" type="submit">Check payment</button>
                                </form>
                            <?php endif; ?>
                            <?php if (void_problem($staff, $row) === null): ?>
                                <details>
                                    <summary>Void</summary>
                                    <form method="post" data-api="<?= e(url('api/payments.php')) ?>" data-confirm="Void this payment? What it paid for is undone.">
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
                <?php if (!$list['rows']): ?>
                    <tr><td colspan="6">Nothing found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            <?php pagination($list, $filter); ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
