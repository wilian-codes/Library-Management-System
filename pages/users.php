<?php
// User management, for the admin. Everything happens in boxes on this page: add, change, deactivate, archive and restore.
// The account's own page (pages/user.php) keeps its full borrowing, penalty and payment history.
require __DIR__ . '/../services/bootstrap.php';
require_once __DIR__ . '/../services/users.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

$admin = require_role('ADMIN');

$isArchived = query_text('show') === 'archived';
$filter = ['show' => $isArchived ? 'archived' : '', 'search' => query_text('search'), 'role' => query_text('role'), 'status' => query_text('status')];
$list = list_users($filter['search'], $filter['role'], $filter['status'], query_page(), $isArchived);
$statusBadge = ['ACTIVE' => 'ok', 'PENDING' => 'wait', 'INACTIVE' => ''];

/** A form with one button, posting to the users API. The answer comes back to this list. */
$button = function (string $action, string $publicId, string $label, string $class, string $confirm = '', string $yes = '', bool $isDanger = false): void {
    ?>
    <form method="post" data-api="<?= e(url('api/users.php')) ?>"<?= $confirm === '' ? '' : ' data-confirm="' . e($confirm) . '"' ?><?= $yes === '' ? '' : ' data-confirm-yes="' . e($yes) . '"' ?><?= $isDanger ? ' data-confirm-danger' : '' ?>>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <input type="hidden" name="id" value="<?= e($publicId) ?>">
        <input type="hidden" name="back" value="list">
        <button class="<?= e($class) ?>" type="submit"><?= e($label) ?></button>
    </form>
    <?php
};

