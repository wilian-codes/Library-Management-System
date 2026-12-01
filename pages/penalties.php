<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/payments.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

$staff = require_role('LIBRARIAN');
$types = ['SUSPENSION', 'STRIKE', 'REQUEST_PAUSE', 'REPLACEMENT', 'HR_REFERRAL', 'MEMBERSHIP_CANCELLED'];
$filter = ['search' => query_text('search'), 'status' => query_text('status'), 'type' => query_text('type')];
$list = list_penalties($filter['search'], $filter['status'], $filter['type'], query_page());

/** A small form for one penalty. */
$action = function (int $id, string $name, string $label, string $confirm, array $more = []): void {
    ?>
    <form method="post" data-api="<?= e(url('api/penalties.php')) ?>" data-confirm="<?= e($confirm) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($name) ?>">
        <input type="hidden" name="id" value="<?= e($id) ?>">
        <?php foreach ($more as $field => $value): ?>
            <input type="hidden" name="<?= e($field) ?>" value="<?= e($value) ?>">
        <?php endforeach; ?>
        <?php if ($name === 'waive'): ?>
            <input name="reason" aria-label="Reason" placeholder="Reason" maxlength="500" required>
        <?php endif; ?>
        <button class="plain" type="submit"><?= e($label) ?></button>
    </form>
    <?php
};

$title = 'Penalties';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <h1>Penalties</h1>
        <p class="muted">Only an admin can waive, with a reason, and never their own.</p>
        <?php done_message(); ?>
        <form class="filters" method="get">
            <div><?php field('search', 'Name', $filter['search'], required: false); ?></div>
            <div><?php select_field('status', 'Status', ['' => 'All'] + options_of(['ACTIVE', 'RESOLVED', 'WAIVED']), $filter['status']); ?></div>
            <div><?php select_field('type', 'Type', ['' => 'All'] + options_of($types), $filter['type']); ?></div>
            <button type="submit">Search</button>
        </form>
        <section class="card">
            <table>
                <thead><tr><th>Member</th><th>Penalty</th><th>From</th><th>Until</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($list['rows'] as $row): ?>
                    <?php
                    $canChange = $row['status'] === 'ACTIVE' && !is_own_account($staff, $row['user_id']);
                    $canPay = $row['member_type'] === 'OUTSIDER' && (float) $row['listed_price'] > 0 && setting('allow_lost_book_payment') === '1';
                    ?>
                    <tr>
                        <td><?= e("{$row['first_name']} {$row['last_name']}") ?></td>
                        <td><?= e(label_of($row['type'])) ?><p class="hint"><?= e($row['reason']) ?><?= $row['title'] === null ? '' : ' (' . e($row['call_no']) . ')' ?></p></td>
                        <td><?= e(format_date($row['starts_at'])) ?></td>
                        <td><?= e(format_date($row['ends_at'])) ?></td>
                        <td>
                            <?= e(label_of($row['status'])) ?><?= $row['resolution_note'] === null ? '' : ': ' . e($row['resolution_note']) ?>
                            <?php if ($canChange && ($staff['role'] === 'ADMIN' || $row['type'] === 'REPLACEMENT')): ?>
                                <details>
                                    <summary>Change</summary>
                                    <?php
                                    if ($row['type'] === 'REPLACEMENT') {
                                        $action($row['penalty_id'], 'replaced', 'Replacement received', 'Did you receive and check the replacement book?');
                                        if ($canPay) {
                                            $action($row['penalty_id'], 'paid', 'Paid ' . format_money($row['listed_price']) . ' in cash', 'Did you receive the cash?', ['price' => $row['listed_price']]);
                                        }
                                    }
                                    if ($staff['role'] === 'ADMIN') {
                                        $action($row['penalty_id'], 'waive', 'Waive', 'Waive this penalty?');
                                    }
                                    ?>
                                </details>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$list['rows']): ?>
                    <tr><td colspan="5">Nothing found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            <?php pagination($list, $filter); ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
