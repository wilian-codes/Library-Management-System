<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/users.php';
require __DIR__ . '/../components/field.php';

require_role('ADMIN');

$title = 'Add a user';
$scripts = ['forms.js', 'user_new.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page auto-grid">
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1>Add a user</h1>
                <p class="muted">They get an email with a link to choose their own password.</p>
            </div>
        </section>
        <form class="card form" method="post" data-api="<?= e(url('api/users.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <?php
            select_field('member_type', 'Type', ['EMPLOYEE' => 'LRN employee', 'OUTSIDER' => 'Not an employee']);
            select_field('role', 'Role', options_of(ALL_ROLES));
            ?>
            <div data-for="EMPLOYEE">
                <?php field('employee_no', 'Employee number', max: 30); ?>
            </div>
            <div data-for="OUTSIDER" hidden>
                <?php
                field('first_name', 'First name');
                field('last_name', 'Last name');
                field('phone', 'Phone number', type: 'tel', max: 30);
                ?>
            </div>
            <?php field('email', 'Email', type: 'email', max: 254); ?>
            <button type="submit">Add</button>
            <a href="<?= e(url('pages/users.php')) ?>">Cancel</a>
        </form>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
