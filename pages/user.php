<?php
// An account, for the admin: its details, changes, activation, password reset and archiving.
// Its library history (borrowing, penalties, payments) is on the member page, pages/member.php.
require __DIR__ . '/../services/bootstrap.php';
require_once __DIR__ . '/../services/users.php';
require __DIR__ . '/../components/field.php';

$admin = require_role('ADMIN');
$user = find_user(query_text('id'));

if ($user === null) {
    fail(404, 'This account does not exist.');
}

$isOwn = is_own_account($admin, $user['user_id']);
$isOutsider = $user['member_type'] === 'OUTSIDER';
$isInactive = $user['status'] === 'INACTIVE';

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
            <h2>Library history</h2>
            <?php if ($user['status'] === 'PENDING'): ?>
                <p class="muted">The email is not verified yet, so there is nothing to show.</p>
            <?php else: ?>
                <p class="muted">Everything they borrowed, every penalty (and waiving one), and their payments are on the member page, the same one librarians use.</p>
                <a class="button" href="<?= e(url('pages/member.php?id=' . rawurlencode($user['public_id']))) ?>"><?= icon('history') ?>Open the member page</a>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
