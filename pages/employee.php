<?php
// Adds an employee, or changes one when ?no=... is given.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/employees.php';
require __DIR__ . '/../components/field.php';

require_role('ADMIN');

$number = query_text('no');
$employee = $number === '' ? null : find_employee($number);

if ($number !== '' && $employee === null) {
    fail(404, 'This employee does not exist.');
}

$title = $employee === null ? 'Add an employee' : "{$employee['first_name']} {$employee['last_name']}";
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page auto-grid">
        <div class="page-top"><a class="button light" href="<?= e(url('pages/employees.php')) ?>" data-back><?= icon('go') ?>All employees</a></div>
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1><?= e($title) ?></h1>
            </div>
        </section>
        <form class="card form" method="post" data-api="<?= e(url('api/employees.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $employee === null ? 'create' : 'update' ?>">
            <input type="hidden" name="current_no" value="<?= e($employee['employee_no'] ?? '') ?>">
            <?php
            field('employee_no', 'Employee number', $employee['employee_no'] ?? '', max: 30);
            field('first_name', 'First name', $employee['first_name'] ?? '');
            field('last_name', 'Last name', $employee['last_name'] ?? '');
            select_field('department_id', 'Department', department_options(), (string) ($employee['department_id'] ?? ''));
            ?>
            <label class="check"><input type="checkbox" name="is_active" value="1"<?= $employee === null || $employee['is_active'] ? ' checked' : '' ?>> Active (an inactive employee can't sign up or borrow)</label>
            <button type="submit">Save</button>
        </form>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
