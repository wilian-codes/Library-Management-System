<?php
// Page top. Set $title before requiring this file. Guests and readers get a top bar, staff get a side menu.
// A required file shares variables with the page, so ours start with $top or $nav ($viewer is for everyone).
require_once __DIR__ . '/icons.php';

$viewer = current_user();
$topIsStaff = $viewer !== null && $viewer['role'] !== 'MEMBER';
$topLogo = $viewer === null ? brand_image('logo.png') : null;
$topLinks = [
    'index.php' => ['Catalog', 'book'],
    'pages/dashboard.php' => ['Dashboard', 'home'],
    'pages/my_card.php' => ['My card', 'card'],
];
if ($viewer !== null && $viewer['needs_membership']) {
    $topLinks['pages/membership.php'] = ['Membership', 'money'];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | <?= e(setting('library_name')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('styles/app.css')) ?>">
    <?php if ($topIsStaff): ?>
        <script src="<?= e(asset('scripts/menu.js')) ?>" defer></script>
    <?php endif; ?>
</head>
<body class="<?= $viewer === null ? 'guest' : ($topIsStaff ? 'staff' : 'reader') ?>">
<header class="topbar">
    <a class="brand" href="<?= e(url('index.php')) ?>">
        <?php if ($topLogo !== null): ?>
            <img src="<?= e($topLogo) ?>" width="1024" height="138" alt="<?= e(setting('library_name')) ?>"><span aria-hidden="true">Library</span>
        <?php else: ?>
            <span class="mark"><?= icon('book') ?></span><span><?= e(setting('library_name')) ?></span>
        <?php endif; ?>
    </a>
    <?php if ($viewer === null): ?>
        <nav class="toplinks" aria-label="Main">
            <a href="<?= e(url('index.php#books')) ?>">Books</a>
            <a href="<?= e(url('index.php#how')) ?>">How it works</a>
            <a href="<?= e(url('index.php#visit')) ?>">Visit</a>
            <a href="<?= e(url('auth/login.php')) ?>">Log in</a>
        </nav>
        <a class="button pink" href="<?= e(url('auth/signup.php')) ?>">Sign up</a>
    <?php else: ?>
        <?php if (!$topIsStaff): ?>
            <nav class="pills" aria-label="Main">
                <?php foreach ($topLinks as $navPath => [$navLabel, $navIcon]): ?>
                    <a href="<?= e(url($navPath)) ?>"<?= $_SERVER['SCRIPT_NAME'] === url($navPath) ? ' aria-current="page"' : '' ?>><?= icon($navIcon) ?><?= e($navLabel) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <form method="post" action="<?= e(url('auth/logout.php')) ?>">
            <?= csrf_field() ?>
            <span class="chip date"><?= icon('clock') ?><?= e(date('D, M j')) ?></span>
            <a class="person" href="<?= e(url('pages/dashboard.php')) ?>" title="<?= e($viewer['first_name']) ?>'s dashboard"><span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($viewer['first_name'], 0, 1))) ?></span><span><?= e($viewer['first_name']) ?>'s dashboard</span></a>
            <button class="plain" type="submit">Log out</button>
        </form>
    <?php endif; ?>
</header>
