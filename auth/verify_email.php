<?php
// Finishing sign-up: the 6-digit code from the email. Sign-up and login send people here with their email in the session.
// Every wrong case shows the same message, so the page never tells whether an email has an account.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/accounts.php';
require __DIR__ . '/../components/field.php';

if (current_user() !== null) {
    redirect('pages/dashboard.php');
}

$sessionEmail = is_string($_SESSION['verify_email'] ?? null) ? $_SESSION['verify_email'] : '';
$typedEmail = is_string($_POST['email'] ?? null) ? mb_substr(trim($_POST['email']), 0, 254) : '';
$email = $sessionEmail !== '' ? $sessionEmail : $typedEmail;
$message = '';
$note = isset($_GET['sent']) ? 'We sent a 6-digit code to your email. It can take a minute to arrive.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $note = '';
    if (!csrf_is_valid()) {
        $message = 'This page expired. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'resend') {
        // Only for the email of this browser's sign-up or login, so nobody can send codes to any address from here.
        if ($sessionEmail !== '') {
            $statement = db()->prepare("SELECT user_id FROM dbo.libsys_users WHERE email = ? AND status = 'PENDING' AND deleted_at IS NULL");
            $statement->execute([$sessionEmail]);
            $userId = $statement->fetchColumn();
            if ($userId !== false) {
                after_response(fn() => send_verification((int) $userId, $sessionEmail));   // after the page, so its timing tells nothing
            }
        }
        $note = 'If this email is waiting for a code, a new one is on its way. You can ask again after a minute.';
    } elseif ($email === '') {
        $message = 'Enter your email and the code.';
    } else {
        $message = verify_email($email, $_POST['code'] ?? null) ?? '';
        if ($message === '') {
            unset($_SESSION['verify_email']);
            redirect('auth/login.php?verified=1');
        }
    }
}

$title = 'Verify your email';
require __DIR__ . '/../components/header.php';
require __DIR__ . '/../components/auth_side.php';
?>
<main class="auth">
    <?php auth_side('One last step.', 'The code proves the email is yours. Then you can log in, request books and see your library card.'); ?>
    <section class="auth-form">
        <span class="disc big"><?= icon('mail') ?></span>
        <h1>Enter your code</h1>
        <?php if ($sessionEmail !== ''): ?>
            <p class="muted">We sent a 6-digit code to <strong><?= e($sessionEmail) ?></strong>. It works for <?= e(setting_int('verify_code_minutes')) ?> minutes.</p>
        <?php else: ?>
            <p class="muted">Type the email you signed up with and the 6-digit code we sent to it.</p>
        <?php endif; ?>
        <?php if ($note !== ''): ?>
            <p class="good" role="status"><?= e($note) ?></p>
        <?php endif; ?>
        <?php if ($message !== ''): ?>
            <p class="alert" role="alert"><?= icon('alert') ?><span><?= e($message) ?></span></p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('auth/verify_email.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify">
            <?php if ($sessionEmail === ''): ?>
                <?php field('email', 'Email', $typedEmail, null, 'email', 'username', 254); ?>
            <?php endif; ?>
            <label for="code">Code</label>
            <input class="code-input" id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 \-]{6,7}" maxlength="7" placeholder="000000" required autofocus>
            <button class="wide" type="submit"><?= icon('check') ?>Verify my email</button>
        </form>
        <?php if ($sessionEmail !== ''): ?>
            <form class="code-resend" method="post" action="<?= e(url('auth/verify_email.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="resend">
                <span class="muted-small">No email? Check the spam folder, or</span>
                <button class="plain" type="submit">send a new code</button>
            </form>
        <?php else: ?>
            <p class="muted-small">No code? <a href="<?= e(url('auth/login.php')) ?>">Log in</a> and we send a new one.</p>
        <?php endif; ?>
        <p class="muted-small">Wrong email? <a href="<?= e(url('auth/signup.php')) ?>">Sign up again</a></p>
    </section>
</main>
<?php require __DIR__ . '/../components/footer.php'; ?>
