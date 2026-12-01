<?php
// Page top. Set $title before requiring this file.
$viewer = current_user();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | <?= e(setting('library_name')) ?></title>
    <link rel="stylesheet" href="<?= e(url('styles/app.css')) ?>">
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e(url('index.php')) ?>"><?= e(setting('library_name')) ?></a>
    <?php if ($viewer !== null): ?>
        <form method="post" action="<?= e(url('auth/logout.php')) ?>">
            <?= csrf_field() ?>
            <a href="<?= e(url('pages/dashboard.php')) ?>"><?= e($viewer['first_name']) ?>'s dashboard</a>
            <button class="plain" type="submit">Log out</button>
        </form>
    <?php else: ?>
        <nav class="toplinks" aria-label="Account">
            <a href="<?= e(url('auth/signup.php')) ?>">Sign up</a>
            <a href="<?= e(url('auth/login.php')) ?>">Log in</a>
        </nav>
    <?php endif; ?>
</header>
