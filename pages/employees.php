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
    <main>
        <div class="heading">
            <h1>Employees</h1>
            <a class="button" href="<?= e(url('pages/employee.php')) ?>">Add an employee</a>
        </div>
        <p class="muted">A mock list. Sign-ups are checked against it.</p>
        <?php done_message(); ?>
        <form class="filters" method="get">
            <div><?php field('search', 'Name or employee number', $search, required: false); ?></div>
            <button type="submit">Search</button>
        </form>
        <section class="card">
            <table>
                <thead><tr><th>Number</th><th>Name</th><th>Department</th><th>Status</th><th>Account</th></tr></thead>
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
