<?php
// Opened from the verification email. Opening it changes nothing, so email scanners can't use up the link.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/accounts.php';
require __DIR__ . '/../components/field.php';

$given = $_POST['token'] ?? $_GET['token'] ?? '';
$token = is_string($given) ? $given : '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $message = csrf_is_valid() ? verify_email($token, $password) : 'This page expired. Please try again.';

    if ($message === null) {
        redirect('auth/login.php?verified=1');
    }
}

$works = token_user($token, TOKEN_VERIFY) !== null;

$title = 'Verify your email';
require __DIR__ . '/../components/header.php';
?>
<main class="card narrow">
    <h1>Verify your email</h1>
    <?php if ($message !== '' || !$works): ?>
        <p class="alert" role="alert"><?= e($message !== '' ? $message : 'This link is wrong, used or expired. Log in to get a new one.') ?></p>
    <?php endif; ?>
    <?php if ($works): ?>
        <form method="post" action="<?= e(url('auth/verify_email.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <?php field('password', 'The password you chose at sign-up', '', null, 'password', 'current-password', 72); ?>
            <button type="submit">Verify</button>
        </form>
        <p><a href="<?= e(url('auth/forgot_password.php')) ?>">I forgot it, or I did not choose it</a></p>
    <?php else: ?>
        <p><a href="<?= e(url('auth/login.php')) ?>">Log in</a></p>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../components/footer.php'; ?>
