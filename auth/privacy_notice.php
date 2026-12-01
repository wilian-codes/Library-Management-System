<?php
// Shown after login when the privacy notice changed.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/login.php';

$user = require_login(allowOldNotice: true);

if ($user['privacy_notice_version'] === setting('privacy_notice_version')) {
    redirect('pages/dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    accept_privacy_notice($user['user_id'], $user['privacy_notice_version']);
    redirect('pages/dashboard.php');
}

$title = 'Privacy notice';
require __DIR__ . '/../components/header.php';
?>
<main class="card narrow">
    <h1>Our privacy notice changed</h1>
    <p><?= nl2br(e(setting('privacy_notice'))) ?></p>
    <form method="post" action="<?= e(url('auth/privacy_notice.php')) ?>">
        <?= csrf_field() ?>
        <button type="submit">I agree</button>
    </form>
</main>
<?php require __DIR__ . '/../components/footer.php'; ?>
