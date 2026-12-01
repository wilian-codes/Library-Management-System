<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/accounts.php';
require __DIR__ . '/../components/field.php';

$message = '';
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = clean_text($_POST['email'] ?? '');

    if (!csrf_is_valid()) {
        $message = 'This page expired. Please try again.';
    } elseif ($email === '' || mb_strlen($email) > 254) {
        $message = 'Enter your email.';
    } else {
        after_response(fn() => request_reset($email));   // a known email must not take longer
        $done = true;
    }
}

$title = 'Forgot password';
require __DIR__ . '/../components/header.php';
?>
<main class="card narrow">
    <h1>Forgot password</h1>
    <?php if ($done): ?>
        <p>If that email has an account, we sent a link to choose a new password. It works for <?= e(setting_int('reset_link_minutes')) ?> minutes.</p>
    <?php else: ?>
        <?php if ($message !== ''): ?>
            <p class="alert" role="alert"><?= e($message) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('auth/forgot_password.php')) ?>">
            <?= csrf_field() ?>
            <?php field('email', 'Email', '', null, 'email', 'username', 254); ?>
            <button type="submit">Send the link</button>
        </form>
    <?php endif; ?>
    <p><a href="<?= e(url('auth/login.php')) ?>">Back to log in</a></p>
</main>
<?php require __DIR__ . '/../components/footer.php'; ?>
