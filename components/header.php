<?php
// Page top. Set $title before requiring this file. Guests and readers get the full-width top bar, staff get a side menu.
// A required file shares variables with the page, so ours start with $top or $nav ($viewer is for everyone).
require_once __DIR__ . '/icons.php';

$viewer = current_user();
$topIsStaff = $viewer !== null && $viewer['role'] !== 'MEMBER';
$topLogo = $topIsStaff ? null : brand_image('logo.png');
$topLinks = $viewer === null
    ? ['index.php' => 'Home', 'pages/catalog.php' => 'Browse', 'index.php#how' => 'How it works', 'index.php#visit' => 'Visit']
    : ['index.php' => 'Home', 'pages/dashboard.php' => 'Dashboard', 'pages/history.php' => 'My borrowing', 'pages/my_card.php' => 'My card'];
if ($viewer !== null && $viewer['needs_membership']) {
    $topLinks['pages/membership.php'] = 'Membership';
}
$topHere = fn(string $path): bool => !str_contains($path, '#') && $_SERVER['SCRIPT_NAME'] === url($path);
$topInitial = $viewer === null ? '' : mb_strtoupper(mb_substr($viewer['first_name'], 0, 1));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | <?= e(setting('library_name')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('styles/app.css')) ?>">
    <script src="<?= e(asset('scripts/ui.js')) ?>" defer></script>
    <?php if ($topIsStaff): ?>
        <script src="<?= e(asset('scripts/menu.js')) ?>" defer></script>
    <?php endif; ?>
</head>
<body class="<?= $viewer === null ? 'guest' : ($topIsStaff ? 'staff' : 'reader') ?>">
<?php if (!$topIsStaff): ?>
<?php // Staff have no top bar: everything is in the side menu (components/sidebar.php). ?>
<header class="glass">
    <a class="brand" href="<?= e(url('index.php')) ?>">
        <?php if ($topLogo !== null): ?>
            <img src="<?= e($topLogo) ?>" width="1024" height="138" alt="<?= e(setting('library_name')) ?>">
        <?php else: ?>
            <span class="mark"><?= icon('book') ?></span><span><?= e(setting('library_name')) ?></span>
        <?php endif; ?>
    </a>
    <button class="nav-button" id="nav_button" type="button" aria-expanded="false" aria-controls="nav_panel"><?= icon('menu') ?><span class="unseen">Menu</span></button>
    <div class="nav-panel" id="nav_panel">
        <button class="nav-close" id="nav_close" type="button"><?= icon('close') ?><span class="unseen">Close the menu</span></button>
        <nav class="navlinks" aria-label="Main">
            <?php foreach ($topLinks as $topPath => $topLabel): ?>
                <a href="<?= e(url($topPath)) ?>"<?= $topHere($topPath) ? ' aria-current="page"' : '' ?>><?= e($topLabel) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if ($viewer === null): ?>
            <div class="nav-end">
                <a class="button ghost" href="<?= e(url('auth/login.php')) ?>">Log in</a>
                <a class="button pink" href="<?= e(url('auth/signup.php')) ?>">Sign up</a>
            </div>
        <?php else: ?>
            <form class="nav-end" method="post" action="<?= e(url('auth/logout.php')) ?>">
                <?= csrf_field() ?>
                <a class="person" href="<?= e(url('pages/profile.php')) ?>"<?= $topHere('pages/profile.php') ? ' aria-current="page"' : '' ?>><span class="avatar" aria-hidden="true"><?= e($topInitial) ?></span><span><?= e($viewer['first_name']) ?>'s profile</span></a>
                <button class="button ghost" type="submit">Log out</button>
            </form>
        <?php endif; ?>
    </div>
</header>
<?php endif; ?>
