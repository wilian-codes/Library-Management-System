<?php
// The mock HR list. Every employee opens a details box (their place on the list, their library account, a Change form).
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/employees.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

require_role('ADMIN');

$search = query_text('search');
$show = array_key_exists(query_text('show'), EMPLOYEE_FILTERS) ? query_text('show') : '';
$list = list_employees($search, query_page(), $show);
$counts = employee_filter_counts($search);
$departments = department_options();

$initials = fn(array $row): string => mb_strtoupper(mb_substr($row['first_name'], 0, 1) . mb_substr($row['last_name'], 0, 1));

/** The employee's library account in a few words, with a badge colour. */
$accountText = function (array $row): array {
    if ($row['public_id'] === null) {
        return ['No account', ''];
    }
    $kind = $row['role'] === 'MEMBER' ? 'Member' : label_of($row['role']);

    return match ($row['account_status']) {
        'ACTIVE' => [$kind, 'ok'],
        'PENDING' => ["$kind, not verified", 'wait'],
        default => ["$kind, deactivated", 'bad'],
    };
};

/** The Add and Change form fields. The same form is in every box, so the ids start with $prefix. */
$fields = function (?array $employee, string $prefix) use ($departments): void {
    field('employee_no', 'Employee number', $employee['employee_no'] ?? '', max: 30, id: "{$prefix}_no");
    echo '<div class="form-pair"><div>';
    field('first_name', 'First name', $employee['first_name'] ?? '', id: "{$prefix}_first");
    echo '</div><div>';
    field('last_name', 'Last name', $employee['last_name'] ?? '', id: "{$prefix}_last");
    echo '</div></div>';
    select_field('department_id', 'Department', $departments, (string) ($employee['department_id'] ?? ''), "{$prefix}_department");
    check_field('is_active', 'Active (an inactive employee can\'t sign up or borrow)', $employee === null || (bool) $employee['is_active'], "{$prefix}_active");
};

