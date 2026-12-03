<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/users.php';
require __DIR__ . '/../components/field.php';

$admin = require_role('ADMIN');
$user = find_user(query_text('id'));

if ($user === null) {
    fail(404, 'This account does not exist.');
}

$isOwn = is_own_account($admin, $user['user_id']);
$isOutsider = $user['member_type'] === 'OUTSIDER';
$isInactive = $user['status'] === 'INACTIVE';
$loans = user_loans($user['user_id']);
$penalties = user_penalties($user['user_id']);
$payments = user_payments($user['user_id']);

/** A small form with one button. */
$action = function (string $name, string $label, string $confirm = '', string $class = 'plain') use ($user): void {
    ?>
    <form method="post" data-api="<?= e(url('api/users.php')) ?>"<?= $confirm === '' ? '' : ' data-confirm="' . e($confirm) . '"' ?>>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($name) ?>">
        <input type="hidden" name="id" value="<?= e($user['public_id']) ?>">
        <button class="<?= e($class) ?>" type="submit"><?= e($label) ?></button>
    </form>
    <?php
};

$title = "{$user['first_name']} {$user['last_name']}";
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page auto-grid">
        <div class="page-top"><a class="button light" href="<?= e(url('pages/users.php')) ?>" data-back><?= icon('go') ?>All users</a></div>
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1><?= e($title) ?></h1>
                <p class="muted"><?= e(label_of($user['role'])) ?>, <?= e(label_of($user['status'])) ?></p>
            </div>
        </section>
        <?php done_message('Account'); ?>

        <section class="card">
            <h2>Account</h2>
            <dl>
                <dt>Type</dt><dd><?= e(label_of($user['member_type'])) ?></dd>
                <?php if (!$isOutsider): ?>
                    <dt>Employee</dt><dd><?= e($user['employee_no'] ?? 'Not linked') ?><?= $user['department'] === null ? '' : ', ' . e($user['department']) ?></dd>
                    <dt>Company ID checked</dt><dd><?= e($user['identity_verified_at'] === null ? 'Not yet' : format_date($user['identity_verified_at'])) ?></dd>
                <?php endif; ?>
                <dt>Email verified</dt><dd><?= e($user['email_verified_at'] === null ? 'Not yet' : format_date($user['email_verified_at'])) ?></dd>
                <dt>Last login</dt><dd><?= e($user['last_login_at'] === null ? 'Never' : format_time($user['last_login_at'])) ?></dd>
                <dt>Created</dt><dd><?= e(format_date($user['created_at'])) ?></dd>
            </dl>
        </section>

        <?php if ($isOwn): ?>
            <p class="alert">This is your own account. Another admin must change it.</p>
        <?php else: ?>
            <form class="card form" method="post" data-api="<?= e(url('api/users.php')) ?>">
                <h2>Change</h2>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= e($user['public_id']) ?>">
                <?php
                if ($isOutsider) {
                    field('first_name', 'First name', $user['first_name']);
                    field('last_name', 'Last name', $user['last_name']);
                    field('phone', 'Phone number', (string) $user['phone'], type: 'tel', max: 30);
                }
                field('email', 'Email (a new one must be verified again)', $user['email'], type: 'email', max: 254);
                select_field('role', 'Role', options_of($isOutsider ? ['MEMBER'] : ALL_ROLES), $user['role']);
                ?>
                <?php if (!$isOutsider && $user['employee_no'] !== null): ?>
                    <p>The name comes from the <a href="<?= e(url('pages/employee.php?no=' . rawurlencode($user['employee_no']))) ?>">employee list</a>.</p>
                <?php endif; ?>
                <button type="submit">Save</button>
            </form>
            <section class="card actions">
                <?php
                $isInactive ? $action('activate', 'Activate') : $action('reset', 'Send password reset');
                if (!$isInactive) {
                    $action('deactivate', 'Deactivate', 'Deactivate this account? They are logged out at once.');
                }
                $action('delete', 'Archive', 'Archive this account? It can no longer log in, and its email, phone and employee number become free. It can be restored from Users, Archived.', 'danger');
                ?>
            </section>
        <?php endif; ?>

        <section class="card">
            <h2>Borrowing history</h2>
            <?php if (!$loans): ?>
                <p>Nothing yet.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead><tr><th>Title</th><th>Call number</th><th data-filter>Status</th><th>Borrowed</th><th>Due</th><th>Returned</th></tr></thead>
                    <tbody>
                    <?php foreach ($loans as $row): ?>
                        <tr>
                            <td><?= e($row['title']) ?></td>
                            <td><?= e($row['call_no']) ?></td>
                            <td><?= e(label_of($row['status'])) ?><?= in_array($row['return_condition'], [null, 'OK'], true) ? '' : ', ' . e(strtolower($row['return_condition'])) ?></td>
                            <td><?= e(format_date($row['borrowed_at'])) ?><?= $row['issued_by'] === null ? '' : ' by ' . e($row['issued_by']) ?></td>
                            <td><?= $row['borrowed_at'] === null ? '' : e(format_date($row['due_at'])) ?></td>
                            <td><?= e(format_date($row['returned_at'])) ?><?= $row['received_by'] === null ? '' : ' by ' . e($row['received_by']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <?php if ($penalties): ?>
            <section class="card">
                <h2>Penalties</h2>
                <table class="data-table">
                    <thead><tr><th data-filter>Type</th><th data-filter>Status</th><th>Reason</th><th>From</th><th>Until</th><th data-nosort><span class="unseen">Waive</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($penalties as $row): ?>
                        <tr>
                            <td data-label="Type"><?= e(label_of($row['type'])) ?></td>
                            <td data-label="Status"><span class="badge <?= $row['status'] === 'ACTIVE' ? 'bad' : 'ok' ?>"><?= e(label_of($row['status'])) ?></span></td>
                            <td data-label="Reason"><?= e($row['reason']) ?><?= $row['resolution_note'] === null ? '' : '. ' . e($row['resolution_note']) ?></td>
                            <td data-label="From"><?= e(format_date($row['starts_at'])) ?></td>
                            <td data-label="Until"><?= e(format_date($row['ends_at'])) ?></td>
                            <td>
                                <?php if ($row['status'] === 'ACTIVE' && !$isOwn): ?>
                                    <button class="small-button" type="button" command="show-modal" commandfor="waive_<?= e($row['penalty_id']) ?>" data-open="waive_<?= e($row['penalty_id']) ?>">Waive</button>
                                    <dialog class="sheet" id="waive_<?= e($row['penalty_id']) ?>" aria-labelledby="waive_<?= e($row['penalty_id']) ?>_title">
                                        <h2 id="waive_<?= e($row['penalty_id']) ?>_title">Waive this <?= e(strtolower(label_of($row['type']))) ?>?</h2>
                                        <p class="muted"><?= e($row['reason']) ?></p>
                                        <form method="post" data-api="<?= e(url('api/penalties.php')) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="waive">
                                            <input type="hidden" name="id" value="<?= e($row['penalty_id']) ?>">
                                            <label for="reason_<?= e($row['penalty_id']) ?>">Reason, e.g. a staff mistake shown in the audit log</label>
                                            <textarea id="reason_<?= e($row['penalty_id']) ?>" name="reason" rows="3" maxlength="500" required></textarea>
                                            <div class="sheet-actions">
                                                <button class="plain" type="button" command="close" commandfor="waive_<?= e($row['penalty_id']) ?>" data-close>Go back</button>
                                                <button class="danger-full" type="submit">Waive</button>
                                            </div>
                                        </form>
                                    </dialog>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <?php if ($payments): ?>
            <section class="card">
                <h2>Payments</h2>
                <table class="data-table">
                    <thead><tr><th>Date</th><th>For</th><th>Method</th><th data-filter>Status</th><th class="number">Amount</th></tr></thead>
                    <tbody>
                    <?php foreach ($payments as $row): ?>
                        <tr>
                            <td><?= e(format_date($row['created_at'])) ?></td>
                            <td><?= e(label_of($row['type'])) ?></td>
                            <td><?= e(label_of($row['method'])) ?></td>
                            <td><?= e(label_of($row['status'])) ?><?= $row['void_reason'] === null ? '' : ': ' . e($row['void_reason']) ?></td>
                            <td class="number"><?= e(format_money($row['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
