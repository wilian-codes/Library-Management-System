<?php
// Opened from the reset email. The link is only used up when a new password is saved.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/accounts.php';
require __DIR__ . '/../components/field.php';

$given = $_POST['token'] ?? $_GET['token'] ?? '';
$token = is_string($given) ? $given : '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_is_valid()) {
        $message = 'This page expired. Please try again.';
    } else {
        $message = password_problem($_POST['password'] ?? null, $_POST['password_repeat'] ?? null)
            ?? reset_password($token, $_POST['password']);

        if ($message === null) {
            end_session();
            redirect('auth/login.php?reset=1');
        }
    }
}

$works = token_user($token, TOKEN_RESET) !== null;

$title = 'New password';
require __DIR__ . '/../components/header.php';
?>
<main class="card narrow">
    <h1>New password</h1>
    <?php if ($message !== '' || !$works): ?>
        <p class="alert" role="alert"><?= e($message !== '' ? $message : 'This link is wrong, used or expired. Ask for a new one.') ?></p>
    <?php endif; ?>
    <?php if ($works): ?>
        <form method="post" action="<?= e(url('auth/reset_password.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <?php
            field('password', 'New password (at least ' . setting_int('password_min_length') . ' characters)', '', null, 'password', 'new-password', 72);
            field('password_repeat', 'New password again', '', null, 'password', 'new-password', 72);
            ?>
            <button type="submit">Save</button>
        </form>
    <?php else: ?>
        <p><a href="<?= e(url('auth/forgot_password.php')) ?>">Ask for a new link</a></p>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../components/footer.php'; ?>
