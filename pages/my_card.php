<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/card.php';

$user = require_login();
$hasKey = card_key() !== null;

$title = 'My card';
$scripts = $hasKey ? ['card.js'] : [];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <h1>My library card</h1>
        <section class="card form">
            <?php if ($hasKey): ?>
                <img id="card" class="qr" src="<?= e(url('api/card.php')) ?>" alt="Your QR code" data-seconds="<?= e(setting_int('qr_valid_minutes') * 30) ?>">
                <p><strong><?= e("{$user['first_name']} {$user['last_name']}") ?></strong></p>
                <p class="muted">Show this at the desk. It changes every few minutes, so a screenshot stops working.</p>
            <?php else: ?>
                <p>The card is not set up yet. Show your ID at the desk.</p>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
