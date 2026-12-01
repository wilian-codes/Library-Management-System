<?php
// The staff menu. Readers have their links in the top bar.
// Links by role. A link here never replaces the role check on the page itself.
// Add a page when it exists: 'path' => ['Label', icon, roles that see it ([] = everyone)]. The admin sees all.
// The names start with $nav because a required file shares variables with the page.
if ($viewer['role'] === 'MEMBER') {
    return;
}

$navGroups = [
    '' => [
        'index.php' => ['Catalog', 'book', []],
        'pages/dashboard.php' => ['Dashboard', 'home', []],
        'pages/my_card.php' => ['My card', 'card', []],
    ],
    'Daily work' => [
        'pages/desk.php' => ['Desk', 'scan', ['LIBRARIAN', 'SHELF_ASSISTANT']],
        'pages/pull.php' => ['Pull run', 'cart', ['LIBRARIAN', 'SHELF_ASSISTANT']],
        'pages/reshelve.php' => ['Reshelve', 'back', ['LIBRARIAN', 'SHELF_ASSISTANT']],
        'pages/shelf_checks.php' => ['Shelf checks', 'check', ['LIBRARIAN', 'SHELF_ASSISTANT']],
    ],
    'Members and money' => [
        'pages/penalties.php' => ['Penalties', 'alert', ['LIBRARIAN']],
        'pages/transactions.php' => ['Transactions', 'money', ['LIBRARIAN']],
        'pages/list.php?list=plans' => ['Plans', 'tag', ['ADMIN']],
        'pages/reports.php' => ['Reports', 'chart', ['LIBRARIAN']],
    ],
    'Collection' => [
        'pages/books.php' => ['Books', 'book', ['LIBRARIAN']],
        'pages/labels.php' => ['Labels', 'tag', ['LIBRARIAN']],
        'pages/list.php?list=categories' => ['Categories', 'home', ['LIBRARIAN']],
        'pages/list.php?list=authors' => ['Authors', 'pen', ['LIBRARIAN']],
        'pages/list.php?list=shelves' => ['Shelves', 'shelf', ['LIBRARIAN']],
        'pages/list.php?list=locations' => ['Locations', 'pin', ['LIBRARIAN']],
    ],
    'Administration' => [
        'pages/users.php' => ['Users', 'users', ['ADMIN']],
        'pages/employees.php' => ['Employees', 'card', ['ADMIN']],
        'pages/list.php?list=departments' => ['Departments', 'building', ['ADMIN']],
        'pages/audit_logs.php' => ['Audit logs', 'log', ['ADMIN']],
        'pages/settings.php' => ['Settings', 'gear', ['ADMIN']],
    ],
];
// The simple lists share one page, so its ?list= value is part of the address.
$navHere = $_SERVER['SCRIPT_NAME'] . (is_string($_GET['list'] ?? null) ? "?list={$_GET['list']}" : '');
?>
<nav class="sidebar" aria-label="Main">
    <button id="menu_button" type="button" aria-controls="menu" aria-expanded="false"><?= icon('fold') ?>Menu</button>
    <button id="fold_button" type="button" aria-controls="menu" aria-expanded="true" aria-label="Show the menu names"><?= icon('fold') ?><span>Fold the menu</span></button>
    <div id="menu">
    <?php foreach ($navGroups as $navGroup => $navLinks): ?>
        <?php $navSeen = array_filter($navLinks, fn($navLink) => !$navLink[2] || $viewer['role'] === 'ADMIN' || in_array($viewer['role'], $navLink[2], true)); ?>
        <?php if ($navSeen && $navGroup !== ''): ?>
            <h2><?= e($navGroup) ?></h2>
        <?php endif; ?>
        <?php foreach ($navSeen as $navPath => [$navLabel, $navIcon]): ?>
            <a href="<?= e(url($navPath)) ?>"<?= $navHere === url($navPath) ? ' aria-current="page"' : '' ?> title="<?= e($navLabel) ?>"><?= icon($navIcon) ?><span><?= e($navLabel) ?></span></a>
        <?php endforeach; ?>
    <?php endforeach; ?>
    </div>
</nav>
