<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/card.php';
require __DIR__ . '/../services/borrowing.php';
require __DIR__ . '/../services/dashboard.php';

$user = require_login();
$me = load_member('u.user_id', $user['user_id']);
$since = row_of('SELECT created_at FROM dbo.libsys_users WHERE user_id = ?', [$user['user_id']])['created_at'];
$hasKey = card_key() !== null;
$membershipEnd = $me['needs_membership'] ? my_membership_end($user['user_id']) : null;
$canBorrow = !$me['needs_membership'] || $membershipEnd !== null;

$title = 'My card';
$scripts = $hasKey ? ['card.js'] : [];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Your account</p>
                <h1>My library card</h1>
                <p class="muted">Show it at the desk to borrow, pick up or return books.</p>
            </div>
        </section>

        <div class="card-layout">
            <section class="library-card" aria-label="Library card">
                <div class="library-card-top">
                    <span class="mark"><?= icon('book') ?></span>
                    <span><?= e(setting('library_name')) ?><small>Library card</small></span>
                </div>
                <div class="library-card-qr">
                    <?php if ($hasKey): ?>
                        <img id="card" class="qr" src="<?= e(url('api/card.php')) ?>" alt="Your QR code" data-seconds="<?= e(setting_int('qr_valid_minutes') * 30) ?>">
                    <?php else: ?>
                        <div class="qr-missing"><?= icon('scan') ?><span>The QR code is not set up yet. Show your ID at the desk.</span></div>
                    <?php endif; ?>
                </div>
                <div class="library-card-name">
                    <strong><?= e("{$me['first_name']} {$me['last_name']}") ?></strong>
                    <span><?= e(label_of($me['member_type'])) ?><?= $me['employee_no'] !== null ? e(" · {$me['employee_no']}") : '' ?></span>
                    <span class="card-no">Card no. <?= e(card_number($me['public_id'])) ?></span>
                </div>
                <dl class="library-card-facts">
                    <div><dt>Member since</dt><dd><?= e(date('M Y', strtotime($since))) ?></dd></div>
                    <div><dt>Books at a time</dt><dd><?= e($me['max_books']) ?></dd></div>
                    <div><dt>Borrowing</dt><dd><?= $canBorrow ? 'Allowed' : 'Needs a membership' ?></dd></div>
                </dl>
            </section>

            <section class="card">
                <h2>How to use it</h2>
                <?php if ($hasKey): ?>
                    <p class="muted">Show this at the desk. It changes every few minutes, so a screenshot stops working.</p>
                <?php endif; ?>
                <ol class="mini-steps">
                    <li><strong>Open this page at the desk.</strong> Turn up the screen brightness if the scanner can't read it.</li>
                    <li><strong>The librarian scans it,</strong> then each book. You get a receipt with the due date.</li>
                    <li><strong>No phone?</strong> Show <?= $me['member_type'] === 'EMPLOYEE' ? 'your company ID' : 'any valid ID' ?> instead.</li>
                </ol>
                <?php if ($me['member_type'] === 'EMPLOYEE' && $me['identity_verified_at'] === null): ?>
                    <p class="note-box"><?= icon('alert') ?><span>Bring your company ID the first time you borrow. The desk checks it once.</span></p>
                <?php endif; ?>
                <?php if (!$canBorrow): ?>
                    <p class="note-box"><?= icon('alert') ?><span>You need a membership to borrow.</span><a class="small-button" href="<?= e(url('pages/membership.php')) ?>">See the plans</a></p>
                <?php endif; ?>
                <div class="actions">
                    <a class="button light" href="<?= e(url('pages/history.php')) ?>">Borrowing history</a>
                    <a class="button light" href="<?= e(url('pages/dashboard.php')) ?>">My borrowing</a>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
