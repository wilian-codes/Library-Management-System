<?php
// Links by role. A link here never replaces the role check on the page itself.
// Add a page when it exists: 'path' => ['Label', roles that see it ([] = everyone)]. The admin sees all.
// The names start with $nav because a required file shares variables with the page.
$navLinks = [
    'pages/dashboard.php' => ['Dashboard', []],
    'pages/my_card.php' => ['My card', []],
    'pages/desk.php' => ['Desk', ['LIBRARIAN', 'SHELF_ASSISTANT']],
    'pages/pull.php' => ['Pull run', ['LIBRARIAN', 'SHELF_ASSISTANT']],
    'pages/reshelve.php' => ['Reshelve', ['LIBRARIAN', 'SHELF_ASSISTANT']],
    'pages/shelf_checks.php' => ['Shelf checks', ['LIBRARIAN', 'SHELF_ASSISTANT']],
    'pages/penalties.php' => ['Penalties', ['LIBRARIAN']],
    'pages/transactions.php' => ['Transactions', ['LIBRARIAN']],
    'pages/reports.php' => ['Reports', ['LIBRARIAN']],
    'pages/labels.php' => ['Labels', ['LIBRARIAN']],
    'pages/books.php' => ['Books', ['LIBRARIAN']],
    'pages/list.php?list=categories' => ['Categories', ['LIBRARIAN']],
    'pages/list.php?list=authors' => ['Authors', ['LIBRARIAN']],
    'pages/list.php?list=shelves' => ['Shelves', ['LIBRARIAN']],
    'pages/list.php?list=locations' => ['Locations', ['LIBRARIAN']],
    'pages/list.php?list=departments' => ['Departments', ['ADMIN']],
    'pages/list.php?list=plans' => ['Plans', ['ADMIN']],
    'pages/users.php' => ['Users', ['ADMIN']],
    'pages/employees.php' => ['Employees', ['ADMIN']],
    'pages/audit_logs.php' => ['Audit logs', ['ADMIN']],
    'pages/settings.php' => ['Settings', ['ADMIN']],
];
// The simple lists share one page, so its ?list= value is part of the address.
$navHere = $_SERVER['SCRIPT_NAME'] . (is_string($_GET['list'] ?? null) ? "?list={$_GET['list']}" : '');
?>
<nav class="sidebar" aria-label="Main">
    <?php foreach ($navLinks as $navPath => [$navLabel, $navRoles]): ?>
        <?php if (!$navRoles || $viewer['role'] === 'ADMIN' || in_array($viewer['role'], $navRoles, true)): ?>
            <a href="<?= e(url($navPath)) ?>"<?= $navHere === url($navPath) ? ' aria-current="page"' : '' ?>><?= e($navLabel) ?></a>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>
