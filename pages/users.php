<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/users.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

require_role('ADMIN');

$filter = ['search' => query_text('search'), 'role' => query_text('role'), 'status' => query_text('status')];
$list = list_users($filter['search'], $filter['role'], $filter['status'], query_page());

$title = 'Users';
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1>Users</h1>
            </div>
            <a class="button" href="<?= e(url('pages/user_new.php')) ?>">Add a user</a>
        </section>
        <?php done_message(); ?>
        <form class="filters" method="get">
            <div><?php field('search', 'Name, email or employee number', $filter['search'], required: false); ?></div>
            <div><?php select_field('role', 'Role', ['' => 'All'] + options_of(ALL_ROLES), $filter['role']); ?></div>
            <div><?php select_field('status', 'Status', ['' => 'All'] + options_of(USER_STATUSES), $filter['status']); ?></div>
            <button type="submit">Search</button>
        </form>
        <section class="card">
            <table class="data-table" data-server>
                <thead><tr><?php sort_header('Name', 'name'); sort_header('Email', 'email'); sort_header('Role', 'role'); sort_header('Type', 'type'); sort_header('Status', 'status'); ?></tr></thead>
                <tbody>
                <?php foreach ($list['rows'] as $row): ?>
                    <tr>
                        <td><a href="<?= e(url("pages/user.php?id={$row['public_id']}")) ?>"><?= e("{$row['first_name']} {$row['last_name']}") ?></a></td>
                        <td><?= e($row['email']) ?></td>
                        <td><?= e(label_of($row['role'])) ?></td>
                        <td><?= e(label_of($row['member_type'])) ?><?= $row['employee_no'] === null ? '' : ' ' . e($row['employee_no']) ?></td>
                        <td><?= e(label_of($row['status'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$list['rows']): ?>
                    <tr><td colspan="5">Nobody found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            <?php pagination($list, $filter); ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