$title = 'Users';
$scripts = ['forms.js', 'user_new.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1>Users</h1>
                <p class="muted">Every account: members and staff. Open one to change it, deactivate it or archive it.</p>
            </div>
            <button type="button" command="show-modal" commandfor="new_user" data-open="new_user"><?= icon('user') ?>Add a user</button>
        </section>
        <?php done_message('Account'); ?>

        <section class="card">
            <div class="section-head">
                <nav class="tabs" aria-label="Show">
                    <a href="<?= e(url('pages/users.php')) ?>"<?= $isArchived ? '' : ' aria-current="page"' ?>>Accounts</a>
                    <a href="<?= e(url('pages/users.php?show=archived')) ?>"<?= $isArchived ? ' aria-current="page"' : '' ?>>Archived</a>
                </nav>
                <form class="filters inline-filters" method="get" role="search">
                    <?php if ($isArchived): ?><input type="hidden" name="show" value="archived"><?php endif; ?>
                    <div><?php field('search', 'Name, email or employee number', $filter['search'], required: false); ?></div>
                    <div><?php select_field('role', 'Role', ['' => 'All'] + options_of(ALL_ROLES), $filter['role']); ?></div>
                    <?php if (!$isArchived): ?>
                        <div><?php select_field('status', 'Status', ['' => 'All'] + options_of(USER_STATUSES), $filter['status']); ?></div>
                    <?php endif; ?>
                    <button type="submit"><?= icon('find') ?>Search</button>
                </form>
            </div>

            <?php if ($isArchived): ?>
                <p class="hint">Archived accounts can't log in, and their email, phone and employee number are free for a new account. Their history stays. Restore brings one back, deactivated.</p>
            <?php endif; ?>

            <?php if (!$list['rows']): ?>
                <div class="empty"><span class="disc"><?= icon('users') ?></span><p>Nobody found.</p></div>
            <?php else: ?>
                <table class="data-table rows-open" data-server>
                    <thead><tr><?php
                        sort_header('Name', 'name'); sort_header('Email', 'email'); sort_header('Role', 'role'); sort_header('Type', 'type');
                        $isArchived ? sort_header('Archived', 'archived') : sort_header('Status', 'status');
                        sort_header('Last login', 'login');
                    ?><th><span class="unseen">Details</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $row): ?>
                        <?php $box = 'user_' . substr(str_replace('-', '', $row['public_id']), 0, 12); ?>
                        <tr>
                            <td data-label="Name"><span class="person-cell"><span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($row['first_name'], 0, 1))) ?></span><strong><?= e("{$row['first_name']} {$row['last_name']}") ?></strong></span></td>
                            <td data-label="Email"><?= e($row['email']) ?></td>
                            <td data-label="Role"><?= e(label_of($row['role'])) ?></td>
                            <td data-label="Type"><?= e(label_of($row['member_type'])) ?><?= $row['employee_no'] === null ? '' : '<small class="note">' . e($row['employee_no']) . '</small>' ?></td>
                            <?php if ($isArchived): ?>
                                <td data-label="Archived"><?= e(format_date($row['deleted_at'])) ?></td>
                            <?php else: ?>
                                <td data-label="Status"><span class="badge <?= e($statusBadge[$row['status']] ?? '') ?>"><?= e(label_of($row['status'])) ?></span></td>
                            <?php endif; ?>
                            <td data-label="Last login"><?= e($row['last_login_at'] === null ? 'Never' : format_date($row['last_login_at'])) ?></td>
                            <td><button class="small-button" type="button" command="show-modal" commandfor="<?= e($box) ?>" data-open="<?= e($box) ?>">Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php pagination($list, $filter); ?>
            <?php endif; ?>
        </section>

        <?php foreach ($list['rows'] as $row): ?>
            <?php
            $box = 'user_' . substr(str_replace('-', '', $row['public_id']), 0, 12);
            $isOwn = is_own_account($admin, $row['user_id']);
            $isOutsider = $row['member_type'] === 'OUTSIDER';
            $isInactive = $row['status'] === 'INACTIVE';
            ?>
            <dialog class="sheet wide" id="<?= e($box) ?>" aria-labelledby="<?= e($box) ?>_title">
                <div class="member-head">
                    <span class="avatar big" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($row['first_name'], 0, 1) . mb_substr($row['last_name'], 0, 1))) ?></span>
                    <div>
                        <h2 id="<?= e($box) ?>_title"><?= e("{$row['first_name']} {$row['last_name']}") ?></h2>
                        <p class="muted"><?= e(label_of($row['role'])) ?> · <?= e(label_of($row['member_type'])) ?><?= $row['employee_no'] === null ? '' : ' ' . e($row['employee_no']) ?></p>
                    </div>
                    <span class="badge <?= e($isArchived ? 'bad' : ($statusBadge[$row['status']] ?? '')) ?>"><?= $isArchived ? 'Archived' : e(label_of($row['status'])) ?></span>
                </div>

                <dl class="sheet-details">
                    <dt>Email verified</dt><dd><?= e($row['email_verified_at'] === null ? 'Not yet' : format_date($row['email_verified_at'])) ?></dd>
                    <dt>Last login</dt><dd><?= e($row['last_login_at'] === null ? 'Never' : format_time($row['last_login_at'])) ?></dd>
                    <dt>Created</dt><dd><?= e(format_date($row['created_at'])) ?></dd>
                    <?php if ($isArchived): ?><dt>Archived</dt><dd><?= e(format_date($row['deleted_at'])) ?></dd><?php endif; ?>
                </dl>

                <?php if ($isArchived): ?>
                    <?php if ($row['anonymized_at'] !== null): ?>
                        <p class="note-box"><?= icon('alert') ?><span>This account was anonymized, so it can't come back.</span></p>
                    <?php endif; ?>
                    <div class="sheet-actions">
                        <button class="plain" type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button>
                        <?php if ($row['anonymized_at'] === null): ?>
                            <?php $button('restore', $row['public_id'], 'Restore', '', 'Restore this account? It comes back deactivated, and only if nobody else uses its email, phone or employee number.', 'Restore'); ?>
                        <?php endif; ?>
                    </div>
                <?php elseif ($isOwn): ?>
                    <p class="note-box"><?= icon('alert') ?><span>This is your own account. Another admin must change it.</span></p>
                    <div class="sheet-actions"><button class="plain" type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button></div>
                <?php else: ?>
                    <form class="form" method="post" data-api="<?= e(url('api/users.php')) ?>">
                        <h3>Change</h3>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" value="<?= e($row['public_id']) ?>">
                        <input type="hidden" name="back" value="list">
                        <?php if ($isOutsider): ?>
                            <div class="pair">
                                <div><label for="<?= e($box) ?>_first">First name</label><input id="<?= e($box) ?>_first" name="first_name" value="<?= e($row['first_name']) ?>" maxlength="100" required></div>
                                <div><label for="<?= e($box) ?>_last">Last name</label><input id="<?= e($box) ?>_last" name="last_name" value="<?= e($row['last_name']) ?>" maxlength="100" required></div>
                            </div>
                            <label for="<?= e($box) ?>_phone">Phone number</label>
                            <input id="<?= e($box) ?>_phone" name="phone" type="tel" value="<?= e((string) $row['phone']) ?>" maxlength="30" required>
                        <?php else: ?>
                            <p class="hint">The name comes from the employee list.</p>
                        <?php endif; ?>
                        <div class="pair">
                            <div><label for="<?= e($box) ?>_email">Email (a new one must be verified again)</label><input id="<?= e($box) ?>_email" name="email" type="email" value="<?= e($row['email']) ?>" maxlength="254" required></div>
                            <div>
                                <label for="<?= e($box) ?>_role">Role</label>
                                <select id="<?= e($box) ?>_role" name="role">
                                    <?php foreach (options_of($isOutsider ? ['MEMBER'] : ALL_ROLES) as $value => $label): ?>
                                        <option value="<?= e($value) ?>"<?= $value === $row['role'] ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <button type="submit">Save changes</button>
                    </form>

                    <div class="sheet-actions user-actions">
                        <?php if ($row['status'] !== 'PENDING'): ?>
                            <a class="button light" href="<?= e(url("pages/member.php?id={$row['public_id']}")) ?>">Full history</a>
                        <?php endif; ?>
                        <a class="button light" href="<?= e(url("pages/user.php?id={$row['public_id']}")) ?>">Account page</a>
                        <?php
                        if ($isInactive) {
                            $button('activate', $row['public_id'], 'Activate', 'plain');
                        } else {
                            $button('reset', $row['public_id'], 'Send password reset', 'plain');
                            $button('deactivate', $row['public_id'], 'Deactivate', 'plain', 'Deactivate this account? They are logged out at once.', 'Deactivate');
                        }
                        $button('delete', $row['public_id'], 'Archive', 'danger', 'Archive this account? It can\'t log in, and its email, phone and employee number become free. Its history stays, and it can be restored from Archived.', 'Archive', true);
                        ?>
                    </div>
                <?php endif; ?>
            </dialog>
        <?php endforeach; ?>

        <dialog class="sheet wide" id="new_user" aria-labelledby="new_user_title">
            <h2 id="new_user_title">Add a user</h2>
            <p class="muted">They get an email with a link to choose their own password. Staff must be LRN employees.</p>
            <form class="form" method="post" data-api="<?= e(url('api/users.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <div class="pair">
                    <div><?php select_field('member_type', 'Type', ['EMPLOYEE' => 'LRN employee', 'OUTSIDER' => 'Not an employee']); ?></div>
                    <div>
                        <label for="new_role">Role</label>
                        <select id="new_role" name="role">
                            <?php foreach (options_of(ALL_ROLES) as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div data-for="EMPLOYEE">
                    <?php field('employee_no', 'Employee number (the name comes from the employee list)', max: 30); ?>
                </div>
                <div data-for="OUTSIDER" hidden>
                    <div class="pair">
                        <div><?php field('first_name', 'First name'); ?></div>
                        <div><?php field('last_name', 'Last name'); ?></div>
                    </div>
                    <?php field('phone', 'Phone number', type: 'tel', max: 30); ?>
                </div>
                <?php field('email', 'Email', type: 'email', max: 254); ?>
                <div class="sheet-actions">
                    <button class="plain" type="button" command="close" commandfor="new_user" data-close>Cancel</button>
                    <button type="submit">Add</button>
                </div>
            </form>
        </dialog>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
