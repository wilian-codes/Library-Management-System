<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/accounts.php';

if (current_user() !== null) {
    redirect('pages/dashboard.php');
}

$message = isset($_GET['expired']) ? 'You were logged out because the page was left open.' : '';
$goodNews = match (true) {
    isset($_GET['verified']) => 'Your email is verified. You can log in now.',
    isset($_GET['reset']) => 'Your password was changed. Log in with the new one.',
    default => '',
};
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $goodNews = '';
    // A form can send arrays. Only text is accepted.
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!csrf_is_valid()) {
        $message = 'This page expired. Please try again.';
    } elseif ($email === '' || $password === '' || mb_strlen($email) > 254) {
        $message = 'Enter your email and password.';
    } else {
        $login = attempt_login($email, $password);

        if ($login['result'] === LOGIN_OK) {
            log_in_session($login['user_id']);
            redirect('pages/dashboard.php');
        }

        // The password was right, so it is safe to send a new code and open the code page.
        if ($login['result'] === LOGIN_PENDING) {
            send_verification($login['user_id'], $email);
            $_SESSION['verify_email'] = $email;
            redirect('auth/verify_email.php?sent=1');
        }

        $message = match ($login['result']) {
            LOGIN_INACTIVE => 'This account is not active. Ask at the library desk.',
            default => 'The email or password is wrong, or there were too many tries. After '
                . setting_int('login_max_failures') . ' wrong tries, wait ' . setting_int('login_lock_minutes') . ' minutes.',
        };
    }
}

$title = 'Log in';
require __DIR__ . '/../components/header.php';
require __DIR__ . '/../components/auth_side.php';
?>
<main class="auth">
    <?php auth_side('Welcome back.', 'Log in to request books, renew them and see your library card.'); ?>
    <section class="auth-form">
        <h1>Log in</h1>
        <p class="muted">New here? <a href="<?= e(url('auth/signup.php')) ?>">Create an account</a></p>
        <?php if ($goodNews !== ''): ?>
            <p class="good" role="status"><?= e($goodNews) ?></p>
        <?php endif; ?>
        <?php if ($message !== ''): ?>
            <p class="alert" role="alert"><?= icon('alert') ?><span><?= e($message) ?></span></p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('auth/login.php')) ?>">
            <?= csrf_field() ?>
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="<?= e($email) ?>" maxlength="254" autocomplete="username" required autofocus>
            <div class="label-row">
                <label for="password">Password</label>
                <a href="<?= e(url('auth/forgot_password.php')) ?>">Forgot password?</a>
            </div>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <button class="wide" type="submit">Log in</button>
        </form>
        <a class="button light wide-link" href="<?= e(url('pages/catalog.php')) ?>"><?= icon('book') ?>Browse without an account</a>
    </section>
</main>
<?php require __DIR__ . '/../components/footer.php'; ?>
