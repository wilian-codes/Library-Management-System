<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/employees.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

require_role('ADMIN');

$search = query_text('search');
$list = list_employees($search, query_page());

$title = 'Employees';
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1>Employees</h1>
                <p class="muted">A mock list. Sign-ups are checked against it.</p>
            </div>
            <a class="button" href="<?= e(url('pages/employee.php')) ?>">Add an employee</a>
        </section>
        <?php done_message(); ?>
        <form class="filters" method="get">
            <div><?php field('search', 'Name or employee number', $search, required: false); ?></div>
            <button type="submit">Search</button>
        </form>
        <section class="card">
            <table class="data-table" data-server>
                <thead><tr><?php sort_header('Number', 'number'); sort_header('Name', 'name'); sort_header('Department', 'department'); sort_header('Status', 'status'); ?><th>Account</th></tr></thead>
                <tbody>
                <?php foreach ($list['rows'] as $row): ?>
                    <tr>
                        <td><a href="<?= e(url('pages/employee.php?no=' . rawurlencode($row['employee_no']))) ?>"><?= e($row['employee_no']) ?></a></td>
                        <td><?= e("{$row['first_name']} {$row['last_name']}") ?></td>
                        <td><?= e($row['department']) ?></td>
                        <td><?= $row['is_active'] ? 'Active' : 'Inactive' ?></td>
                        <td><?php if ($row['public_id'] !== null): ?><a href="<?= e(url("pages/user.php?id={$row['public_id']}")) ?>">Open</a><?php else: ?>None<?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$list['rows']): ?>
                    <tr><td colspan="5">Nobody found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            <?php pagination($list, ['search' => $search]); ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
