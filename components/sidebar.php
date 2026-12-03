<?php
// The staff menu, on the side only. Readers have their links in the top bar.
// Links by role. A link here never replaces the role check on the page itself.
// 'path' => ['Label', icon, roles that see it ([] = everyone)]. The admin is IT: users, policies and audit logs.
// The names start with $nav because a required file shares variables with the page.
if ($viewer['role'] === 'MEMBER') {
    return;
}

$navGroups = [
    '' => [
        'pages/dashboard.php' => ['Dashboard', 'home', []],
    ],
    'Library work' => [
        'pages/desk.php' => ['Desk', 'scan', ['LIBRARIAN', 'SHELF_ASSISTANT']],
        'pages/requests.php' => ['Requests', 'cart', ['LIBRARIAN', 'SHELF_ASSISTANT']],
        'pages/reshelve.php' => ['Reshelve', 'back', ['LIBRARIAN', 'SHELF_ASSISTANT']],
        'pages/shelf_checks.php' => ['Shelf checks', 'check', ['LIBRARIAN', 'SHELF_ASSISTANT']],
        'pages/reports.php' => ['Reports', 'chart', ['LIBRARIAN', 'SHELF_ASSISTANT']],
    ],
    'Members and money' => [
        'pages/members.php' => ['Members', 'users', ['LIBRARIAN']],
        'pages/transactions.php' => ['Transactions', 'money', ['LIBRARIAN']],
    ],
    'Collection' => [
        'pages/books.php' => ['Books', 'book', ['LIBRARIAN']],
        'pages/labels.php' => ['Labels', 'tag', ['LIBRARIAN']],
        'pages/list.php?list=categories' => ['Categories', 'home', ['LIBRARIAN']],
        'pages/list.php?list=shelves' => ['Shelves', 'shelf', ['LIBRARIAN']],
    ],
    'Administration' => [
        'pages/users.php' => ['Users', 'users', ['ADMIN']],
        'pages/employees.php' => ['Employees', 'card', ['ADMIN']],
        'pages/list.php?list=departments' => ['Departments', 'building', ['ADMIN']],
        'pages/list.php?list=plans' => ['Plans', 'tag', ['ADMIN']],
        'pages/settings.php' => ['Policies', 'gear', ['ADMIN']],
        'pages/audit_logs.php' => ['Audit logs', 'log', ['ADMIN']],
    ],
    // Staff are employees too, so they borrow like any member.
    'Customer' => [
        'pages/catalog.php' => ['Browse and borrow', 'find', []],
        'pages/history.php' => ['My borrowing', 'history', []],
        'pages/my_card.php' => ['My card', 'card', []],
    ],
];
// The simple lists share one page, so its ?list= value is part of the address.
$navHere = $_SERVER['SCRIPT_NAME'] . (is_string($_GET['list'] ?? null) ? "?list={$_GET['list']}" : '');
$navInitial = mb_strtoupper(mb_substr($viewer['first_name'], 0, 1));
?>
<nav class="sidebar" aria-label="Main">
    <div class="side-top">
        <a class="brand" href="<?= e(url('pages/dashboard.php')) ?>"><span class="mark"><?= icon('book') ?></span><span><?= e(setting('library_name')) ?></span></a>
        <button id="menu_button" type="button" aria-controls="menu" aria-expanded="false"><?= icon('menu') ?><span class="unseen">Menu</span></button>
    </div>
    <div id="menu">
        <button id="fold_button" type="button" aria-controls="menu" aria-expanded="true" aria-label="Show the menu names"><?= icon('fold') ?><span>Fold the menu</span></button>
        <?php foreach ($navGroups as $navGroup => $navLinks): ?>
            <?php $navSeen = array_filter($navLinks, fn($navLink) => !$navLink[2] || in_array($viewer['role'], $navLink[2], true)); ?>
            <?php if ($navSeen && $navGroup !== ''): ?>
                <h2><?= e($navGroup) ?></h2>
            <?php endif; ?>
            <?php foreach ($navSeen as $navPath => [$navLabel, $navIcon]): ?>
                <a href="<?= e(url($navPath)) ?>"<?= $navHere === url($navPath) ? ' aria-current="page"' : '' ?> title="<?= e($navLabel) ?>"><?= icon($navIcon) ?><span><?= e($navLabel) ?></span></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <form class="side-person" method="post" action="<?= e(url('auth/logout.php')) ?>">
            <?= csrf_field() ?>
            <a class="person" href="<?= e(url('pages/profile.php')) ?>" title="My profile"<?= $navHere === url('pages/profile.php') ? ' aria-current="page"' : '' ?>>
                <span class="avatar" aria-hidden="true"><?= e($navInitial) ?></span>
                <span><strong><?= e($viewer['first_name']) ?>'s profile</strong><small><?= e(label_of($viewer['role'])) ?> · <?= e(date('D, M j')) ?></small></span>
            </a>
            <button class="side-logout" type="submit" title="Log out"><?= icon('back') ?><span>Log out</span></button>
        </form>
    </div>
</nav>