$title = 'Employees';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1>Employees</h1>
                <p class="muted">A mock HR list. Employee sign-ups are checked against it: the number, the last name, and that the employee is active.</p>
            </div>
            <button type="button" command="show-modal" commandfor="new_employee" data-open="new_employee"><?= icon('pen') ?>Add an employee</button>
        </section>
        <?php done_message('Employee'); ?>

        <section class="card">
            <div class="section-head">
                <nav class="tabs" aria-label="Show">
                    <?php foreach (EMPLOYEE_FILTERS as $name => $label): ?>
                        <a href="<?= e(url('pages/employees.php') . '?' . http_build_query(array_filter(['show' => $name, 'search' => $search]))) ?>"<?= $show === $name ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="count-pill"><?= e($counts[$name]) ?></span></a>
                    <?php endforeach; ?>
                </nav>
                <form class="search" method="get" role="search">
                    <?= icon('find') ?>
                    <label class="unseen" for="search">Name or employee number</label>
                    <input id="search" name="search" type="search" value="<?= e($search) ?>" maxlength="100" placeholder="Name or employee number">
                    <?php if ($show !== ''): ?><input type="hidden" name="show" value="<?= e($show) ?>"><?php endif; ?>
                    <button type="submit">Search</button>
                </form>
            </div>

            <?php if (!$list['rows']): ?>
                <div class="empty"><span class="disc"><?= icon('users') ?></span><p>Nobody found.</p></div>
            <?php else: ?>
                <table class="data-table rows-open" data-server>
                    <thead><tr><?php sort_header('Employee', 'name'); sort_header('Number', 'number'); sort_header('Department', 'department'); sort_header('Status', 'status'); ?><th>Library account</th><th><span class="unseen">Details</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $row): ?>
                        <?php [$accountLabel, $accountColour] = $accountText($row); ?>
                        <tr>
                            <td data-label="Employee"><span class="person-cell"><span class="avatar" aria-hidden="true"><?= e($initials($row)) ?></span><strong><?= e("{$row['first_name']} {$row['last_name']}") ?></strong></span></td>
                            <td data-label="Number"><span class="call"><?= e($row['employee_no']) ?></span></td>
                            <td data-label="Department"><?= e($row['department']) ?></td>
                            <td data-label="Status"><span class="badge <?= $row['is_active'] ? 'ok' : 'bad' ?>"><?= $row['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td data-label="Library account"><span class="badge <?= e($accountColour) ?>"><?= e($accountLabel) ?></span></td>
                            <td class="row-end"><button class="small-button" type="button" command="show-modal" commandfor="employee_<?= e($row['employee_id']) ?>" data-open="employee_<?= e($row['employee_id']) ?>"><?= icon('go') ?>Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <?php pagination($list, ['search' => $search, 'show' => $show]); ?>
        </section>

        <?php foreach ($list['rows'] as $row): ?>
            <?php $box = "employee_{$row['employee_id']}"; [$accountLabel, $accountColour] = $accountText($row); ?>
            <dialog class="sheet wide" id="<?= e($box) ?>" aria-labelledby="<?= e($box) ?>_title">
                <div class="sheet-head">
                    <span class="avatar big" aria-hidden="true"><?= e($initials($row)) ?></span>
                    <div>
                        <p class="eyebrow">Employee</p>
                        <h2 id="<?= e($box) ?>_title"><?= e("{$row['first_name']} {$row['last_name']}") ?></h2>
                        <p class="muted"><?= e($row['employee_no']) ?> · <?= e($row['department']) ?></p>
                    </div>
                    <span class="badge big <?= $row['is_active'] ? 'ok' : 'bad' ?>"><?= $row['is_active'] ? 'Active' : 'Inactive' ?></span>
                </div>

                <div class="stat-tiles">
                    <div><strong><?= $row['public_id'] === null ? 'No' : 'Yes' ?></strong><span>Library account</span></div>
                    <div><strong><?= e($row['books_out']) ?></strong><span>Books out now</span></div>
                    <div class="<?= $row['public_id'] !== null && $row['identity_verified_at'] === null ? 'is-warn' : '' ?>"><strong><?= $row['identity_verified_at'] === null ? 'Not yet' : 'Yes' ?></strong><span>Company ID checked</span></div>
                </div>

                <div class="detail-grid">
                    <div>
                        <h3>On the HR list</h3>
                        <dl class="sheet-details">
                            <dt>Employee no.</dt><dd><?= e($row['employee_no']) ?></dd>
                            <dt>Department</dt><dd><?= e($row['department']) ?></dd>
                            <dt>Status</dt><dd><?= $row['is_active'] ? 'Active, can sign up and borrow' : 'Inactive, can\'t sign up or borrow' ?></dd>
                            <dt>Added</dt><dd><?= e(format_date($row['created_at'])) ?></dd>
                        </dl>
                    </div>
                    <div>
                        <h3>Library account</h3>
                        <?php if ($row['public_id'] === null): ?>
                            <p class="muted-small">No account yet. They can sign up with this employee number and their last name.</p>
                        <?php else: ?>
                            <dl class="sheet-details">
                                <dt>Account</dt><dd><span class="badge <?= e($accountColour) ?>"><?= e($accountLabel) ?></span></dd>
                                <dt>Since</dt><dd><?= e(format_date($row['account_created_at'])) ?></dd>
                                <dt>Last login</dt><dd><?= e($row['last_login_at'] === null ? 'Never' : format_time($row['last_login_at'])) ?></dd>
                                <dt>ID checked</dt><dd><?= e($row['identity_verified_at'] === null ? 'Not yet, at their first checkout' : format_date($row['identity_verified_at'])) ?></dd>
                            </dl>
                        <?php endif; ?>
                    </div>
                </div>

                <form class="form" id="<?= e($box) ?>_form" method="post" data-api="<?= e(url('api/employees.php')) ?>">
                    <h3>Change</h3>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="current_no" value="<?= e($row['employee_no']) ?>">
                    <?php $fields($row, $box); ?>
                    <?php if ($row['public_id'] !== null): ?><p class="hint">A new name is also shown on their library account.</p><?php endif; ?>
                </form>
                <div class="sheet-foot">
                    <?php if ($row['public_id'] !== null): ?>
                        <a class="button light push-left" href="<?= e(url("pages/user.php?id={$row['public_id']}")) ?>"><?= icon('users') ?>Open the account</a>
                    <?php endif; ?>
                    <button class="plain" type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button>
                    <button type="submit" form="<?= e($box) ?>_form"><?= icon('check') ?>Save changes</button>
                </div>
            </dialog>
        <?php endforeach; ?>

        <dialog class="sheet wide" id="new_employee" aria-labelledby="new_employee_title">
            <div class="sheet-head">
                <span class="avatar big" aria-hidden="true"><?= icon('users') ?></span>
                <div>
                    <p class="eyebrow">Employees</p>
                    <h2 id="new_employee_title">Add an employee</h2>
                    <p class="muted">Mock data only: never a real name or a real employee number.</p>
                </div>
            </div>
            <form class="form" method="post" data-api="<?= e(url('api/employees.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <?php $fields(null, 'new'); ?>
                <div class="sheet-foot">
                    <button class="plain" type="button" command="close" commandfor="new_employee" data-close>Cancel</button>
                    <button type="submit"><?= icon('check') ?>Add</button>
                </div>
            </form>
        </dialog>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
